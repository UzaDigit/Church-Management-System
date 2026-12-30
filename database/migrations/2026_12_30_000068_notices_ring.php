<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What kind of notice it is (config/notices.php). The locked phone shows only this, never the words of the notice. */
return new class extends Migration
{
    public function up(): void { Schema::table('notices', fn (Blueprint $table) => $table->string('event', 40)->nullable()); }

    public function down(): void { Schema::table('notices', fn (Blueprint $table) => $table->dropColumn('event')); }
};
