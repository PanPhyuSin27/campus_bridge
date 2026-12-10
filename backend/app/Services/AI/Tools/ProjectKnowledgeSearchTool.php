<?php

namespace App\Services\AI\Tools;

use Illuminate\Support\Facades\Log;
use RuntimeException;

class ProjectKnowledgeSearchTool
{
    private const MAX_RESULTS = 5;
    private const MAX_QUERY_LENGTH = 300;
    private const MIN_SCORE = 2;

    private const STOP_WORDS = [
        'the', 'and', 'for', 'with', 'from', 'this', 'that',
        'what', 'where', 'when', 'which', 'does', 'how',
        'are', 'can', 'you', 'our', 'your', 'about',
        'show', 'find', 'explain', 'please', 'tell',
        'is', 'in', 'on', 'to', 'of', 'a', 'an',
        'ကို', 'က', 'မှာ', 'ဘယ်လို', 'ဘာ',
    ];

    /**
     * Search the local Campus_Bridge source-code index.
     */
    public function search(string $query): array
    {
        $query = trim($query);

        if ($query === '' || mb_strlen($query) > self::MAX_QUERY_LENGTH) {
            throw new \InvalidArgumentException(
                'Search query must contain between 1 and 300 characters.'
            );
        }

        $indexPath = storage_path(
            'app/ai-knowledge/project-index.jsonl'
        );

        if (! is_file($indexPath) || ! is_readable($indexPath)) {
            throw new RuntimeException(
                'Project knowledge index is unavailable. Please rebuild it.'
            );
        }

        $keywords = $this->extractKeywords($query);

        if ($keywords === []) {
            return [
                'query' => $query,
                'results' => [],
                'message' => 'No searchable keywords were found.',
            ];
        }

        $handle = fopen($indexPath, 'rb');

        if ($handle === false) {
            throw new RuntimeException(
                'Could not open the project knowledge index.'
            );
        }

        $matches = [];

        try {
            while (($line = fgets($handle)) !== false) {
                $record = json_decode($line, true);

                if (
                    ! is_array($record) ||
                    ! isset(
                        $record['path'],
                        $record['content'],
                        $record['start_line'],
                        $record['end_line']
                    )
                ) {
                    continue;
                }

                $score = $this->calculateScore(
                    $record,
                    $keywords
                );

                if ($score < self::MIN_SCORE) {
                    continue;
                }

                $matches[] = [
                    'score' => $score,
                    'path' => $record['path'],
                    'start_line' => $record['start_line'],
                    'end_line' => $record['end_line'],
                    'content' => $record['content'],
                ];
            }
        } finally {
            fclose($handle);
        }

        usort(
            $matches,
            fn(array $a, array $b): int =>
                $b['score'] <=> $a['score']
        );

        $results = array_slice(
            $matches,
            0,
            self::MAX_RESULTS
        );

        return [
            'query' => $query,
            'total_matches' => count($matches),
            'results' => array_map(
                fn(array $match): array => [
                    'file' => $match['path'],
                    'line_range' => [
                        'start' => $match['start_line'],
                        'end' => $match['end_line'],
                    ],
                    'relevance_score' => $match['score'],
                    'code' => $match['content'],
                ],
                $results
            ),
        ];
    }

    /**
     * Extract useful English and technical keywords.
     */
    private function extractKeywords(string $query): array
    {
        $query = mb_strtolower($query);

        preg_match_all(
            '/[\p{L}\p{N}_-]+/u',
            $query,
            $matches
        );

        $keywords = [];

        foreach ($matches[0] ?? [] as $word) {
            $word = trim($word, '_-');

            if (
                mb_strlen($word) < 2 ||
                in_array($word, self::STOP_WORDS, true)
            ) {
                continue;
            }

            $keywords[$word] = true;
        }

        return array_keys($keywords);
    }

    /**
     * Score source-code chunks based on keyword matches.
     */
    private function calculateScore(
        array $record,
        array $keywords
    ): int {
        $path = mb_strtolower($record['path']);
        $content = mb_strtolower($record['content']);

        $score = 0;

        foreach ($keywords as $keyword) {
            // A match in the file path is highly relevant.
            if (str_contains($path, $keyword)) {
                $score += 5;
            }

            // Count occurrences in source code.
            $occurrences = substr_count($content, $keyword);

            if ($occurrences > 0) {
                $score += min($occurrences, 10);
            }
        }

        return $score;
    }
}
