<?php

namespace Tests\Feature\Mentor;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MentorPostTopicMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createBaseSchema();
        $this->runMentorPostMigrations();
    }

    public function test_backfill_is_idempotent_and_scoped_to_legacy_custom_topics(): void
    {
        $profileId = DB::table('mentor_profiles')->insertGetId([
            'user_id' => DB::table('users')->insertGetId([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $subjectOfferingId = DB::table('subject_offerings')->insertGetId([]);
        $topicId = DB::table('custom_topics')->insertGetId([]);

        $customPostId = $this->createPost($profileId, [
            'custom_topic_id' => $topicId,
        ]);
        $subjectPostId = $this->createPost($profileId, [
            'subject_offering_id' => $subjectOfferingId,
        ]);

        $migration = require database_path(
            'migrations/2026_11_18_000002_create_mentor_post_topics_table.php'
        );
        $migration->up();

        $this->assertDatabaseCount('mentor_post_topics', 1);
        $this->assertDatabaseHas('mentor_post_topics', [
            'mentor_post_id' => $customPostId,
            'custom_topic_id' => $topicId,
        ]);
        $this->assertDatabaseMissing('mentor_post_topics', [
            'mentor_post_id' => $subjectPostId,
        ]);

        // Re-running the migration must not duplicate backfilled rows.
        $migration->up();
        $this->assertDatabaseCount('mentor_post_topics', 1);

        $this->assertContains(
            'mentor_post_topics_post_topic_unique',
            collect(Schema::getIndexes('mentor_post_topics'))->pluck('name')->all()
        );

        $this->expectQueryFailure(fn () => DB::table('mentor_post_topics')->insert([
            'mentor_post_id' => $customPostId,
            'custom_topic_id' => $topicId,
        ]));

        $this->expectQueryFailure(
            fn () => DB::table('custom_topics')->where('id', $topicId)->delete()
        );

        DB::table('mentor_posts')->where('id', $customPostId)->delete();
        $this->assertDatabaseMissing('mentor_post_topics', [
            'mentor_post_id' => $customPostId,
        ]);
    }

    private function createPost(int $profileId, array $overrides = []): int
    {
        return DB::table('mentor_posts')->insertGetId(array_merge([
            'mentor_profile_id' => $profileId,
            'title' => 'Migrated post',
            'description' => 'Backfill verification post.',
            'teaching_mode' => 'online',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function expectQueryFailure(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected the database to reject the operation.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function createBaseSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('campus_locations', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('mentor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('subject_offerings', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('custom_topics', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('availability', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mentor_profile_id')
                ->constrained('mentor_profiles')
                ->cascadeOnDelete();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('day_of_week')->nullable();
            $table->timestamps();
        });
    }

    private function runMentorPostMigrations(): void
    {
        $createMentorPosts = require database_path(
            'migrations/2026_11_17_000001_create_mentor_posts_table.php'
        );
        $createMentorPosts->up();

        $addMentorPostReference = require database_path(
            'migrations/2026_11_17_000002_add_mentor_post_id_to_availability_table.php'
        );
        $addMentorPostReference->up();

        $addMaxParticipants = require database_path(
            'migrations/2026_11_18_000001_add_max_participants_to_mentor_posts_table.php'
        );
        $addArrangementVersion = require database_path('migrations/2026_12_01_000001_add_arrangement_version_to_mentor_posts_table.php');
        $addArrangementVersion->up();
        $addMaxParticipants->up();
    }
}
