<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;


use Illuminate\Database\Eloquent\Factories\HasFactory;
class CampusLocation extends Model
{
    use HasFactory;

    protected $table = 'campus_locations';

    protected $fillable = [
        'name',
        'building',
        'description',
        'is_active',
    ];


    public function mentorProfiles()
    {
        return $this->hasMany(MentorProfile::class, 'campus_location_id');
    }
 
    public function learningRequests()
    {
        return $this->hasMany(PeerLearningRequest::class, 'campus_location_id');
    }
}