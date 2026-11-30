<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * scheduled_at is a naive DATETIME column. The future Booking API must persist
 * it as a UTC instant; peer-learning conflict checks read it as UTC and convert
 * it to Asia/Yangon before comparing it with mentor availability windows.
 */
#[Fillable([
    'peer_learning_match_id',
    'scheduled_at',
    'duration_minutes',
    'mode',
    'location_or_link',
    'notes',
    'status',
])]
// location_or_link and notes are private to the learner and mentor. They stay
// readable as attributes but are never emitted by array/JSON serialization.
#[Hidden(['location_or_link', 'notes'])]
class MentoringBooking extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
        ];
    }

    public function peerLearningMatch(): BelongsTo
    {
        return $this->belongsTo(PeerLearningMatch::class);
    }
}
