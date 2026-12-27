<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A teaching in several parts. One part may have a video, an audio and notes. */
class MediaSeries extends Model
{
    use Concerns\CanBeSuspended;

    protected $table = 'media_series';

    protected $guarded = ['id'];

    public function items() { return $this->hasMany(Resource::class, 'series_id')->orderBy('part')->orderBy('id'); }

    /** The address is open to everyone, for the public page. */
    public function picture(): ?string { return $this->thumb || $this->has_thumb ? "/picha/mfululizo/{$this->id}?v=".$this->updated_at->timestamp : null; }

    public function nextPart(): int { return (int) $this->items()->reorder()->max('part') + 1; }
}
