<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leaders', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->boolean('is_head')->default(false);  // "Our leader", one person; everyone else is "Our management"
            $table->boolean('agreed')->default(true);   // the leader's own yes; 'shown' is the administrator's
        });
        DB::table('leaders')->where('name', 'Eng. Kabenda Balete')->update(['is_head' => true]);
        // Leaders appointed before this: a row for each, not public until they agree. A row with the same name is joined to its account.
        $words = fn ($n) => collect(preg_split('/\s+/', mb_strtolower(preg_replace('/\b(Eng|Dr|Rev|Mr|Mrs|Ms|Pr|Mwl|Mch)\b\.?/i', '', $n)), -1, PREG_SPLIT_NO_EMPTY))->sort()->values()->all();
        $titles = DB::table('leaderships')->get();
        foreach (DB::table('users')->where('role', '!=', 'member')->where('status', '!=', 'pending')->orderBy('id')->get() as $u) {
            $same = DB::table('leaders')->whereNull('user_id')->get()->first(fn ($l) => $words($l->name) === $words($u->name));
            if ($same) {
                DB::table('leaders')->where('id', $same->id)->update(['user_id' => $u->id]);
            } elseif ($title = $titles->firstWhere('id', $u->leadership_id) ?? $titles->firstWhere('key', $u->role)) {
                DB::table('leaders')->insert(['user_id' => $u->id, 'name' => mb_substr($u->name, 0, 120), 'role_sw' => $title->name_sw, 'role_en' => $title->name_en, 'agreed' => false, 'shown' => true, 'place' => DB::table('leaders')->max('place') + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('leaders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['agreed', 'is_head']);
        });
    }
};
