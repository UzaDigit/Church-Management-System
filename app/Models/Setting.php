<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Choices an administrator makes in System setup, one row for each group. */
class Setting extends Model
{
    protected $guarded = [];

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array { return ['value' => 'array']; }

    public static function read(string $key, array $default = []): array { return (static::find($key)?->value ?? []) + $default; }
}
