<?php

namespace App\Models;

use App\Services\FileStorage;
use Illuminate\Database\Eloquent\Model;

class AlbumPhoto extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['width' => 'integer', 'height' => 'integer']; }

    public function album() { return $this->belongsTo(Album::class); }

    public static function small(string $key): string { return substr($key, 0, -4).'-s.jpg'; }

    /** The storage gives the pictures itself. The address stays the same for half a day, so that a phone does not load the same picture twice. */
    public function address(bool $small = false): string
    {
        $time = gmdate('Ymd\THis\Z', intdiv(now()->timestamp, 43200) * 43200);

        return app(FileStorage::class)->sign('GET', $small ? self::small($this->file_key) : $this->file_key, 86400, ['response-content-type' => 'image/jpeg'], [], $time);
    }

    public function present(): array
    {
        return $this->only(['id', 'width', 'height', 'caption_sw', 'caption_en']) + ['small' => $this->address(true), 'large' => $this->address()];
    }
}
