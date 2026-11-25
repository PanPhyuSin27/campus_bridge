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
<<<<<<< HEAD
=======
    'online_link',
>>>>>>> c6389ac693544cf6c13045c6ad7fca8769033fcb
    'custom_topic_id',
])]
class PeerLearningRequest extends Model
{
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
