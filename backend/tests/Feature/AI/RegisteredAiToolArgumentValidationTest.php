<?php

namespace Tests\Feature\AI;

use App\Http\Controllers\Api\V1\AI\AIChatController;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

final class RegisteredAiToolArgumentValidationTest extends TestCase
{
    private const VALID_ARGUMENTS = [
        'browse_marketplace' => ['listing_type' => 'wanted'],
        'browse_study_materials' => [],
        'search_study_materials' => ['keyword' => 'biology'],
        'search_public_listings' => ['keyword' => 'phone', 'listing_type' => 'sale'],
        'search_mentors' => ['keyword' => 'Java'],
        'get_marketplace_summary' => ['scope' => 'received_offers'],
        'get_my_marketplace_listings' => [
            'listing_title' => 'Phone',
            'listing_type' => 'sale',
            'status' => 'active',
        ],
        'get_my_marketplace_transactions' => [
            'scope' => 'received_offers',
            'listing_title' => 'Phone',
            'listing_type' => 'wanted',
            'status' => 'accepted',
        ],
        'get_my_post_incoming_requests' => ['post_title' => 'Phone', 'listing_type' => 'sale'],
        'get_my_post_incoming_offers' => [
            'post_title' => 'Need a phone',
            'listing_type' => 'wanted',
            'status' => 'accepted',
        ],
    ];

    private const DECLARED_ARGUMENTS = [
        'browse_marketplace' => ['listing_type'],
        'browse_study_materials' => [],
        'search_study_materials' => ['keyword'],
        'search_public_listings' => ['keyword', 'listing_type'],
        'search_mentors' => ['keyword'],
        'get_marketplace_summary' => ['scope'],
        'get_my_marketplace_listings' => ['listing_title', 'listing_type', 'status'],
        'get_my_marketplace_transactions' => ['scope', 'listing_title', 'listing_type', 'status'],
        'get_my_post_incoming_requests' => ['post_title', 'listing_type'],
        'get_my_post_incoming_offers' => ['post_title', 'listing_type', 'status'],
    ];

    #[Test]
    public function every_registered_tool_accepts_its_declared_valid_argument_shape(): void
    {
        $declarations = $this->declarations();
        $this->assertSame(array_keys(self::DECLARED_ARGUMENTS), array_column($declarations, 'name'));

        foreach ($declarations as $declaration) {
            $name = $declaration['name'];
            $properties = array_keys($declaration['parameters']['properties'] ?? []);
            $this->assertSame(self::DECLARED_ARGUMENTS[$name], $properties, "Unexpected declaration for {$name}.");

            $validation = $this->validate($name, self::VALID_ARGUMENTS[$name]);
            $this->assertTrue($validation['valid'], "Valid arguments rejected for {$name}.");
            $this->assertSame(self::VALID_ARGUMENTS[$name], $validation['arguments']);
        }
    }

    #[Test]
    public function every_registered_tool_rejects_identifier_and_unknown_arguments_before_dispatch(): void
    {
        $controller = app(AIChatController::class);
        $execute = new ReflectionMethod(AIChatController::class, 'executeTool');
        $user = new User;

        foreach (array_keys(self::DECLARED_ARGUMENTS) as $name) {
            foreach (['listing_id', 'source_listing_id', 'transaction_id', 'user_id', 'unexpected', 'nested'] as $key) {
                $arguments = self::VALID_ARGUMENTS[$name] + [$key => ['user_id' => 999]];
                $result = $execute->invoke($controller, $name, $arguments, $user);

                $this->assertSame('unexpected_arguments', $result['error'], "{$name} accepted {$key}.");
                $this->assertSame('error', $result['status']);
                $this->assertSame(
                    'The tool received unsupported arguments. Use only its declared arguments.',
                    $result['message'],
                );
            }
        }
    }

    #[Test]
    public function required_types_and_enum_values_are_validated_with_safe_errors(): void
    {
        $invalidArguments = [
            ['search_study_materials', []],
            ['search_study_materials', ['keyword' => ['nested' => 'biology']]],
            ['search_study_materials', ['keyword' => " \t "]],
            ['search_public_listings', ['keyword' => 'phone', 'listing_type' => 'book']],
            ['search_mentors', ['keyword' => 42]],
            ['get_marketplace_summary', ['scope' => ['received_offers']]],
            ['get_marketplace_summary', ['scope' => 'by_listing_id']],
            ['get_my_marketplace_listings', ['status' => 'available']],
            ['get_my_marketplace_transactions', ['scope' => 'offers']],
            ['get_my_post_incoming_requests', []],
            ['get_my_post_incoming_requests', ['post_title' => 'Phone', 'listing_type' => 'invalid']],
            ['get_my_post_incoming_offers', ['status' => 'waiting']],
            ['browse_marketplace', ['listing_type' => ['sale']]],
            ['browse_marketplace', ['listing_type' => 'books']],
        ];

        foreach ($invalidArguments as [$name, $arguments]) {
            $result = $this->execute($name, $arguments);

            $this->assertSame('error', $result['status'], "{$name} accepted invalid arguments.");
            $this->assertSame('invalid_arguments', $result['error']);
            $this->assertSame(['status', 'error', 'message'], array_keys($result));
            $this->assertSame('The tool arguments are invalid or incomplete.', $result['message']);
        }
    }

    /** @return list<array<string, mixed>> */
    private function declarations(): array
    {
        $method = new ReflectionMethod(AIChatController::class, 'getFunctionDeclarations');

        return $method->invoke(app(AIChatController::class));
    }

    /** @return array<string, mixed> */
    private function validate(string $name, array $arguments): array
    {
        $method = new ReflectionMethod(AIChatController::class, 'validateToolArguments');

        return $method->invoke(app(AIChatController::class), $name, $arguments);
    }

    /** @return array<string, mixed> */
    private function execute(string $name, array $arguments): array
    {
        $method = new ReflectionMethod(AIChatController::class, 'executeTool');

        return $method->invoke(app(AIChatController::class), $name, $arguments, new User);
    }
}
