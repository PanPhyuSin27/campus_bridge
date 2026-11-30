<?php

namespace App\Http\Resources\Mentor;

use App\Http\Resources\Mentor\Concerns\FormatsMentorDiscovery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicMentorSummaryResource extends JsonResource
{
    use FormatsMentorDiscovery;

    public function toArray(Request $request): array
    {
        return $this->mentorSummaryPayload($this->resource);
    }
}
