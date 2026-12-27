<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaderships', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->nullable()->unique();   // admin, treasurer, leader: cannot be deleted; others are KDTC's own
            $table->string('name_sw', 80);
            $table->string('name_en', 80);
            $table->json('permissions');                       // keys of config/permissions.php
            $table->timestamps();
        });
        // The same powers these three had before.
        foreach ([['admin', 'Msimamizi mkuu', 'Administrator', []], ['treasurer', 'Mhazini', 'Treasurer', ['department', 'finance_see', 'finance_handle']],
            ['leader', 'Kiongozi wa idara', 'Department leader', ['department', 'activities', 'library', 'giftings']]] as [$key, $sw, $en, $may]) {
            DB::table('leaderships')->insert(['key' => $key, 'name_sw' => $sw, 'name_en' => $en, 'permissions' => json_encode($may), 'created_at' => now(), 'updated_at' => now()]);
        }
        // Empty for members, and for the three built-in categories, which follow users.role.
        Schema::table('users', fn (Blueprint $table) => $table->foreignId('leadership_id')->nullable()->constrained('leaderships')->restrictOnDelete());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('leadership_id'));
        Schema::dropIfExists('leaderships');
    }
};
