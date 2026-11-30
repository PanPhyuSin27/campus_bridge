<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'mentor_profile_id',
    'subject_offering_id',
    'custom_topic_id',
    'title',
    'description',
    'teaching_mode',
    'meeting_platform',
    'meeting_url',
    'campus_location_id',
    'status',
    'max_participants',
])]
// meeting_url is a private join link. Model attribute access and explicit
// resources keep working, but array/JSON serialization never reveals it.
#[Hidden(['meeting_url'])]
/**
 * Booking capacity is stored on the post. A future booking integration must
 * reject any confirmed booking that would exceed max_participants.
 */
class MentorPost extends Model
{
    public function mentorProfile(): BelongsTo
    {
        return $this->belongsTo(MentorProfile::class, 'mentor_profile_id');
    }

    public function customTopic(): BelongsTo
    {
        return $this->belongsTo(CustomTopic::class, 'custom_topic_id');
    }

    public function customTopics(): BelongsToMany
    {
        return $this->belongsToMany(
            CustomTopic::class,
            'mentor_post_topics',
            'mentor_post_id',
            'custom_topic_id'
        );
    }

    public function subjectOffering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class, 'subject_offering_id');
    }

    public function campusLocation(): BelongsTo
    {
        return $this->belongsTo(CampusLocation::class, 'campus_location_id');
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(Availability::class, 'mentor_post_id');
    }

    public function peerLearningMatches(): HasMany
    {
        return $this->hasMany(PeerLearningMatch::class, 'mentor_post_id');
    }
}
