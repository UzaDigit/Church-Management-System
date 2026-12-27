<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeletedRecord extends Model
{
    public const DAYS = 30;

    protected $guarded = ['id'];

    protected $hidden = ['data'];
}
