<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'peer_learning_request_id',
    'mentor_profile_id',
    'mentor_post_id',
    'message',
    'status',
    'confirmed_arrangement_version',
    'confirmed_arrangement_snapshot',
    'arrangement_confirmed_at',
])]
class PeerLearningMatch extends Model
{
    /**
     * Match statuses that still depend on the arrangement they were matched
     * against, and therefore can require reconfirmation.
     *
     * @var array<int, string>
     */
    public const CONFIRMABLE_STATUSES = ['pending', 'accepted'];

    protected function casts(): array
    {
        return [
            'confirmed_arrangement_version' => 'integer',
            'confirmed_arrangement_snapshot' => 'array',
            'arrangement_confirmed_at' => 'datetime',
        ];
    }

    /**
     * True when the learner has not yet acknowledged the post's current
     * arrangement. Confirmation state is deliberately separate from `status`:
     * a match stays pending or accepted while awaiting reconfirmation.
     */
    public function requiresReconfirmation(): bool
    {
        if (! in_array($this->status, self::CONFIRMABLE_STATUSES, true)) {
            return false;
        }

        $post = $this->mentorPost;

        if ($post === null) {
            return false;
        }

        return (int) $this->confirmed_arrangement_version < (int) $post->arrangement_version;
    }

    /**
     * Match statuses that occupy a mentor post's participant capacity.
     *
     * Pending, rejected and cancelled matches do not occupy capacity, so a
     * post can hold far more pending requests than it has seats.
     *
     * @var array<int, string>
     */
    public const OCCUPYING_STATUSES = ['accepted', 'completed'];

    public function peerLearningRequest(): BelongsTo
    {
        return $this->belongsTo(PeerLearningRequest::class);
    }

    public function mentorProfile(): BelongsTo
    {
        return $this->belongsTo(MentorProfile::class);
    }

    public function mentorPost(): BelongsTo
    {
        return $this->belongsTo(MentorPost::class, 'mentor_post_id');
    }

    public function mentoringBookings(): HasMany
    {
        return $this->hasMany(MentoringBooking::class);
    }
}
