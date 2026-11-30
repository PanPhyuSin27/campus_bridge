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
])]
class PeerLearningMatch extends Model
{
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
