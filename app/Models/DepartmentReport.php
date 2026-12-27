<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DepartmentReport extends Model
{
    public const FIELDS = ['work', 'achievements', 'challenges', 'plans', 'needs'];

    protected $guarded = ['id'];

    protected function casts(): array { return ['texts' => 'array', 'sent_at' => 'datetime']; }

    public function department() { return $this->belongsTo(Department::class); }
}
