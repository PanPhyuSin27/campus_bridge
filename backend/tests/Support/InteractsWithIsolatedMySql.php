<?php

namespace Tests\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use PDOException;
use Throwable;

/**
 * Runs concurrency tests against a disposable schema on the isolated MySQL
 * server. The tests are skipped unless CAMPUSBRIDGE_MYSQL_CONCURRENCY=1 and
 * the expected server identity are supplied.
 */
trait InteractsWithIsolatedMySql
{
    protected string $isolatedConnection = 'isolated_mysql';

    protected string $isolatedSchema;

    /**
     * @var array<string, mixed>
     */
    protected array $isolatedDatabaseConfig;

    protected ?PDO $isolatedAdminPdo = null;

    protected string $isolatedWorkDir;

    protected string $isolatedOriginalDefaultConnection;

    /**
     * @var array<int, array<string, mixed>>
     */
    protected array $isolatedProcesses = [];

    protected function setUpIsolatedMySql(): void
    {
        if (getenv('CAMPUSBRIDGE_MYSQL_CONCURRENCY') !== '1') {
            $this->markTestSkipped(
                'Set CAMPUSBRIDGE_MYSQL_CONCURRENCY=1 and the isolated MySQL variables to run this test.'
            );
        }

        $host = getenv('CAMPUSBRIDGE_MYSQL_HOST') ?: '127.0.0.1';
        $port = (int) (getenv('CAMPUSBRIDGE_MYSQL_PORT') ?: 13307);
        $username = getenv('CAMPUSBRIDGE_MYSQL_USERNAME') ?: 'root';
        $password = getenv('CAMPUSBRIDGE_MYSQL_PASSWORD') ?: '';
        $expectedUuid = getenv('CAMPUSBRIDGE_MYSQL_SERVER_UUID') ?: '';

        if ($host !== '127.0.0.1' || $port !== 13307) {
            $this->markTestSkipped(
                'Isolated MySQL concurrency tests require 127.0.0.1:13307.'
            );
        }

        if ($expectedUuid === '') {
            $this->markTestSkipped(
                'Set CAMPUSBRIDGE_MYSQL_SERVER_UUID to the isolated server UUID.'
            );
        }

        try {
            $this->isolatedAdminPdo = new PDO(
                sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]
            );
        } catch (PDOException $exception) {
            $this->markTestSkipped(
                'Isolated MySQL is not reachable: '.$exception->getMessage()
            );
        }

        $identity = $this->isolatedAdminPdo
            ->query('SELECT @@server_uuid AS uuid, @@version AS version')
            ->fetch(PDO::FETCH_ASSOC);

        if (($identity['uuid'] ?? null) !== $expectedUuid) {
            $this->fail(
                'Refusing to run: isolated MySQL server UUID mismatch. Expected '
                .$expectedUuid.' got '.($identity['uuid'] ?? 'unknown').'.'
            );
        }

        $this->isolatedSchema = 'cb_migtest_resume_concurrency_'
            .date('YmdHis')
            .'_'
            .bin2hex(random_bytes(3));

