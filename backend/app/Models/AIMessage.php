<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'conversation_id',
    'role',
    'content',
    'metadata',
])]
class AIMessage extends Model
{
    protected $table = 'ai_messages';
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(
            AIConversation::class,
            'conversation_id'
        );
    }

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }
}
