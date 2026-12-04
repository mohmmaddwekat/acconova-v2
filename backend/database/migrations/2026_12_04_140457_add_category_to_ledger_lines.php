<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_lines', function (Blueprint $table): void {
            $table->string('category', 40)->nullable()->after('party_id');
        });

        // Lines already posted for cash that was income or an expense keep the category of their payment.
        DB::statement("UPDATE ledger_lines SET category = (
            SELECT cm.category FROM ledger_entries e
            JOIN cash_movements cm ON cm.id = e.source_id
            WHERE e.id = ledger_lines.entry_id AND e.source_type = 'cash'
        ) WHERE account_code IN ('4100', '5100') AND category IS NULL");
    }

    public function down(): void
    {
        Schema::table('ledger_lines', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }
};
