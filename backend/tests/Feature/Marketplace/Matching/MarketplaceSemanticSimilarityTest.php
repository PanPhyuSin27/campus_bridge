<?php

namespace Tests\Feature\Marketplace\Matching;

use App\Services\Matching\Support\SemanticSimilarityService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MarketplaceSemanticSimilarityTest extends TestCase
{
    private const ENDPOINT = 'http://127.0.0.1:8001/v1/embeddings';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.default' => 'array',
            'marketplace_matching.ai.enabled' => true,
            'marketplace_matching.ai.url' => 'http://127.0.0.1:8001',
            'marketplace_matching.ai.batch_size' => 2,
        ]);
        Cache::store('array')->clear();

        Http::preventStrayRequests();
    }

    public function test_disabled_ai_makes_no_requests(): void
    {
        config(['marketplace_matching.ai.enabled' => false]);
        Http::fake([self::ENDPOINT => Http::response()]);
        $this->assertSame([], app(SemanticSimilarityService::class)->embeddings(['Laptop']));
        Http::assertNothingSent();
    }

    public function test_requests_batch_deduplicate_and_cache_exact_title_inputs(): void
    {
        config(['marketplace_matching.ai.token' => 'internal-test']);
        Http::fake([self::ENDPOINT => fn (Request $request) => Http::response(
            $this->payload(array_map(fn (string $title): array => $this->vector($title === 'Chair' ? 1 : 0), $request['texts'])),
        )]);
        $service = app(SemanticSimilarityService::class);
        $input = ["\u{00a0}Laptop\u{3000}", 'Laptop', 'Chair', 'လက်အိတ်', ' ', str_repeat('x', 181)];
        $vectors = $service->embeddings($input);
        $this->assertSame(1, $vectors[SemanticSimilarityService::titleKey('Laptop')][0]);
        $this->assertSame(1, $vectors[SemanticSimilarityService::titleKey('Chair')][1]);
        $this->assertCount(3, $vectors);
        Http::assertSentCount(2);
        $this->assertSame([['Laptop', 'Chair'], ['လက်အိတ်']], Http::recorded()->map(
            static fn (array $exchange): array => $exchange[0]['texts'],
        )->all());
        Http::assertSent(static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer internal-test'));
        $this->assertSame($vectors, $service->embeddings($input));
        Http::assertSentCount(2);

        $service->embeddings(['Laptop revised']);
        config(['marketplace_matching.ai.identity.revision' => 'new-test-revision']);
        $service->embeddings(['Laptop']);
        Http::assertSentCount(4);

        $artifact = config('marketplace_matching.ai.identity.artifact_version');
        config(['marketplace_matching.ai.identity.artifact_version' => explode(';layout=', $artifact, 2)[0]]);
        $service->embeddings(['Laptop']);
        Http::assertSentCount(5);
    }

    #[DataProvider('rejectedResponses')]
    public function test_invalid_responses_fail_closed_and_open_a_short_cooldown(string $failure): void
    {
        Http::fake([self::ENDPOINT => match ($failure) {
            'busy' => Http::response([], 429),
            'unavailable' => Http::response([], 503),
            'malformed' => Http::response('{not-json'),
            'model' => Http::response(['model' => 'other'] + $this->payload([$this->vector(0)])),
            'revision' => Http::response(['revision' => 'other'] + $this->payload([$this->vector(0)])),
            'runtime' => Http::response(['runtime_version' => 'other'] + $this->payload([$this->vector(0)])),
            'artifact' => Http::response(['artifact_version' => 'other'] + $this->payload([$this->vector(0)])),
            'dimension' => Http::response($this->payload([[1]])),
            'count' => Http::response($this->payload([])),
            'nonfinite' => Http::response(str_replace(
                '"FLOAT"', '1e400', json_encode($this->payload([['FLOAT', ...array_fill(0, 383, 0)]])),
            )),
            'nonunit' => Http::response($this->payload([array_fill(0, 384, 0)])),
        }]);

        $service = app(SemanticSimilarityService::class);
        $this->assertSame([], $service->embeddings(['Laptop']));
        $this->assertSame([], $service->embeddings(['Chair']));
        Http::assertSentCount(1);
    }

    public static function rejectedResponses(): array
    {
        $cases = ['busy', 'unavailable', 'malformed', 'model', 'revision', 'runtime', 'artifact',
            'dimension', 'count', 'nonfinite', 'nonunit'];

        return array_combine($cases, array_map(static fn (string $case): array => [$case], $cases));
    }

    public function test_connection_timeout_uses_no_retry(): void
    {
        Http::fake([self::ENDPOINT => Http::failedConnection('cURL error 28: Operation timed out')]);
        $this->assertSame([], app(SemanticSimilarityService::class)->embeddings(['Laptop', 'Chair', 'Lamp']));
        Http::assertSentCount(1);
    }

    public function test_budget_spans_batches(): void
    {
        config(['marketplace_matching.ai.budget' => 0.15]);
        Http::fake([self::ENDPOINT => function (Request $request) {
            usleep(175000);

            return Http::response($this->payload(array_fill(0, count($request['texts']), $this->vector(0))));
        }]);

        $this->assertCount(2, app(SemanticSimilarityService::class)->embeddings(['Laptop', 'Chair', 'Lamp']));
        Http::assertSentCount(1);
    }

    private function payload(array $vectors): array
    {
        return config('marketplace_matching.ai.identity') + ['embeddings' => $vectors];
    }

    private function vector(int $position): array
    {
        $vector = array_fill(0, 384, 0);
        $vector[$position] = 1;

        return $vector;
    }
}
