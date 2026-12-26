<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudyClass extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_open' => 'boolean'];
    }

    public function students() { return $this->belongsToMany(User::class); }

    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }

    public function centre() { return $this->belongsTo(Centre::class); }
}
