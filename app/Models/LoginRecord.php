<?php

namespace App\Models;

use App\Support\PlaceOfAddress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Where, when and on what a member used their account. Seen by the member and by administrators. */
class LoginRecord extends Model
{
    public const DAYS = 90;

    protected $table = 'logins';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array { return ['created_at' => 'datetime']; }

    public function user() { return $this->belongsTo(User::class); }

    public static function login(Request $request, User $user): void { rescue(fn () => static::keep('login', $request, $user)); }

    /** Someone who stayed logged in: once a day, and when the place has changed. */
    public static function visit(Request $request, User $user): void
    {
        rescue(function () use ($request, $user) {
            $last = static::where('user_id', $user->id)->latest('id')->first();
            $place = PlaceOfAddress::of($request->ip());
            $moved = $place['country'] && $last && ($last->city !== $place['city'] || $last->country !== $place['country']);
            if (! $last || ! $last->created_at->isToday() || $moved) {
                static::keep('visit', $request, $user, $place);
            }
        });
    }

    private static function keep(string $kind, Request $request, User $user, ?array $place = null): void
    {
        static::create(['user_id' => $user->id, 'kind' => $kind, 'device' => self::device((string) $request->userAgent()), 'created_at' => now()] + ($place ?? PlaceOfAddress::of($request->ip())));
    }

    public static function device(string $agent): ?string
    {
        $on = collect(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac' => 'Macintosh', 'Linux' => 'Linux'])->search(fn ($w) => str_contains($agent, $w));
        $with = collect(['Edge' => 'Edg', 'Opera' => 'OPR/', 'Samsung Internet' => 'SamsungBrowser', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Chrome ' => 'CriOS', 'Safari' => 'Safari'])->search(fn ($w) => str_contains($agent, $w));

        return trim(implode(', ', array_filter([$on ?: null, trim((string) $with) ?: null]))) ?: null;
    }

    public function present(): array { return $this->only(['kind', 'city', 'region', 'country', 'device']) + ['at' => $this->created_at->format('Y-m-d H:i')]; }
}
