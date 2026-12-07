<?php

namespace App\Http\Requests\Marketplace;

use App\Models\MarketplaceListing;
use Illuminate\Foundation\Http\FormRequest;

class MarketplaceRecommendationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', MarketplaceListing::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return $this->query();
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'limit' => [
                'sometimes',
                'integer',
                'min:'.config('marketplace_matching.min_result_limit', 1),
                'max:'.config('marketplace_matching.max_result_limit', 50),
            ],
            'page' => $this->routeIs('api.v1.marketplace.matches.listing')
                ? ['missing']
                : ['sometimes', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    public function limit(): ?int
    {
        $limit = $this->validated('limit');

        return $limit === null ? null : (int) $limit;
    }

    public function page(): int
    {
        return (int) $this->validated('page', 1);
    }
}