        $this->isolatedAdminPdo->exec(
            'CREATE DATABASE `'.$this->isolatedSchema
            .'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );

        $this->isolatedDatabaseConfig = [
            'driver' => 'mysql',
            'host' => $host,
            'port' => $port,
            'database' => $this->isolatedSchema,
            'username' => $username,
            'password' => $password,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'timezone' => config('database.connections.mysql.timezone'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
        ];

        $this->isolatedOriginalDefaultConnection = (string) config('database.default');

        config(['database.connections.'.$this->isolatedConnection => $this->isolatedDatabaseConfig]);
        config(['database.default' => $this->isolatedConnection]);
        DB::purge($this->isolatedConnection);
        DB::setDefaultConnection($this->isolatedConnection);

        $this->createIsolatedSchema();

        $this->isolatedWorkDir = sys_get_temp_dir()
            .'/cb_concurrency_'
            .bin2hex(random_bytes(5));
        mkdir($this->isolatedWorkDir, 0777, true);
    }

    protected function tearDownIsolatedMySql(): void
    {
        foreach ($this->isolatedProcesses as $worker) {
            if (! isset($worker['process']) || ! is_resource($worker['process'])) {
                continue;
            }

            $status = proc_get_status($worker['process']);

            if ($status['running'] ?? false) {
                proc_terminate($worker['process'], 9);
            }

            @proc_close($worker['process']);
        }

        $this->isolatedProcesses = [];

        if (isset($this->isolatedSchema)) {
            DB::purge($this->isolatedConnection);

            try {
                $this->isolatedAdminPdo?->exec(
                    'DROP DATABASE IF EXISTS `'.$this->isolatedSchema.'`'
                );
            } catch (Throwable) {
                // Best effort cleanup; the schema name is unique per test.
            }
        }

        if (isset($this->isolatedWorkDir)) {
            $this->removeIsolatedDirectory($this->isolatedWorkDir);
        }

        if (isset($this->isolatedOriginalDefaultConnection)) {
            config(['database.default' => $this->isolatedOriginalDefaultConnection]);
            DB::setDefaultConnection($this->isolatedOriginalDefaultConnection);
        }

        $this->isolatedAdminPdo = null;
    }

    protected function createIsolatedSchema(): void
    {
        $schema = Schema::connection($this->isolatedConnection);
        (require database_path('migrations/2026_11_05_000022_create_notifications_table.php'))->up();

        $schema->create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('student');
            $table->string('status')->default('active');
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('tokenable_type');
            $table->unsignedBigInteger('tokenable_id');
            $table->index(['tokenable_type', 'tokenable_id']);
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        $schema->create('mentor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->text('introduction')->nullable();
            $table->text('experience')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $schema->create('subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_name');
            $table->timestamps();
        });

        $schema->create('subject_offerings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamps();
        });

        $schema->create('custom_topics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('campus_locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('building')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $schema->create('mentor_posts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('mentor_profile_id');
            $table->unsignedBigInteger('subject_offering_id')->nullable();
            $table->unsignedBigInteger('custom_topic_id')->nullable();
            $table->string('title', 200);
            $table->text('description');
            $table->string('teaching_mode');
            $table->string('meeting_platform')->nullable();
            $table->text('meeting_url')->nullable();
            $table->unsignedBigInteger('campus_location_id')->nullable();
            $table->string('status')->default('draft');
            $table->unsignedSmallInteger('max_participants')->default(1);
            $table->unsignedInteger('arrangement_version')->default(1);
            $table->timestamps();
        });

