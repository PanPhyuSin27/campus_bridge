<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\Events\Looping;
use Symfony\Component\Console\Input\ArgvInput;

require getcwd().'/vendor/autoload.php';

$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);

if (($argv[1] ?? '') === 'worker') {
    $announced = false;
    $app->make('events')->listen(Looping::class, function () use (&$announced): void {
        if (! $announced) {
            fwrite(STDOUT, "CampusBridge queue worker ready\n");
            $announced = true;
        }
    });

    exit($app->handleCommand(new ArgvInput(['artisan', 'queue:work', ...array_slice($argv, 2)])));
}

function rejectStartup(string $message): never
{
    echo json_encode(['error' => $message], JSON_THROW_ON_ERROR);
    exit(1);
}

try {
    $kernel->bootstrap();
    $commands = $kernel->all();
} catch (Throwable) {
    rejectStartup('Laravel could not load its configuration. Check backend/.env and the locked Composer dependencies.');
}

if (! $app->environment('local', 'testing')) {
    rejectStartup('The development launcher requires APP_ENV=local or an isolated testing configuration.');
}

if (! config('app.key')) {
    rejectStartup('Set your approved local APP_KEY in backend/.env before starting.');
}

if (! class_exists(Laravel\Reverb\ReverbServiceProvider::class) || ! isset($commands['reverb:start'])) {
    rejectStartup('Artisan reverb:start is unavailable. Run composer install and php artisan package:discover in backend.');
}

$broadcast = config('broadcasting.default');
if (config("broadcasting.connections.{$broadcast}.driver") !== 'reverb') {
    rejectStartup('BROADCAST_CONNECTION must select the Reverb driver for realtime notifications.');
}

$publisher = config("broadcasting.connections.{$broadcast}");
$appKey = $publisher['key'] ?? null;
$reverbApp = collect(config('reverb.apps.apps'))->first(fn (array $candidate): bool =>
    ($candidate['key'] ?? null) === $appKey
    && ($candidate['app_id'] ?? null) === ($publisher['app_id'] ?? null)
    && ($candidate['secret'] ?? null) === ($publisher['secret'] ?? null)
);
if (! $appKey || ! ($publisher['app_id'] ?? null) || ! ($publisher['secret'] ?? null) || ! $reverbApp) {
    rejectStartup('Complete the local Reverb app ID, key, and secret in backend/.env.');
}

$queueName = config('queue.default');
$queue = config("queue.connections.{$queueName}");
if (($queue['driver'] ?? null) !== 'database' || ! isset($commands['queue:work'])) {
    rejectStartup('QUEUE_CONNECTION must select the Laravel database queue.');
}

if (($argv[1] ?? '') === 'scheduler' && ! isset($commands['schedule:work'])) {
    rejectStartup('Artisan schedule:work is unavailable.');
}

$database = $app->make('db');
$connections = array_unique([$database->getDefaultConnection(), $queue['connection'] ?? $database->getDefaultConnection()]);
foreach ($connections as $name) {
    try {
        $connection = $database->connection($name);
        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true) && (int) $connection->getConfig('port') === 13307) {
            rejectStartup('The development launcher cannot use the isolated acceptance MySQL port 13307.');
        }
        if ($connection->getDriverName() === 'sqlite' && ! is_file($connection->getDatabaseName())) {
            rejectStartup('Use an existing SQLite file or the team development MySQL database. Startup does not create a database.');
        }
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb', 'sqlite'], true)) {
            rejectStartup('Configure an existing MySQL database or an isolated SQLite file.');
        }
        $connection->selectOne('SELECT 1', [], false);
    } catch (Throwable) {
        rejectStartup('The configured application or database queue connection is unreachable. Check the database service and backend/.env.');
    }
}

try {
    $migrator = $app->make('migrator');
    $repository = $migrator->getRepository();
    $pending = array_diff(array_keys($migrator->getMigrationFiles($app->databasePath('migrations'))), $repository->repositoryExists() ? $repository->getRan() : []);
    if ($pending !== []) {
        rejectStartup('Pending migrations require review and owner approval: '.implode(', ', $pending));
    }

    $queueConnection = $database->connection($queue['connection'] ?? null);
    if (! $queueConnection->getSchemaBuilder()->hasTable($queue['table'])) {
        rejectStartup('The configured database queue table is missing. Review the queue configuration and applicable migrations.');
    }
} catch (Throwable) {
    rejectStartup('Laravel could not check migration history or the database queue table.');
}

$server = config('reverb.servers.reverb');

echo json_encode([
    'ai' => [
        'enabled' => config('marketplace_matching.ai.enabled'),
        'url' => config('marketplace_matching.ai.url'),
        'identity' => config('marketplace_matching.ai.identity'),
    ],
    'appUrl' => config('app.url'),
    'databaseDriver' => $database->connection()->getDriverName(),
    'queueConnection' => $queueName,
    'queue' => $queue['queue'],
    'queueRetryAfter' => $queue['retry_after'],
    'reverb' => [
        'host' => $server['host'],
        'port' => $server['port'],
        'path' => $server['path'],
        'publisher' => array_intersect_key($publisher['options'], array_flip(['host', 'port', 'scheme'])),
        'keyHash' => hash('sha256', $appKey),
    ],
], JSON_THROW_ON_ERROR);
