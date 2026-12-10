<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_staff', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->string('department', 30)->default('marketing');
            $table->string('job_title', 120)->nullable();
            $table->unsignedBigInteger('base_salary_minor')->default(0);
            $table->string('currency', 3)->default('USD');
            $table->date('starts_on')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->string('referral_code', 24)->unique();
            $table->string('commission_type', 20)->default('percent');
            $table->unsignedInteger('commission_rate_bp')->default(0);
            $table->unsignedBigInteger('commission_fixed_minor')->default(0);
            $table->unsignedSmallInteger('commission_months')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_staff_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('platform_staff_id')->constrained('platform_staff')->cascadeOnDelete();
            $table->string('source', 20)->default('manual');
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamps();
        });

        Schema::create('platform_staff_commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_staff_id')->constrained('platform_staff')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('source_key', 80)->unique();
            $table->unsignedBigInteger('base_amount_minor');
            $table->unsignedBigInteger('commission_minor');
            $table->string('currency', 3)->default('USD');
            $table->string('status', 20)->default('approved');
            $table->timestamp('earned_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['platform_staff_id', 'status', 'earned_at'], 'staff_commissions_lookup_index');
        });

        Schema::create('platform_staff_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_staff_id')->constrained('platform_staff')->cascadeOnDelete();
            $table->string('month', 7);
            $table->string('label', 160);
            $table->bigInteger('amount_minor');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['platform_staff_id', 'month'], 'staff_adjustments_month_index');
        });

        Schema::create('platform_staff_payrolls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_staff_id')->constrained('platform_staff')->cascadeOnDelete();
            $table->string('month', 7);
            $table->bigInteger('base_minor');
            $table->bigInteger('commissions_minor');
            $table->bigInteger('adjustments_minor');
            $table->bigInteger('total_minor');
            $table->string('currency', 3);
            $table->timestamp('paid_at');
            $table->foreignId('paid_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['platform_staff_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_staff_payrolls');
        Schema::dropIfExists('platform_staff_adjustments');
        Schema::dropIfExists('platform_staff_commissions');
        Schema::dropIfExists('platform_staff_assignments');
        Schema::dropIfExists('platform_staff');
    }
};
