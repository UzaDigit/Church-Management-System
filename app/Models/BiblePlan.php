<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiblePlan extends Model
{
    protected $guarded = [];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public function user() { return $this->belongsTo(User::class); }
}
