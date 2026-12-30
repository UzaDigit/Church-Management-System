<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The signature a person keeps for the next report. Only they can see or use it; it is stored encrypted. Whoever has signed already starts with the last one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('own_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('image');
            $table->timestamps();
        });
        $last = [];
        foreach (['report_signatures', 'paper_signatures'] as $from) {
            foreach (DB::table($from)->whereNotNull('user_id')->whereNotNull('signed_at')->whereNotNull('image')->orderBy('signed_at')->get(['user_id', 'image', 'signed_at']) as $s) {
                if (($last[$s->user_id][1] ?? '') <= $s->signed_at) {
                    $last[$s->user_id] = [$s->image, $s->signed_at];
                }
            }
        }
        foreach ($last as $id => [$image, $at]) {
            DB::table('own_signatures')->insert(['user_id' => $id, 'image' => Crypt::encryptString($image), 'created_at' => $at, 'updated_at' => $at]);
        }
    }

    public function down(): void { Schema::dropIfExists('own_signatures'); }
};
