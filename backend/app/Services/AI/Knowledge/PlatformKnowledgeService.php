<?php

namespace App\Services\AI\Knowledge;

class PlatformKnowledgeService
{
    public function load(): string
    {
        return $this->read(
            resource_path('ai-knowledge/peer-learning.md')
        );
    }

    public function loadMarketplace(): string
    {
        return $this->read(
            resource_path('ai-knowledge/marketplace.md')
        );
    }

    private function read(string $path): string
    {

        if (!is_file($path) || !is_readable($path)) {
            return '';
        }

        $content = @file_get_contents($path);

        return $content === false
            ? ''
            : trim($content);
    }
}
