<?php

namespace App\Models;

use App\Services\Emails;
use App\Services\SmsNotices;
use App\Services\WebPush;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Notice extends Model
{
    /** The chat has already woken the phone for these. */
    private const QUIET = ['chat_missed', 'chat_announce', 'chat_mention'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /**
     * A short message inside the app, for one person or many. $page is the name of the screen it opens; $event is a key of config/notices.php,
     * which decides who also gets it by email. Phones that allow it ring. Nobody is told about what they did themselves, unless $self.
     */
    public static function send(int|iterable|null $to, string $en, string $sw, string $page, string $event, bool $self = false): void
    {
        $ids = collect(is_int($to) ? [$to] : $to)->filter()->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => ! $self && $id === auth()->id())->values();
        if ($ids->isEmpty()) {
            return;
        }
        [$en, $sw] = [mb_strimwidth($en, 0, 300, '…'), mb_strimwidth($sw, 0, 300, '…')];
        foreach ($ids->chunk(500) as $some) {
            static::insert($some->map(fn ($id) => ['user_id' => $id, 'text_en' => $en, 'text_sw' => $sw, 'page' => $page, 'event' => $event, 'created_at' => now(), 'updated_at' => now()])->all());
        }
        // Not before the change itself is safe in the database.
        DB::afterCommit(function () use ($ids, $event, $sw, $en, $page) {
            app(Emails::class)->add($ids->all(), $event, ['sw' => $sw, 'en' => $en, 'page' => $page]);
            app(SmsNotices::class)->add($ids->all(), $event, ['sw' => $sw, 'en' => $en]);
            // The phones of those who allowed it ring, after the answer has gone out. The chat rings by itself.
            in_array($event, self::QUIET, true) || app()->terminating(fn () => rescue(fn () => app(WebPush::class)->wake($ids->all())));
        });
    }
}
