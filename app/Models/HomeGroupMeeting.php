<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeGroupMeeting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['held' => 'boolean', 'visitors' => 'integer', 'saved' => 'integer']; }

    public function group() { return $this->belongsTo(HomeGroup::class, 'home_group_id'); }

    public function people() { return $this->belongsToMany(User::class, 'home_group_attendance'); }
}
