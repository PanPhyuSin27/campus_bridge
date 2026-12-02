<?php

namespace Tests\Feature\Mentor;

use App\Models\Availability;
use App\Models\CustomTopic;
use App\Models\MentorProfile;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MentorPostSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createBaseSchema();
        $this->runMentorPostMigrations();
    }

    public function test_migrations_create_mentor_posts_and_nullable_availability_reference(): void
    {
        $this->assertTrue(Schema::hasTable('mentor_posts'));
        $this->assertTrue(Schema::hasColumn('availability', 'mentor_post_id'));

        foreach ([
            'mentor_profile_id',
            'subject_offering_id',
            'custom_topic_id',
            'title',
            'description',
            'teaching_mode',
            'meeting_platform',
            'meeting_url',
            'campus_location_id',
            'status',
            'max_participants',
            'created_at',
            'updated_at',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('mentor_posts', $column));
        }

        $postColumns = collect(Schema::getColumns('mentor_posts'))->keyBy('name');
        $titleColumn = collect(DB::select("PRAGMA table_info('mentor_posts')"))
            ->firstWhere('name', 'title');
        $this->assertSame('varchar', strtolower($titleColumn->type));
        $this->assertFalse($postColumns['mentor_profile_id']['nullable']);
        $this->assertTrue($postColumns['subject_offering_id']['nullable']);
        $this->assertTrue($postColumns['custom_topic_id']['nullable']);
        $this->assertTrue($postColumns['campus_location_id']['nullable']);
        $this->assertSame('draft', trim($postColumns['status']['default'], "'"));
        $this->assertSame('1', trim((string) $postColumns['max_participants']['default'], "'"));

        $availabilityColumns = collect(Schema::getColumns('availability'))->keyBy('name');
        $this->assertTrue($availabilityColumns['mentor_post_id']['nullable']);
        $this->assertTrue($availabilityColumns->has('mentor_profile_id'));
        $this->assertTrue($availabilityColumns->has('start_date'));
        $this->assertTrue($availabilityColumns->has('end_date'));
        $this->assertTrue($availabilityColumns->has('start_time'));
        $this->assertTrue($availabilityColumns->has('end_time'));
        $this->assertTrue($availabilityColumns->has('is_default'));
        $this->assertTrue($availabilityColumns->has('day_of_week'));
        $this->assertContains(
            'idx_availability_mentor_post',
            collect(Schema::getIndexes('availability'))->pluck('name')->all()
        );
    }

    public function test_mentor_profile_has_many_mentor_posts(): void
    {
        $profile = $this->createMentorProfile();

        $profile->mentorPosts()->createMany([
            $this->postAttributes('First post'),
            $this->postAttributes('Second post'),
        ]);

        $this->assertCount(2, $profile->mentorPosts);
        $this->assertSame(
            ['First post', 'Second post'],
            $profile->mentorPosts->pluck('title')->all()
        );
        $this->assertSame([1, 1], $profile->mentorPosts->pluck('max_participants')->all());
    }

    public function test_mentor_post_topics_pivot_schema_and_relationships(): void
    {
        $this->assertTrue(Schema::hasTable('mentor_post_topics'));
        foreach (['id', 'mentor_post_id', 'custom_topic_id'] as $column) {
            $this->assertTrue(Schema::hasColumn('mentor_post_topics', $column));
        }
        $this->assertContains(
            'mentor_post_topics_post_topic_unique',
            collect(Schema::getIndexes('mentor_post_topics'))->pluck('name')->all()
        );

        $profile = $this->createMentorProfile();
        DB::table('custom_topics')->insert(['id' => 1]);
        DB::table('custom_topics')->insert(['id' => 2]);
        $post = $profile->mentorPosts()->create($this->postAttributes('Multi topic'));

        $post->customTopics()->sync([1, 2]);

        $this->assertCount(2, $post->fresh()->customTopics);
        $this->assertSame([1, 2], $post->fresh()->customTopics->pluck('id')->all());
        $this->assertCount(1, CustomTopic::query()->findOrFail(1)->mentorPosts);
    }

    public function test_mentor_post_has_many_availability_slots(): void
    {
        $profile = $this->createMentorProfile();
        $post = $profile->mentorPosts()->create($this->postAttributes('Algebra'));

        $post->availabilities()->createMany([
            $this->availabilityAttributes($profile),
            $this->availabilityAttributes($profile, [
                'start_date' => '2026-12-03',
                'end_date' => '2026-12-04',
                'start_time' => '13:00:00',
                'end_time' => '15:00:00',
            ]),
        ]);

        $this->assertCount(2, $post->availabilities);
        $this->assertSame($post->id, $post->availabilities->first()->mentor_post_id);
    }

    public function test_legacy_availability_can_have_no_mentor_post(): void
    {
        $profile = $this->createMentorProfile();

        $availability = Availability::query()->create(
            $this->availabilityAttributes($profile)
        );

        $this->assertNull($availability->mentor_post_id);
        $this->assertNull($availability->mentorPost);
        $this->assertDatabaseHas('availability', [
            'id' => $availability->id,
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => null,
        ]);
    }

    public function test_foreign_keys_reject_missing_mentor_profile_and_mentor_post(): void
    {
        $this->expectForeignKeyFailure(fn () => DB::table('mentor_posts')->insert([
            'mentor_profile_id' => 999,
            'title' => 'Invalid owner',
            'description' => 'No matching mentor profile',
            'teaching_mode' => 'online',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $profile = $this->createMentorProfile();
        $this->expectForeignKeyFailure(fn () => DB::table('availability')->insert([
            'mentor_profile_id' => $profile->id,
            'mentor_post_id' => 999,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    private function createMentorProfile(): MentorProfile
    {
        $userId = DB::table('users')->insertGetId([]);

        return MentorProfile::query()->create([
            'user_id' => $userId,
        ]);
    }

    private function postAttributes(string $title): array
    {
        return [
            'title' => $title,
            'description' => 'A mentor post description.',
            'teaching_mode' => 'online',
        ];
    }

    private function availabilityAttributes(
        MentorProfile $profile,
        array $overrides = []
    ): array {
        return array_merge([
            'mentor_profile_id' => $profile->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-02',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'is_default' => false,
            'day_of_week' => 'Tuesday',
        ], $overrides);
    }

    private function expectForeignKeyFailure(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected the database to reject an invalid foreign key.');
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
            $table->softDeletes();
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

        $createMentorPostTopics = require database_path(
            'migrations/2026_11_18_000002_create_mentor_post_topics_table.php'
        );
        $createMentorPostTopics->up();
    }
}
