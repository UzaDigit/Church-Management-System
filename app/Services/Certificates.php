<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Gives each graduate one certificate for each class, numbered by class and year. Called by User::setWeeks and ClassProgress::settle, so nobody has to remember it. */
class Certificates
{
    public function sync(User $user): void
    {
        $certificate = Certificate::where('user_id', $user->id)->where('design', 'journey')->first();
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

    /** The certificate of a class that is not the journey: given, or taken back when the graduation was corrected. */
    public function award(User $user, StudyClass $class, ?string $day): void
    {
        $certificate = Certificate::where('user_id', $user->id)->where('study_class_id', $class->id)->first();
        if ($certificate || ! $day) {
            $certificate?->update(['revoked_at' => $day ? null : $certificate->revoked_at ?? now()]);

            return;
        }
        $design = $class->ready && config("certificates.{$class->ready}") ? $class->ready : 'other';
        DB::transaction(fn () => Certificate::create(['user_id' => $user->id, 'study_class_id' => $class->id, 'design' => $design, 'course' => $class->name, 'course_en' => $class->english(),
            'attended' => $class->lessons.($class->every === 7 ? ' week' : ' lesson').($class->lessons === 1 ? '' : 's'),
            'number' => $this->next((int) substr($day, 0, 4), config("certificates.$design.code")), 'name' => $user->name, 'awarded_on' => $day, 'token' => Str::random(40)]));
    }

    /** The last number of the journey used in a year. */
    public function last(int $year): int { return (int) DB::table('counters')->where('name', "certificate-$year")->value('value'); }

    /** For certificates given on paper before: the system goes on from here. */
    public function startAfter(int $year, int $last): void { DB::table('counters')->updateOrInsert(['name' => "certificate-$year"], ['value' => $last]); }

    /** Each class counts by itself. The journey goes on from the paper certificates of KDTC. */
    private function next(int $year, string $code = 'PDJ'): string
    {
        $counter = "certificate-$year".($code === 'PDJ' ? '' : "-$code");
        DB::table('counters')->insertOrIgnore(['name' => $counter, 'value' => 0]);
        $value = DB::table('counters')->where('name', $counter)->lockForUpdate()->value('value') + 1;
        DB::table('counters')->where('name', $counter)->update(['value' => $value]);

        return self::number($year, $value, $code);
    }

    public static function number(int $year, int|string $value, string $code = 'PDJ'): string { return "KDTC/$year/$code/".str_pad((string) $value, 3, '0', STR_PAD_LEFT); }
}
