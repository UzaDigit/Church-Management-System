<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every expense is posted to a project: running costs (operations), a building, an event and so on.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name_sw', 120);
            $table->string('name_en', 120);
            $table->string('nature', 20);                             // operations, building, event, training, outreach, welfare, other
            $table->foreignId('fund_id')->constrained()->restrictOnDelete(); // the money it normally uses
            $table->unsignedBigInteger('budget')->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_open')->default(true);
            $table->timestamps();
        });

        Schema::table('expenses', fn (Blueprint $table) => $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete());

        // Systems already in use: open the first projects and post the existing expenses to them.
        if (DB::table('funds')->exists()) {
            \Database\Seeders\CoreSeeder::projects();
            $operations = DB::table('projects')->where('nature', 'operations')->value('id');
            foreach (DB::table('expenses')->whereNull('project_id')->get(['id', 'fund_id']) as $expense) {
                $project = DB::table('projects')->where('fund_id', $expense->fund_id)->value('id') ?? $operations;
                DB::table('expenses')->where('id', $expense->id)->update(['project_id' => $project]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('expenses', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_id'));
        Schema::dropIfExists('projects');
    }
};
