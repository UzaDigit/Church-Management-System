<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_weeks', fn (Blueprint $table) => $table->timestamp('ended_at')->nullable());
        // Weeks that were opened and closed before this column was there: the log tells which.
        foreach (DB::table('class_weeks')->join('study_classes', 'study_classes.id', '=', 'class_weeks.study_class_id')->whereNull('activated_at')->where('held_on', '<=', now()->toDateString())->get(['class_weeks.id', 'week', 'name']) as $w) {
            $closed = DB::table('audit_entries')->where('action', 'Closed class week')->where('subject', $w->name.', '.$w->week)->max('created_at');
            $closed && DB::table('class_weeks')->where('id', $w->id)->update(['ended_at' => $closed]);
        }
    }

    public function down(): void
    {
        Schema::table('class_weeks', fn (Blueprint $table) => $table->dropColumn('ended_at'));
    }
};
