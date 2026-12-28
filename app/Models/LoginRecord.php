<?php

namespace App\Models;

use App\Support\NearestTown;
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

    /** The place the phone itself gave, after its owner agreed. About one kilometre is kept, not the exact point. */
    public static function phone(Request $request, User $user, float $lat, float $lng): void
    {
        [$lat, $lng] = [round($lat, 2), round($lng, 2)];
        $near = NearestTown::to($lat, $lng);
        $row = ['gps_lat' => $lat, 'gps_lng' => $lng, 'gps_town' => $near['town'] ?? null, 'gps_region' => $near['region'] ?? null, 'gps_country' => $near['country'] ?? null, 'gps_km' => $near['km'] ?? null];
        $last = static::where('user_id', $user->id)->latest('id')->first();
        if ($last?->created_at->isToday() && ($last->gps_lat === null || ((float) $last->gps_lat === $lat && (float) $last->gps_lng === $lng))) {
            $last->update($row);
        } else {
            static::keep('visit', $request, $user);
            static::where('user_id', $user->id)->latest('id')->first()->update($row);
        }
    }

    public static function device(string $agent): ?string
    {
        $on = collect(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Mac' => 'Macintosh', 'Linux' => 'Linux'])->search(fn ($w) => str_contains($agent, $w));
        $with = collect(['Edge' => 'Edg', 'Opera' => 'OPR/', 'Samsung Internet' => 'SamsungBrowser', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Chrome ' => 'CriOS', 'Safari' => 'Safari'])->search(fn ($w) => str_contains($agent, $w));

        return trim(implode(', ', array_filter([$on ?: null, trim((string) $with) ?: null]))) ?: null;
    }

    public function present(): array { return $this->only(['kind', 'city', 'region', 'country', 'device']) + ($this->gps_lat === null ? [] : ['gps' => ['town' => $this->gps_town, 'region' => $this->gps_region, 'country' => $this->gps_country, 'km' => $this->gps_km, 'lat' => (float) $this->gps_lat, 'lng' => (float) $this->gps_lng]]) + ['at' => $this->created_at->format('Y-m-d H:i')]; }
}
