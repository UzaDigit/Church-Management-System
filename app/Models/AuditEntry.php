<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEntry extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    public function user() { return $this->belongsTo(User::class); }

    protected function casts(): array { return ['details' => 'array']; }

    /** What an action is about, from its words; the first that fits. */
    private const KINDS = [
        'money' => '/contribution|expense|budget|fund\b|funds|financial|calling gift|pledge|project|account\b|transfer|money|property|debt|accounting/i', 'reports' => '/report|downloaded/i',
        'teaching' => '/class|librar|series|programme|weekly session|certificate|calling result/i', 'site' => '/public|about kdtc|testimon|terms|privacy|announcement/i',
        'people' => '/member|leadership|appointed|permissions|password|partner|training|leader|user|department|centre/i',
    ];

    public static function kind(string $action): string
    {
        foreach (self::KINDS as $kind => $words) {
            if (preg_match($words, $action)) {
                return $kind;
            }
        }

        return 'settings';
    }

    /** @param array|null $details [field => [before, after]], and 'reason' */
    public static function record(string $action, ?string $subject = null, ?array $details = null): void
    {
        static::create(['user_id' => auth()->id(), 'action' => $action, 'subject' => $subject === null ? null : mb_strimwidth($subject, 0, 250, '…'), 'details' => $details ?: null]);
    }
}
