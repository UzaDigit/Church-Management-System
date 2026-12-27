<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use Concerns\CanBeSuspended;

    protected $guarded = ['id'];

    public function assignee() { return $this->belongsTo(User::class, 'assigned_to'); }

    public function department() { return $this->belongsTo(Department::class); }
}
