<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomTopic extends Model
{
    use HasFactory;

    protected $table = 'custom_topics';

    protected $fillable = [
        'user_id',
        'title',
        'subtitle',
        'description',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function learningRequests()
    {
        return $this->hasMany(PeerLearningRequest::class, 'custom_topic_id');
    }
}
