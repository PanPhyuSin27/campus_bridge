<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'learner_id',
    'subject_offering_id',
    'title',
    'description',
    'learning_goal',
    'preferred_mode',
    'preferred_availability',
    'preferred_start_date',
    'preferred_end_date',
    'preferred_start_time',
    'preferred_end_time',
    'status',
    'availability_id',
    'custom_topic_id',
    'source',
])]
class PeerLearningRequest extends Model
{
    /** A normal, publicly visible Learning Needs Feed request. */
    public const SOURCE_FEED = 'feed';

    /**
     * An internal request created by a Direct Mentor Request. It exists only to
     * anchor a mentor match and must never be treated as a public learning need.
     */
    public const SOURCE_DIRECT = 'direct';

    /**
     * The student who created the peer learning request.
     */
    public function learner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'learner_id');
    }

    public function subjectOffering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class);
    }

    public function peerLearningMatches(): HasMany
    {
        return $this->hasMany(PeerLearningMatch::class);
    }

    public function availability(): BelongsTo
    {
        return $this->belongsTo(Availability::class, 'availability_id');
    }

    public function customTopic(): BelongsTo
    {
        return $this->belongsTo(CustomTopic::class, 'custom_topic_id')->withTrashed();
    }
}
