<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use Throwable;

#[Signature('app:build-project-knowledge-index')]
#[Description('Build a searchable knowledge index from Campus_Bridge source code')]
class BuildProjectKnowledgeIndex extends Command
{
    private const ALLOWED_EXTENSIONS = [
        'php', 'vue', 'ts', 'js', 'json', 'md',
    ];

    private const CHUNK_LINES = 80;
    private const OVERLAP_LINES = 10;
    private const MAX_FILE_SIZE = 262144;

    public function handle(): int
    {
        $projectRoot = realpath(base_path('..'));

        if ($projectRoot === false) {
            $this->error('Project root could not be found.');
            return self::FAILURE;
        }

        $directories = [
            'backend/app/Http/Controllers',
            'backend/app/Services',
            'backend/app/Models',
            'backend/app/Http/Requests',
            'backend/routes',
            'backend/database/migrations',
            'frontend/src/features',
            'frontend/src/components',
            'frontend/src/composables',
            'frontend/src/router',
        ];

        $indexDirectory = storage_path('app/ai-knowledge');

        if (! is_dir($indexDirectory)) {
            mkdir($indexDirectory, 0755, true);
        }

        $outputPath = $indexDirectory . DIRECTORY_SEPARATOR . 'project-index.jsonl';
        $temporaryPath = $outputPath . '.tmp';

        $output = fopen($temporaryPath, 'wb');

        if ($output === false) {
            $this->error('Could not create the index file.');
            return self::FAILURE;
        }

        $fileCount = 0;
        $chunkCount = 0;
        $skippedCount = 0;

        try {
            foreach ($directories as $directory) {
                $absoluteDirectory = $projectRoot . DIRECTORY_SEPARATOR
                    . str_replace('/', DIRECTORY_SEPARATOR, $directory);

                if (! is_dir($absoluteDirectory)) {
                    $this->warn("Directory not found: {$directory}");
                    continue;
                }

                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator(
                        $absoluteDirectory,
                        FilesystemIterator::SKIP_DOTS
                    )
                );

                foreach ($iterator as $file) {
                    if (! $file->isFile() || $file->isLink()) {
                        continue;
                    }

                    $path = $file->getRealPath();

                    if ($path === false || ! str_starts_with(
                        $path,
                        $projectRoot . DIRECTORY_SEPARATOR
                    )) {
                        $skippedCount++;
                        continue;
                    }

                    $extension = strtolower($file->getExtension());

                    if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
                        continue;
                    }

                    if (
                        $file->getSize() <= 0 ||
                        $file->getSize() > self::MAX_FILE_SIZE
                    ) {
                        $skippedCount++;
                        continue;
                    }

                    $filename = strtolower($file->getFilename());

                    if (
                        str_starts_with($filename, '.env') ||
                        str_contains($filename, 'secret') ||
                        str_contains($filename, 'credential') ||
                        str_ends_with($filename, '.lock')
                    ) {
                        $skippedCount++;
                        continue;
                    }

                    $content = file_get_contents($path);

                    if ($content === false || str_contains($content, "\0")) {
                        $skippedCount++;
                        continue;
                    }

                    $content = $this->redactSecrets($content);
                    $lines = preg_split('/\r\n|\r|\n/', $content);

                    if ($lines === false || count($lines) === 0) {
                        $skippedCount++;
                        continue;
                    }

                    $relativePath = str_replace(
                        DIRECTORY_SEPARATOR,
                        '/',
                        substr($path, strlen($projectRoot) + 1)
                    );

                    $fileCount++;

                    $totalLines = count($lines);
                    $start = 0;

                    while ($start < $totalLines) {
                        $end = min(
                            $start + self::CHUNK_LINES,
                            $totalLines
                        );

                        $chunkLines = array_slice(
                            $lines,
                            $start,
                            $end - $start
                        );

                        $record = [
                            'path' => $relativePath,
                            'extension' => $extension,
                            'start_line' => $start + 1,
                            'end_line' => $end,
                            'content' => implode("\n", $chunkLines),
                        ];

                        $json = json_encode(
                            $record,
                            JSON_UNESCAPED_UNICODE |
                            JSON_UNESCAPED_SLASHES
                        );

                        if ($json === false || fwrite($output, $json . "\n") === false) {
                            throw new \RuntimeException('Failed to write index data.');
                        }

                        $chunkCount++;

                        if ($end >= $totalLines) {
                            break;
                        }

                        $start = $end - self::OVERLAP_LINES;
                    }
                }
            }

            fclose($output);
            $output = null;

            if (! rename($temporaryPath, $outputPath)) {
                throw new \RuntimeException('Could not finalize the index file.');
            }
        } catch (Throwable $exception) {
            if (is_resource($output)) {
                fclose($output);
            }

            if (file_exists($temporaryPath)) {
                unlink($temporaryPath);
            }

            $this->error('Index build failed: ' . $exception->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Project Knowledge Index built successfully.');
        $this->table(
            ['Item', 'Count'],
            [
                ['Source files indexed', $fileCount],
                ['Knowledge chunks created', $chunkCount],
                ['Files skipped', $skippedCount],
            ]
        );

        $this->info('Index location: storage/app/ai-knowledge/project-index.jsonl');

        return self::SUCCESS;
    }

    private function redactSecrets(string $content): string
    {
        $content = preg_replace(
            '/((?:api[_-]?key|client[_-]?secret|password|secret|access[_-]?token|refresh[_-]?token)\s*["\']?\s*[:=]\s*["\']?)([^"\'\s,;]+)(["\']?)/i',
            '$1[REDACTED]$3',
            $content
        ) ?? $content;

        $content = preg_replace(
            '/(Bearer\s+)[A-Za-z0-9._~+\/=-]+/i',
            '$1[REDACTED]',
            $content
        ) ?? $content;

        return $content;
    }
}
