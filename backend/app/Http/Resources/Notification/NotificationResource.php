<?php

namespace App\Http\Resources\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'type' => $this->type,
            'data' => $this->data ?? [],
            'read_at' => $this->read_at
                ? Carbon::parse($this->read_at, 'UTC')->utc()->toISOString()
                : null,
            'created_at' => $this->created_at
                ? Carbon::parse($this->created_at, 'UTC')->utc()->toISOString()
                : null,
        ];
    }
}
