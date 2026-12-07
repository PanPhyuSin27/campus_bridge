<?php

namespace App\Services\Matching\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JsonException;

final class MarketplaceEmbeddingClient
{
    /**
     * @param  list<string>  $titles
     * @param  array<string, mixed>  $settings
     * @return ?list<list<float|int>>
     */
    public function fetch(array $titles, array $settings, float $remaining): ?array
    {
        $timeout = min((float) $settings['timeout'], $remaining);
        if ($timeout < 0.002 || $titles === [] || count($titles) > 32) {
            return null;
        }

        try {
            $body = json_encode(['texts' => $titles], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if (strlen($body) > 65536) {
                return null;
            }

            $request = Http::acceptJson()
                ->timeout($timeout)
                ->connectTimeout(max(0.001, min($timeout, (float) $settings['connect_timeout'])))
                ->withOptions(['allow_redirects' => false])
                ->withBody($body, 'application/json');
            if ((string) $settings['token'] !== '') {
                $request->withToken((string) $settings['token']);
            }

            $response = $request->post(rtrim((string) $settings['url'], '/').'/v1/embeddings');
            if (! $response->ok() || strlen($response->body()) > 1048576) {
                return null;
            }
            // Keep JSON objects distinct from lists, including objects with numeric keys.
            $payload = json_decode($response->body(), false, 16, JSON_THROW_ON_ERROR);
        } catch (ConnectionException|JsonException) {
            return null;
        }

        if (! is_object($payload)) {
            return null;
        }

        foreach ($settings['identity'] as $key => $expected) {
            if (($payload->{$key} ?? null) !== $expected) {
                return null;
            }
        }

        $vectors = $payload->embeddings ?? null;
        if (! is_array($vectors) || count($vectors) !== count($titles)) {
            return null;
        }
        foreach ($vectors as $vector) {
            if (! CosineSimilarity::isUnitVector($vector, $settings['identity']['dimensions'])) {
                return null;
            }
        }

        return $vectors;
    }
}