        $schema->create('availability', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('mentor_profile_id');
            $table->unsignedBigInteger('mentor_post_id')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('day_of_week')->nullable();
            $table->timestamps();
        });

        $schema->create('mentor_post_topics', function (Blueprint $table): void {
            $table->unsignedBigInteger('mentor_post_id');
            $table->unsignedBigInteger('custom_topic_id');
            $table->primary(['mentor_post_id', 'custom_topic_id']);
        });

        $schema->create('peer_learning_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('learner_id');
            $table->unsignedBigInteger('subject_offering_id')->nullable();
            $table->unsignedBigInteger('custom_topic_id')->nullable();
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
            $table->string('source')->default('feed');
            $table->unsignedBigInteger('availability_id')->nullable();
            $table->unsignedBigInteger('campus_location_id')->nullable();
            $table->timestamps();
        });

        $schema->create('peer_learning_matches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('peer_learning_request_id');
            $table->unsignedBigInteger('mentor_profile_id');
            $table->unsignedBigInteger('mentor_post_id')->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('confirmed_arrangement_version')->default(1);
            $table->json('confirmed_arrangement_snapshot')->nullable();
            $table->timestamp('arrangement_confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(
                ['peer_learning_request_id', 'mentor_post_id'],
                'uq_peer_learning_matches_request_post'
            );
        });

        $schema->create('mentoring_bookings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('peer_learning_match_id');
            $table->dateTime('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('mode')->default('online');
            $table->string('location_or_link', 500)->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }

    protected function isolatedUser(array $attributes = []): int
    {
        return (int) $this->isolatedDb()->table('users')->insertGetId(array_merge([
            'name' => 'Concurrency User',
            'email' => 'user_'.bin2hex(random_bytes(5)).'@example.test',
            'password' => 'secret',
            'role' => 'student',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    protected function isolatedMentorProfile(int $userId, bool $isActive = true): int
    {
        return (int) $this->isolatedDb()->table('mentor_profiles')->insertGetId([
            'user_id' => $userId,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function isolatedSubjectOffering(string $name = 'Mathematics'): int
    {
        $subjectId = $this->isolatedDb()->table('subjects')->insertGetId([
            'subject_name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) $this->isolatedDb()->table('subject_offerings')->insertGetId([
            'subject_id' => $subjectId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function isolatedMentorPost(
        int $profileId,
        int $subjectOfferingId,
        array $overrides = []
    ): int {
        return (int) $this->isolatedDb()->table('mentor_posts')->insertGetId(array_merge([
            'mentor_profile_id' => $profileId,
            'subject_offering_id' => $subjectOfferingId,
            'custom_topic_id' => null,
            'title' => 'Concurrency mentor session',
            'description' => 'A concurrency test mentor post.',
            'teaching_mode' => 'online',
            'meeting_platform' => 'Google Meet',
            'meeting_url' => 'https://meet.google.com/concurrency',
            'campus_location_id' => null,
            'status' => 'published',
            'max_participants' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function isolatedAvailability(
        int $profileId,
        int $postId,
        string $startDate,
        string $endDate,
        string $startTime,
        string $endTime
    ): int {
        return (int) $this->isolatedDb()->table('availability')->insertGetId([
            'mentor_profile_id' => $profileId,
            'mentor_post_id' => $postId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_default' => false,
            'day_of_week' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function isolatedLearningRequest(
        int $learnerId,
        int $subjectOfferingId,
        array $overrides = []
    ): int {
        return (int) $this->isolatedDb()->table('peer_learning_requests')->insertGetId(array_merge([
            'learner_id' => $learnerId,
            'subject_offering_id' => $subjectOfferingId,
            'custom_topic_id' => null,
            'title' => 'Concurrency learning request',
            'description' => 'I need help preparing for an exam.',
            'learning_goal' => 'Understand the topic.',
            'preferred_mode' => 'either',
            'status' => 'open',
            // Concurrency fixtures model ordinary public learning requests.
            'source' => 'feed',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function isolatedMatch(
        int $requestId,
        int $profileId,
        ?int $postId,
        string $status = 'pending'
    ): int {
        return (int) $this->isolatedDb()->table('peer_learning_matches')->insertGetId([
            'peer_learning_request_id' => $requestId,
            'mentor_profile_id' => $profileId,
            'mentor_post_id' => $postId,
            'message' => null,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function isolatedToken(int $userId): string
    {
        return User::query()
            ->findOrFail($userId)
            ->createToken('concurrency-'.bin2hex(random_bytes(4)))
            ->plainTextToken;
    }

    protected function isolatedDate(int $daysFromNow): string
    {
        return CarbonImmutable::now('Asia/Yangon')
            ->addDays($daysFromNow)
            ->toDateString();
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function startHttpWorker(array $config): array
    {
        $id = bin2hex(random_bytes(6));
        $configPath = $this->isolatedWorkDir.'/worker_'.$id.'.json';
        $resultPath = $this->isolatedWorkDir.'/worker_'.$id.'.result.json';
        $stdoutPath = $this->isolatedWorkDir.'/worker_'.$id.'.stdout.log';
        $stderrPath = $this->isolatedWorkDir.'/worker_'.$id.'.stderr.log';

        $config['database'] = $this->isolatedDatabaseConfig;
        $config['result'] = $resultPath;

        file_put_contents(
            $configPath,
            json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
        );

        $process = proc_open(
            [
                PHP_BINARY,
                dirname(__DIR__).'/Support/Concurrency/http_worker.php',
                $configPath,
            ],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $stdoutPath, 'w'],
                2 => ['file', $stderrPath, 'w'],
            ],
            $pipes,
            base_path()
        );

        if (! is_resource($process)) {
            $this->fail('Unable to start the concurrency worker.');
        }

        fclose($pipes[0]);

        $worker = [
            'process' => $process,
            'config' => $configPath,
            'result' => $resultPath,
            'stdout' => $stdoutPath,
            'stderr' => $stderrPath,
        ];

        $this->isolatedProcesses[] = $worker;

        return $worker;
    }

    protected function waitForFile(string $path, float $timeoutSeconds = 20.0): void
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (! file_exists($path)) {
            if (microtime(true) >= $deadline) {
                $logs = '';

                foreach (glob($this->isolatedWorkDir.'/*.stderr.log') ?: [] as $log) {
                    $logs .= "\n--- ".basename($log)." ---\n".@file_get_contents($log);
                }

                foreach (glob($this->isolatedWorkDir.'/*.stdout.log') ?: [] as $log) {
                    $logs .= "\n--- ".basename($log)." ---\n".@file_get_contents($log);
                }

                $this->fail(
                    'Timed out waiting for concurrency signal: '.$path.$logs
                );
            }

            usleep(1000);
        }
    }

    /**
     * Wait until every file appears or the timeout expires. Returns the paths
     * that were observed. Used when a correct implementation may serialize a
     * worker before it reaches a test-only gate, so the parent cannot assume
     * that every worker will signal.
     *
     * @param  array<int, string>  $paths
     * @return array<int, string>
     */
    protected function waitForAnyFile(array $paths, float $timeoutSeconds = 2.0): array
    {
        $deadline = microtime(true) + $timeoutSeconds;
        $seen = [];

        while (microtime(true) < $deadline) {
            foreach ($paths as $path) {
                if (! array_key_exists($path, $seen) && file_exists($path)) {
                    $seen[$path] = true;
                }
            }

            if (count($seen) === count($paths)) {
                break;
            }

            usleep(1000);
        }

        return array_keys($seen);
    }

    /**
     * @param  array<string, mixed>  $worker
     * @return array<string, mixed>
     */
    protected function waitForWorker(array $worker, float $timeoutSeconds = 30.0): array
    {
        $deadline = microtime(true) + $timeoutSeconds;
        $status = null;

        while (microtime(true) < $deadline) {
            $status = proc_get_status($worker['process']);

            if (! ($status['running'] ?? false)) {
                break;
            }

            usleep(10000);
        }

        if ($status === null || ($status['running'] ?? false)) {
            proc_terminate($worker['process'], 9);
            @proc_close($worker['process']);

            $this->fail(
                'Concurrency worker timed out. stderr: '
                .(string) @file_get_contents($worker['stderr'])
            );
        }

        $exitCode = (int) ($status['exitcode'] ?? -1);
        @proc_close($worker['process']);

        $raw = @file_get_contents($worker['result']);
        $result = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($result)) {
            $this->fail(
                'Concurrency worker produced no valid result. exit='
                .$exitCode
                .' stdout: '.(string) @file_get_contents($worker['stdout'])
                .' stderr: '.(string) @file_get_contents($worker['stderr'])
            );
        }

        $result['exit_code'] = $exitCode;

        return $result;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    protected function assertWorkerHasNoTransportError(array $result): void
    {
        $this->assertSame(0, $result['exit_code'], 'Worker exited with an error.');
        $this->assertArrayNotHasKey(
            'exception',
            $result,
            'Worker raised an unhandled exception: '.($result['message'] ?? '')
        );
        $this->assertNotSame(0, $result['status'], 'Worker returned no HTTP response.');
    }

    protected function isolatedDb(): Connection
    {
        return DB::connection($this->isolatedConnection);
    }

    private function removeIsolatedDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.'/'.$entry;

            if (is_dir($path)) {
                $this->removeIsolatedDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
