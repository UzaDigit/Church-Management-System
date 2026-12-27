<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Gives each graduate one certificate, numbered by year. Called by User::setWeeks, so nobody has to remember it. */
class Certificates
{
    public function sync(User $user): void
    {
        $certificate = Certificate::where('user_id', $user->id)->first();
        if (! $user->completed_on) {
            $certificate?->update(['revoked_at' => $certificate->revoked_at ?? now()]);

            return;
        }
        if ($certificate) {
            $certificate->revoked_at && $certificate->update(['revoked_at' => null]);

            return;
        }
        DB::transaction(fn () => Certificate::create(['user_id' => $user->id, 'number' => $this->next((int) substr((string) $user->completed_on, 0, 4)), 'name' => $user->name, 'awarded_on' => $user->completed_on, 'token' => Str::random(40)]));
    }

    /** The last number used in a year. */
    public function last(int $year): int { return (int) DB::table('counters')->where('name', "certificate-$year")->value('value'); }

    /** For certificates given on paper before: the system goes on from here. */
    public function startAfter(int $year, int $last): void { DB::table('counters')->updateOrInsert(['name' => "certificate-$year"], ['value' => $last]); }

    private function next(int $year): string
    {
        DB::table('counters')->insertOrIgnore(['name' => "certificate-$year", 'value' => 0]);
        $value = DB::table('counters')->where('name', "certificate-$year")->lockForUpdate()->value('value') + 1;
        DB::table('counters')->where('name', "certificate-$year")->update(['value' => $value]);

        return self::number($year, $value);
    }

    public static function number(int $year, int|string $value): string { return "KDTC/$year/PDJ/".str_pad((string) $value, 3, '0', STR_PAD_LEFT); }
}
