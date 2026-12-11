<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('banned_at')->nullable()->after('platform_permissions');
            $table->string('ban_reason', 300)->nullable()->after('banned_at');
        });

        Schema::create('user_login_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('channel', 10)->default('web');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('ip_locations', function (Blueprint $table): void {
            $table->string('ip', 45)->primary();
            $table->string('country_code', 2)->nullable();
            $table->string('country', 80)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('isp', 160)->nullable();
            $table->timestamp('looked_up_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_locations');
        Schema::dropIfExists('user_login_events');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['banned_at', 'ban_reason']);
        });
    }
};
