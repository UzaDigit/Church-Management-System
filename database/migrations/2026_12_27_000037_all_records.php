<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PAUSED = ['resources', 'media_series', 'announcements', 'testimonies', 'prayer_requests', 'tasks', 'assets'];

    public function up(): void
    {
        // Hidden everywhere by App\Models\Concerns\CanBeSuspended, without being deleted.
        foreach (self::PAUSED as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->timestamp('suspended_at')->nullable());
        }
        // What was deleted on the "All records" page, kept for thirty days so that a mistake can be undone.
        Schema::create('deleted_records', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('title');
            $table->longText('data');                 // encrypted: the row and everything that went with it
            $table->unsignedInteger('others')->default(0);
            $table->string('reason', 300)->nullable();
            $table->string('deleted_by')->nullable();
            $table->timestamps();
        });
        Schema::table('audit_entries', fn (Blueprint $t) => $t->text('details')->nullable());   // JSON: what it was, and what it became
    }

    public function down(): void
    {
        Schema::table('audit_entries', fn (Blueprint $t) => $t->dropColumn('details'));
        Schema::dropIfExists('deleted_records');
        foreach (self::PAUSED as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('suspended_at'));
        }
    }
};
