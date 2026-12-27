<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Apart from users, because it is read only on the member's own profile and by those who manage members. The list is config/about.php.
        Schema::create('member_details', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            foreach (['gender', 'age_group', 'marital', 'education', 'work', 'saved', 'baptised', 'heard'] as $column) {
                $table->string($column, 20)->nullable();
            }
            $table->string('profession', 160)->nullable();
            $table->unsignedTinyInteger('children')->nullable();
            $table->string('district', 160)->nullable();
            $table->string('church_role', 120)->nullable();
            $table->json('needs')->nullable();
            $table->json('free')->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_details');
    }
};
