<?php

namespace Tests\Feature\Mentor;

use App\Models\Availability;
use App\Models\CustomTopic;
use App\Models\MentoringBooking;
use App\Models\MentorProfile;
use App\Models\PeerLearningMatch;
use App\Models\PeerLearningRequest;
use App\Models\User;
use App\Repositories\Contracts\Mentor\MentorProfileRepositoryInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MentorProfileTest extends TestCase
{
    private const PROFILE_ENDPOINT = '/api/v1/mentor/profile';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestSchema();
    }

    public function test_active_student_can_create_a_mentor_profile(): void
    {
        $student = $this->student();

        $response = $this->actingAs($student, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT, [
                'introduction' => 'I can help with backend development.',
                'experience' => 'Built Laravel projects.',
            ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.introduction', 'I can help with backend development.')
            ->assertJsonPath('data.experience', 'Built Laravel projects.')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.campus_location_id')
            ->assertJsonMissingPath('data.availability')
            ->assertExactJsonStructure([
                'data' => [
                    'id',
                    'introduction',
                    'experience',
                    'is_active',
                    'created_at',
                    'updated_at',
                ],
            ]);

        $this->assertDatabaseHas('mentor_profiles', [
            'user_id' => $student->id,
            'introduction' => 'I can help with backend development.',
            'is_active' => true,
        ]);
    }

    public function test_profile_creation_rejects_campus_location_id(): void
    {
        $student = $this->student();

        $this->actingAs($student, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT, [
                'introduction' => 'A profile without location data.',
                'campus_location_id' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['campus_location_id']);

        $this->assertDatabaseCount('mentor_profiles', 0);
    }

    public function test_profile_update_rejects_campus_location_id(): void
    {
        $student = $this->student();
        $profile = $this->profileFor($student, [
            'introduction' => 'Original introduction',
        ]);

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::PROFILE_ENDPOINT, [
                'introduction' => 'Attempted change',
                'campus_location_id' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['campus_location_id']);

        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $profile->id,
            'introduction' => 'Original introduction',
        ]);
    }

    public function test_profile_creation_ignores_legacy_availability_field(): void
    {
        $student = $this->student();

        $this->actingAs($student, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT, [
                'introduction' => 'Availability now belongs to posts.',
                'availability' => 'Weekends only',
            ])
            ->assertCreated()
            ->assertJsonMissingPath('data.availability');

        $this->assertDatabaseHas('mentor_profiles', [
            'user_id' => $student->id,
            'availability' => null,
        ]);
    }

    public function test_profile_repository_strips_legacy_fields_from_writes(): void
    {
        $student = $this->student();
        $repository = app(MentorProfileRepositoryInterface::class);

        $profile = $repository->createForUser($student->id, [
            'introduction' => 'Repository write',
            'campus_location_id' => 1,
            'availability' => 'Legacy note',
        ]);

        $this->assertSame('Repository write', $profile->introduction);
        $this->assertNull($profile->availability);

        $updated = $repository->update($profile, [
            'experience' => 'Repository update',
            'campus_location_id' => 2,
            'availability' => 'Another legacy note',
        ]);

        $this->assertSame('Repository write', $updated->introduction);
        $this->assertSame('Repository update', $updated->experience);
        $this->assertNull($updated->availability);
        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $profile->id,
            'introduction' => 'Repository write',
            'experience' => 'Repository update',
            'availability' => null,
        ]);
    }

    public function test_duplicate_profile_creation_returns_conflict(): void
    {
        $student = $this->student();
        $this->profileFor($student);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT, [])
            ->assertConflict()
            ->assertJsonPath(
                'message',
                'A mentor profile already exists for this account.'
            );

        $this->assertDatabaseCount('mentor_profiles', 1);
    }

    public function test_unauthenticated_users_cannot_access_mentor_endpoints(): void
    {
        $this->getJson(self::PROFILE_ENDPOINT)->assertUnauthorized();
        $this->postJson(self::PROFILE_ENDPOINT, [])->assertUnauthorized();
        $this->patchJson(self::PROFILE_ENDPOINT, [])->assertUnauthorized();
        $this->postJson(self::PROFILE_ENDPOINT.'/deactivate')->assertUnauthorized();
        $this->postJson(self::PROFILE_ENDPOINT.'/reactivate')->assertUnauthorized();
    }

    public function test_inactive_student_is_denied(): void
    {
        $student = $this->student();
        $profile = $this->profileFor($student);
        $student->status = 'inactive';
        $student->save();

        $this->actingAs($student->fresh(), 'sanctum')
            ->getJson(self::PROFILE_ENDPOINT)
            ->assertForbidden();

        $this->patchJson(self::PROFILE_ENDPOINT, [
            'introduction' => 'Not allowed',
        ])->assertForbidden();
        $this->postJson(self::PROFILE_ENDPOINT.'/deactivate')
            ->assertForbidden();
        $this->postJson(self::PROFILE_ENDPOINT.'/reactivate')
            ->assertForbidden();
        $this->postJson(self::PROFILE_ENDPOINT, [])
            ->assertForbidden();

        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $profile->id,
            'is_active' => true,
        ]);
    }

    public function test_admin_account_is_denied(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT, [])
            ->assertForbidden();

        $this->assertDatabaseCount('mentor_profiles', 0);
    }

    public function test_user_retrieves_only_their_own_mentor_profile(): void
    {
        $student = $this->student();
        $otherStudent = $this->student();
        $ownProfile = $this->profileFor($student, [
            'introduction' => 'My profile',
        ]);
        $otherProfile = $this->profileFor($otherStudent, [
            'introduction' => 'Another student profile',
        ]);

        $this->actingAs($student, 'sanctum')
            ->getJson(self::PROFILE_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.id', $ownProfile->id)
            ->assertJsonPath('data.introduction', 'My profile')
            ->assertJsonMissing([
                'id' => $otherProfile->id,
                'introduction' => 'Another student profile',
            ]);
    }

    public function test_user_updates_only_their_own_profile(): void
    {
        $student = $this->student();
        $otherStudent = $this->student();
        $ownProfile = $this->profileFor($student);
        $otherProfile = $this->profileFor($otherStudent, [
            'introduction' => 'Do not change',
        ]);

        $this->actingAs($student, 'sanctum')
            ->patchJson(self::PROFILE_ENDPOINT, [
                'introduction' => 'Updated introduction',
                'experience' => 'Updated experience',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $ownProfile->id)
            ->assertJsonPath('data.introduction', 'Updated introduction');

        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $ownProfile->id,
            'user_id' => $student->id,
            'experience' => 'Updated experience',
        ]);
        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $otherProfile->id,
            'user_id' => $otherStudent->id,
            'introduction' => 'Do not change',
        ]);
    }

    public function test_user_without_a_profile_cannot_access_another_users_profile(): void
    {
        $student = $this->student();
        $otherStudent = $this->student();
        $profile = $this->profileFor($otherStudent);

        $this->actingAs($student, 'sanctum')
            ->getJson(self::PROFILE_ENDPOINT)
            ->assertNotFound();

        $this->patchJson(self::PROFILE_ENDPOINT, [
            'introduction' => 'Attempted change',
        ])->assertNotFound();

        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $profile->id,
            'user_id' => $otherStudent->id,
            'introduction' => null,
        ]);
    }

    public function test_deactivation_sets_the_profile_inactive(): void
    {
        $student = $this->student();
        $profile = $this->profileFor($student);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT.'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.id', $profile->id)
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $profile->id,
            'is_active' => false,
        ]);
    }

    public function test_reactivation_sets_the_profile_active(): void
    {
        $student = $this->student();
        $profile = $this->profileFor($student, ['is_active' => false]);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT.'/reactivate')
            ->assertOk()
            ->assertJsonPath('data.id', $profile->id)
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $profile->id,
            'is_active' => true,
        ]);
    }

    public function test_repeated_deactivation_and_reactivation_are_safe(): void
    {
        $student = $this->student();
        $profile = $this->profileFor($student);

        $this->actingAs($student, 'sanctum');

        $this->postJson(self::PROFILE_ENDPOINT.'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->postJson(self::PROFILE_ENDPOINT.'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->postJson(self::PROFILE_ENDPOINT.'/reactivate')
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
        $this->postJson(self::PROFILE_ENDPOINT.'/reactivate')
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseCount('mentor_profiles', 1);
        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $profile->id,
            'is_active' => true,
        ]);
    }

    public function test_invalid_input_returns_validation_errors(): void
    {
        $student = $this->student();

        $this->actingAs($student, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT, [
                'introduction' => ['must be a string'],
                'user_id' => $student->id,
                'is_active' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'introduction',
                'user_id',
                'is_active',
            ]);
    }

    public function test_deactivation_preserves_related_records(): void
    {
        $student = $this->student();
        $learner = $this->student();
        $profile = $this->profileFor($student);
        $availability = Availability::query()->create([
            'mentor_profile_id' => $profile->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-02',
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
        ]);
        $topic = CustomTopic::query()->create([
            'user_id' => $learner->id,
            'title' => 'Laravel',
        ]);
        $request = PeerLearningRequest::query()->create([
            'learner_id' => $learner->id,
            'custom_topic_id' => $topic->id,
            'availability_id' => $availability->id,
            'title' => 'Help with Laravel',
            'preferred_mode' => 'either',
            'status' => 'matched',
        ]);
        $match = PeerLearningMatch::query()->create([
            'peer_learning_request_id' => $request->id,
            'mentor_profile_id' => $profile->id,
            'status' => 'accepted',
        ]);
        $booking = MentoringBooking::query()->create([
            'peer_learning_match_id' => $match->id,
            'scheduled_at' => '2026-12-01 09:00:00',
            'duration_minutes' => 60,
            'mode' => 'online',
            'location_or_link' => 'https://example.test/meeting',
            'status' => 'confirmed',
        ]);

        $this->actingAs($student, 'sanctum')
            ->postJson(self::PROFILE_ENDPOINT.'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('mentor_profiles', [
            'id' => $profile->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('availability', [
            'id' => $availability->id,
            'mentor_profile_id' => $profile->id,
        ]);
        $this->assertDatabaseHas('peer_learning_matches', [
            'id' => $match->id,
            'mentor_profile_id' => $profile->id,
        ]);
        $this->assertDatabaseHas('mentoring_bookings', [
            'id' => $booking->id,
            'peer_learning_match_id' => $match->id,
            'location_or_link' => 'https://example.test/meeting',
        ]);
    }

    private function student(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'student',
            'status' => 'active',
        ], $attributes));
    }

    private function profileFor(
        User $user,
        array $attributes = []
    ): MentorProfile {
        return MentorProfile::query()->create(array_merge([
            'user_id' => $user->id,
            'is_active' => true,
        ], $attributes));
    }

    private function createTestSchema(): void
    {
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

        Schema::create('campus_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mentor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->text('introduction')->nullable();
            $table->text('experience')->nullable();
            $table->text('availability')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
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

        Schema::create('custom_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('peer_learning_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('learner_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('subject_offering_id')->nullable();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->text('learning_goal')->nullable();
            $table->string('preferred_mode')->default('either');
            $table->text('preferred_availability')->nullable();
            $table->string('status')->default('open');
            $table->foreignId('availability_id')
                ->nullable()
                ->constrained('availability')
                ->nullOnDelete();
            $table->foreignId('campus_location_id')
                ->nullable()
                ->constrained('campus_locations')
                ->nullOnDelete();
            $table->foreignId('custom_topic_id')
                ->nullable()
                ->constrained('custom_topics')
                ->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('peer_learning_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('peer_learning_request_id')
                ->constrained('peer_learning_requests')
                ->restrictOnDelete();
            $table->foreignId('mentor_profile_id')
                ->constrained('mentor_profiles')
                ->restrictOnDelete();
            $table->text('message')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->unique(['peer_learning_request_id', 'mentor_profile_id']);
        });

        Schema::create('mentoring_bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('peer_learning_match_id')
                ->constrained('peer_learning_matches')
                ->restrictOnDelete();
            $table->dateTime('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('mode');
            $table->string('location_or_link', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }
}
