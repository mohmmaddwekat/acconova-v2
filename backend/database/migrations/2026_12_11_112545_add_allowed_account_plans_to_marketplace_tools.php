<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_tools', function (Blueprint $table): void {
            $table->json('allowed_account_plans')->nullable()->after('enabled_placements');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_tools', function (Blueprint $table): void {
            $table->dropColumn('allowed_account_plans');
        });
    }
};
