<?php

declare(strict_types=1);

use App\Models\MentoringBooking;
use App\Models\MentorPost;
use App\Models\PeerLearningMatch;
use App\Repositories\Contracts\Mentor\MentorPostRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\MentoringBookingRepositoryInterface;
use App\Repositories\Contracts\PeerLearning\PeerLearningMatchRepositoryInterface;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\ConcurrencyGate;
use Tests\Support\Concurrency\GatedMentoringBookingRepository;
use Tests\Support\Concurrency\GatedMentorPostRepository;
use Tests\Support\Concurrency\GatedPeerLearningMatchRepository;

$backend = dirname(__DIR__, 3);

require $backend.'/vendor/autoload.php';

$configPath = $argv[1] ?? '';
$config = json_decode(
    (string) file_get_contents($configPath),
    true,
    512,
    JSON_THROW_ON_ERROR
);

/** @var Application $app */
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config(['database.connections.concurrency' => $config['database']]);
config(['database.default' => 'concurrency']);
DB::purge('concurrency');
DB::setDefaultConnection('concurrency');

$gateConfig = $config['gate'] ?? null;

if (is_array($gateConfig) && isset($gateConfig['repository'])) {
    $gate = new ConcurrencyGate(
        $gateConfig['before_signal'] ?? null,
        $gateConfig['after_signal'] ?? null,
        $gateConfig['release'] ?? null,
        (float) ($gateConfig['timeout'] ?? 30)
    );

    if ($gateConfig['repository'] === 'match') {
        $app->bind(
            PeerLearningMatchRepositoryInterface::class,
            fn () => new GatedPeerLearningMatchRepository(
                new PeerLearningMatch,
                $gate
            )
        );
    } elseif ($gateConfig['repository'] === 'mentor_post') {
        $app->bind(
            MentorPostRepositoryInterface::class,
            fn () => new GatedMentorPostRepository(
                new MentorPost,
                $gate
            )
        );
    } elseif ($gateConfig['repository'] === 'booking') {
        $app->bind(
            MentoringBookingRepositoryInterface::class,
            fn () => new GatedMentoringBookingRepository(
                new MentoringBooking,
                $gate
            )
        );
    }
}

if (isset($config['started'])) {
    file_put_contents($config['started'], (string) getmypid());
}

$barrier = $config['barrier'];
$barrierDeadline = microtime(true) + 30;

while (! file_exists($barrier)) {
    if (microtime(true) >= $barrierDeadline) {
        file_put_contents(
            $config['result'],
            json_encode(['ok' => false, 'error' => 'barrier timeout'])
        );
        exit(1);
    }

    usleep(1000);
}

try {
    $request = Request::create(
        $config['path'],
        $config['method'],
        $config['body'] ?? [],
        [],
        [],
        [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$config['token'],
        ]
    );

    $response = $app->make(HttpKernel::class)->handle($request);
    $status = $response->getStatusCode();
    $body = json_decode((string) $response->getContent(), true);

    $result = [
        'ok' => $status >= 200 && $status < 300,
        'status' => $status,
        'body' => $body,
        'pid' => getmypid(),
    ];
} catch (Throwable $exception) {
    $result = [
        'ok' => false,
        'status' => 0,
        'exception' => get_class($exception),
        'message' => $exception->getMessage(),
        'pid' => getmypid(),
    ];
}

file_put_contents($config['result'], json_encode($result));
