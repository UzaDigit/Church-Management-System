<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Backup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['ok' => 'boolean', 'bytes' => 'integer', 'records' => 'integer']; }
}
