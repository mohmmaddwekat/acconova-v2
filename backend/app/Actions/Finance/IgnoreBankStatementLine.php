<?php

namespace App\Actions\Finance;

use Illuminate\Support\Facades\DB;

class IgnoreBankStatementLine
{
    public function execute(object $line): void
    {
        DB::table('bank_statement_lines')->where('id', $line->id)->update([
            'status' => 'ignored',
            'matched_cash_movement_id' => null,
            'updated_at' => now(),
        ]);
    }
}
