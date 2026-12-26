<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Receipts
{
    /** Next receipt number without gaps. Call inside a database transaction. */
    public function next(): string
    {
        DB::table('counters')->insertOrIgnore(['name' => 'receipt', 'value' => 0]);
        $value = DB::table('counters')->where('name', 'receipt')->lockForUpdate()->value('value') + 1;
        DB::table('counters')->where('name', 'receipt')->update(['value' => $value]);

        return 'KDTC-'.str_pad((string) $value, 5, '0', STR_PAD_LEFT);
    }
}
