<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One meeting of a mentor and a disciple. The prayer points are only for the two of them. */
class MentorMeeting extends Model
{
    protected $guarded = ['id'];

    public function mentorship() { return $this->belongsTo(Mentorship::class); }
}
