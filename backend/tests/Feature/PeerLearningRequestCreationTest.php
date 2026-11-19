<?php

namespace Tests\Feature;

use App\Models\CustomTopic;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PeerLearningRequestCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('student');
            $table->string('status')->default('active');
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('custom_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('peer_learning_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('learner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('subject_offering_id')->nullable();
            $table->foreignId('custom_topic_id')->nullable()->constrained('custom_topics')->restrictOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->text('learning_goal')->nullable();
            $table->string('preferred_mode')->default('either');
            $table->text('preferred_availability')->nullable();
            $table->date('preferred_start_date')->nullable();
            $table->date('preferred_end_date')->nullable();
            $table->time('preferred_start_time')->nullable();
            $table->time('preferred_end_time')->nullable();
            $table->string('status')->default('open');
            $table->timestamps();
        });

        Schema::create('peer_learning_matches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('peer_learning_request_id');
            $table->timestamps();
        });
    }

    public function test_requests_can_be_created_for_every_learning_mode_without_an_online_link(): void
    {
        $user = User::create([
            'name' => 'Test Learner',
            'email' => 'test.learner@example.test',
            'password' => 'password',
            'role' => 'student',
            'status' => 'active',
        ]);
        $topic = CustomTopic::create([
            'user_id' => $user->id,
            'title' => 'Online topic',
        ]);

        foreach (['online', 'either', 'in_person'] as $mode) {
            $this->actingAs($user, 'sanctum')
                ->postJson('/api/v1/peer-learning/requests', [
                    'subject_offering_id' => null,
                    'custom_topic_id' => $topic->id,
                    'title' => "Learning request {$mode}",
                    'description' => 'Test description',
                    'learning_goal' => null,
                    'preferred_mode' => $mode,
                    'preferred_availability' => null,
                    'preferred_start_date' => null,
                    'preferred_end_date' => null,
                    'preferred_start_time' => null,
                    'preferred_end_time' => null,
                ])
                ->assertCreated()
                ->assertJsonPath('data.preferred_mode', $mode)
                ->assertJsonMissingPath('data.online_link');
        }

        $this->assertDatabaseCount('peer_learning_requests', 3);
    }
}
