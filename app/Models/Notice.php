<?php

namespace App\Models;

use App\Services\Emails;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Notice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /**
     * A short message inside the app, for one person or many. $page is the name of the screen it opens; $event is a key of config/notices.php,
     * which decides who also gets it by email. Nobody is told about what they did themselves, unless $self.
     */
    public static function send(int|iterable|null $to, string $en, string $sw, string $page, string $event, bool $self = false): void
    {
        $ids = collect(is_int($to) ? [$to] : $to)->filter()->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => ! $self && $id === auth()->id())->values();
        if ($ids->isEmpty()) {
            return;
        }
        [$en, $sw] = [mb_strimwidth($en, 0, 300, '…'), mb_strimwidth($sw, 0, 300, '…')];
        foreach ($ids->chunk(500) as $some) {
            static::insert($some->map(fn ($id) => ['user_id' => $id, 'text_en' => $en, 'text_sw' => $sw, 'page' => $page, 'created_at' => now(), 'updated_at' => now()])->all());
        }
        // Not before the change itself is safe in the database.
        DB::afterCommit(fn () => app(Emails::class)->add($ids->all(), $event, ['sw' => $sw, 'en' => $en, 'page' => $page]));
    }
}
