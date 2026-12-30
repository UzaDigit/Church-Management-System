<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** The title at KDTC is chosen from a list the administrator keeps (config/choices.php offices), so renaming it there changes everyone who holds it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('office_key', 40)->nullable()->index());
        $list = collect(config('choices.offices.items'))->map(fn ($w, $k) => ['key' => $k, 'sw' => $w[0], 'en' => $w[1], 'off' => false])->values()->all();
        $came = count($list);
        foreach (DB::table('users')->where(fn ($q) => $q->whereNotNull('office_sw')->orWhereNotNull('office_en'))->get(['id', 'office_sw', 'office_en']) as $u) {
            [$sw, $en] = [mb_substr($u->office_sw ?? $u->office_en, 0, 90), mb_substr($u->office_en ?? $u->office_sw, 0, 90)];
            $row = collect($list)->first(fn ($r) => mb_strtolower($r['sw']) === mb_strtolower($sw) || mb_strtolower($r['en']) === mb_strtolower($en));
            if (! $row) {
                $list[] = $row = ['key' => 'x'.Str::lower(Str::random(8)), 'sw' => $sw, 'en' => $en, 'off' => false];
            }
            DB::table('users')->where('id', $u->id)->update(['office_key' => $row['key']]);
        }
        if (count($list) > $came) {
            Setting::updateOrCreate(['key' => 'choices'], ['value' => ['offices' => $list] + Setting::read('choices')]);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['office_sw', 'office_en']));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('office_sw', 120)->nullable();
            $table->string('office_en', 120)->nullable();
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['office_key']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('office_key'));
    }
};
