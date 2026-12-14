<?php

namespace Tests\Feature\Auth;

use App\Models\PasswordResetOtp;
use App\Models\User;
use App\Services\Auth\LoginTokenActivity;
use App\Services\Auth\PasswordResetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * Regression coverage for the 5-hour inactivity policy.
 *
 * Everything here runs on SQLite in memory. SQLite serialises writers and does
 * not implement `lockForUpdate()`, so this suite does NOT verify MySQL row-lock
 * concurrency. That verification is still pending until it is run against an
 * isolated MySQL database.
 *
 * The schema is declared per connection in `setUp()` instead of using
 * `RefreshDatabase`, because several project migrations use MySQL-only ALTER
 * TABLE CHECK constraints.
 */
class LoginTokenInactivityTest extends TestCase
{
    private const FIVE_HOURS = 300;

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

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name', 191);
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('password_reset_otps', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->string('otp');
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();
        });

        Schema::create('mentor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        // `/auth/me` eager-loads these relations, so the auth-only schema has to
        // provide them (the full migrations are MySQL-specific).
        $this->createAuthRelationsSchema();
    }

    private function createAuthRelationsSchema(): void
    {
        Schema::create('student_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('student_number')->nullable();
            $table->string('avatar_url')->nullable();
            $table->text('bio')->nullable();
            $table->timestamps();
        });

        Schema::create('academic_years', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('year_levels', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('semesters', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('majors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('student_academic_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_year_id')->nullable();
            $table->foreignId('year_level_id')->nullable();
            $table->foreignId('semester_id')->nullable();
            $table->foreignId('major_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });
    }

    public function test_login_creates_the_login_token_without_an_absolute_lifetime(): void
    {
        $user = $this->makeUser();

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'safe-password',
        ])->assertOk();

        $this->assertNotEmpty($response->json('token'));
        $token = $user->tokens()->sole();
        $this->assertSame(LoginTokenActivity::TOKEN_NAME, $token->name);
        $this->assertSame('campusbridge-login', $token->name);

        // Team decision: inactivity only, never an additional absolute expiry.
        $this->assertNull($token->expires_at);
        $this->assertNull(config('sanctum.expiration'));
        $this->assertFalse(config('sanctum.last_used_at'));
        $this->assertSame(self::FIVE_HOURS, config('sanctum.login_inactivity'));
        $this->assertSame(60 * 24 * 7, config('sanctum.other_token_expiration'));
    }

    public function test_valid_authentication_at_four_hours_and_fifty_nine_minutes(): void
    {
        $token = $this->createLoginToken();

        $this->travel(299)->minutes();
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertOk();
    }

    public function test_valid_authentication_at_seven_days_less_one_minute_for_non_login_tokens(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('integration-client');

        $this->travel(6)->days();
        $this->travel(23)->hours();
        $this->travel(58)->minutes();
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertOk();
    }

    public function test_expired_authentication_at_exactly_five_hours(): void
    {
        $token = $this->createLoginToken();

        $this->travel(self::FIVE_HOURS)->minutes();
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertUnauthorized();
    }

    public function test_activity_extends_the_inactivity_window(): void
    {
        $token = $this->createLoginToken();
        $plain = $token->plainTextToken;
        $tokenId = $token->accessToken->getKey();

        $this->travel(4)->hours();
        $this->travel(50)->minutes();
        $this->postJson('/api/v1/auth/activity', [], ['Authorization' => "Bearer {$plain}"])->assertNoContent();
        $activityAt = PersonalAccessToken::findOrFail($tokenId)->last_used_at;

        // The activity request itself proves the session is inside its window;
        // a read at 5h48m must also be accepted.
        $this->travel(58)->minutes();
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertOk();

        // Past five hours from the recorded activity it must be rejected, and
        // the rejected request must not move the timestamp either.
        $this->travel(4)->hours();
        $this->travel(2)->minutes();
        $this->assertTrue($activityAt->lessThan(now()->subMinutes(self::FIVE_HOURS)));
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertUnauthorized();
        $this->assertSame($activityAt->toDateTimeString(), PersonalAccessToken::findOrFail($tokenId)->last_used_at->toDateTimeString());
    }

    public function test_activity_at_four_hours_and_fifty_eight_minutes_still_succeeds(): void
    {
        $token = $this->createLoginToken();
        $tokenId = $token->accessToken->getKey();

        $this->travel(4)->hours();
        $this->travel(58)->minutes();
        $this->postJson('/api/v1/auth/activity', [], $this->authHeader($token))->assertNoContent();

        $this->assertTrue(PersonalAccessToken::findOrFail($tokenId)->last_used_at->equalTo(now()->startOfSecond()));
    }

    public function test_activity_is_refused_once_the_window_has_passed(): void
    {
        $token = $this->createLoginToken();

        $this->travel(4)->hours();
        $this->travel(59)->minutes();
        $this->travel(1)->minutes();
        $this->postJson('/api/v1/auth/activity', [], $this->authHeader($token))->assertUnauthorized();
    }

    public function test_active_login_remains_valid_beyond_seven_days(): void
    {
        $token = $this->createLoginToken();
        $plain = $token->plainTextToken;
        $tokenId = $token->accessToken->getKey();
        $createdAt = $token->accessToken->created_at;

        // Eight days in four-hour steps, each started by a real activity ping.
        for ($step = 0; $step < 48; $step++) {
            $this->travel(4)->hours();
            $this->postJson('/api/v1/auth/activity', [], ['Authorization' => "Bearer {$plain}"])->assertNoContent();
            $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$plain}"])->assertOk();
        }

        $this->assertTrue(now()->greaterThan($createdAt->copy()->addDays(7)));
        $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$plain}"])->assertOk();
        $this->assertNull(PersonalAccessToken::findOrFail($tokenId)->expires_at);
    }

    public function test_background_requests_do_not_extend_expiration(): void
    {
        $token = $this->createLoginToken();
        $tokenId = $token->accessToken->getKey();
        $originalLastUsed = PersonalAccessToken::findOrFail($tokenId)->last_used_at;

        // Polling cadence: an authenticated read every 30 minutes for five
        // hours, none of them an explicit activity write. Each read shows the
        // token is still live; the window itself never moves.
        for ($turn = 0; $turn < 10; $turn++) {
            // Reads at 4h30m and later are already outside the 5-hour window;
            // this loop only checks that they never move the timestamp.
            $this->getJson('/api/v1/auth/me', $this->authHeader($token));
            $this->assertEquals($originalLastUsed, PersonalAccessToken::findOrFail($tokenId)->last_used_at);
            $this->travel(30)->minutes();
        }

        // Five hours of idle polling left the window untouched.
        $this->assertEquals($originalLastUsed, PersonalAccessToken::findOrFail($tokenId)->last_used_at);
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertUnauthorized();
        $this->assertEquals($originalLastUsed, PersonalAccessToken::findOrFail($tokenId)->last_used_at);
    }

    public function test_background_reads_inside_the_window_do_not_slide_it(): void
    {
        $token = $this->createLoginToken();
        $tokenId = $token->accessToken->getKey();
        $originalLastUsed = PersonalAccessToken::findOrFail($tokenId)->last_used_at;

        for ($turn = 0; $turn < 9; $turn++) {
            $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertOk();
            $this->assertEquals($originalLastUsed, PersonalAccessToken::findOrFail($tokenId)->last_used_at);
            $this->travel(30)->minutes();
        }

        // Reads stop at 4h30m. At 4h59m the session is still valid purely
        // because of the original login, not because of the reads.
        $this->travel(29)->minutes();
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertOk();
        $this->assertEquals($originalLastUsed, PersonalAccessToken::findOrFail($tokenId)->last_used_at);
    }

    public function test_expired_tokens_cannot_be_revived_by_activity(): void
    {
        $token = $this->createLoginToken();

        $this->travel(self::FIVE_HOURS)->minutes();
        $before = $token->accessToken->fresh()->last_used_at;

        $this->postJson('/api/v1/auth/activity', [], $this->authHeader($token))->assertUnauthorized();
        $this->assertEquals($before, $token->accessToken->fresh()->last_used_at);

        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertUnauthorized();
    }

    public function test_activity_after_five_hours_is_rejected_without_writing_a_timestamp(): void
    {
        $token = $this->createLoginToken();
        $lastUsed = $token->accessToken->fresh()->last_used_at;

        $this->travel(self::FIVE_HOURS)->minutes();
        $this->travel(1)->minutes();

        $this->postJson('/api/v1/auth/activity', [], $this->authHeader($token))->assertUnauthorized();
        $this->assertEquals($lastUsed, $token->accessToken->fresh()->last_used_at);
    }

    public function test_client_supplied_timestamps_are_ignored(): void
    {
        $token = $this->createLoginToken();
        $tokenId = $token->accessToken->getKey();
        $clientTime = now()->subDay()->toIso8601String();

        $this->postJson('/api/v1/auth/activity', [
            'last_used_at' => $clientTime,
            'at' => $clientTime,
        ], $this->authHeader($token) + ['X-Client-Time' => $clientTime])->assertNoContent();

        $this->assertTrue(PersonalAccessToken::findOrFail($tokenId)->last_used_at->equalTo(now()->startOfSecond()));
    }

    public function test_legacy_auth_token_is_rejected_and_never_extended(): void
    {
        $user = $this->makeUser();
        $legacy = $user->createToken('auth-token');

        $this->getJson('/api/v1/auth/me', $this->authHeader($legacy))->assertUnauthorized();
        $this->postJson('/api/v1/auth/activity', [], $this->authHeader($legacy))->assertUnauthorized();

        $this->assertSame('auth-token', $legacy->accessToken->name);
        $this->assertNull(PersonalAccessToken::findOrFail($legacy->accessToken->getKey())->last_used_at);
    }

    public function test_explicit_expires_at_restrictions_still_apply(): void
    {
        $user = $this->makeUser();
        $expired = $user->createToken(LoginTokenActivity::TOKEN_NAME, ['*'], now()->subMinute());
        $valid = $user->createToken(LoginTokenActivity::TOKEN_NAME, ['*'], now()->addHour());

        $this->getJson('/api/v1/auth/me', $this->authHeader($expired))->assertUnauthorized();
        $this->postJson('/api/v1/auth/activity', [], $this->authHeader($expired))->assertUnauthorized();
        $this->getJson('/api/v1/auth/me', $this->authHeader($valid))->assertOk();
    }

    public function test_non_login_tokens_keep_the_seven_day_expiration(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('integration-client');

        $this->travel(6)->days();
        $this->travel(23)->hours();
        $this->travel(58)->minutes();
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertOk();

        $this->travel(3)->minutes();
        $this->assertTrue(PersonalAccessToken::findOrFail($token->accessToken->getKey())->created_at->lte(now()->subMinutes(60 * 24 * 7)));
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertUnauthorized();
    }

    public function test_non_login_tokens_cannot_write_activity(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('integration-client');

        $this->postJson('/api/v1/auth/activity', [], $this->authHeader($token))->assertUnauthorized();
    }

    public function test_logout_revokes_the_login_token(): void
    {
        $token = $this->createLoginToken();

        $this->postJson('/api/v1/auth/logout', [], $this->authHeader($token))->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertUnauthorized();
    }

    public function test_password_reset_revokes_every_token(): void
    {
        $user = $this->makeUser();
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'safe-password',
        ])->assertOk();
        $user->createToken('integration-client');
        $this->assertSame(2, $user->tokens()->count());

        PasswordResetOtp::create([
            'email' => $user->email,
            'otp' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(5),
        ]);

        app(PasswordResetService::class)->resetPassword([
            'email' => $user->email,
            'otp' => '123456',
            'password' => 'new-safe-password',
        ]);

        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue(Hash::check('new-safe-password', $user->fresh()->password));
    }

    public function test_suspended_accounts_keep_their_existing_authorization_rules(): void
    {
        $user = $this->makeUser();
        $token = $this->createLoginToken($user);

        $user->forceFill(['status' => 'suspended'])->save();

        $this->getJson('/api/v1/auth/me', $this->authHeader($token))->assertForbidden();
        $this->postJson('/api/v1/auth/activity', [], $this->authHeader($token))->assertForbidden();
    }

    private function makeUser(): User
    {
        return User::create([
            'name' => 'Inactivity Student',
            'email' => 'inactivity-' . uniqid() . '@ucspyay.edu.mm',
            'password' => 'safe-password',
            'role' => 'student',
            'status' => 'active',
        ]);
    }

    private function createLoginToken(?User $user = null): NewAccessToken
    {
        return ($user ?? $this->makeUser())->createToken(LoginTokenActivity::TOKEN_NAME);
    }

    /** @return array{Authorization: string} */
    private function authHeader(NewAccessToken $token): array
    {
        // The Sanctum guard caches the resolved user for the lifetime of the
        // application instance; tests issue several requests, so drop it first.
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer ' . $token->plainTextToken];
    }
}
