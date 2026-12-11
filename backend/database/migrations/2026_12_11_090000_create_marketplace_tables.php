<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_tools', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('name_en', 120);
            $table->string('name_ar', 120)->nullable();
            $table->string('description_en', 255)->nullable();
            $table->string('description_ar', 255)->nullable();
            $table->json('systems');
            $table->json('permissions');
            $table->string('icon', 24)->default('layers');
            $table->unsignedSmallInteger('hue')->default(215);
            $table->string('license_scope', 12)->default('workspace');
            $table->string('currency', 3)->default('USD');
            $table->string('visibility', 10)->default('private');
            $table->unsignedBigInteger('live_release_id')->nullable();
            $table->timestamps();
        });

        Schema::create('marketplace_features', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_tool_id')->constrained('marketplace_tools')->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('name_en', 120);
            $table->string('name_ar', 120)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['marketplace_tool_id', 'key']);
        });

        Schema::create('marketplace_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_tool_id')->constrained('marketplace_tools')->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('name_en', 80);
            $table->string('name_ar', 80)->nullable();
            $table->string('billing_type', 12);
            $table->unsignedBigInteger('monthly_minor')->default(0);
            $table->unsignedBigInteger('yearly_minor')->default(0);
            $table->unsignedBigInteger('once_minor')->default(0);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->json('feature_keys');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['marketplace_tool_id', 'key']);
        });

        Schema::create('marketplace_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketplace_tool_id')->constrained('marketplace_tools')->cascadeOnDelete();
            $table->string('version', 20);
            $table->string('status', 16)->default('draft');
            $table->string('package_path');
            $table->string('package_name');
            $table->unsignedBigInteger('package_size');
            $table->string('package_sha256', 64);
            $table->json('manifest');
            $table->json('checks')->nullable();
            $table->timestamp('permissions_approved_at')->nullable();
            $table->foreignId('permissions_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('functional_approved_at')->nullable();
            $table->foreignId('functional_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['marketplace_tool_id', 'version']);
        });

        Schema::create('marketplace_installations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_tool_id')->constrained('marketplace_tools')->cascadeOnDelete();
            $table->string('plan_key', 40)->nullable();
            $table->string('billing_cycle', 10)->nullable();
            $table->string('status', 16)->default('active');
            $table->string('requested_plan_key', 40)->nullable();
            $table->string('requested_cycle', 10)->nullable();
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->string('currency', 3)->nullable();
            $table->boolean('enabled')->default(true);
            $table->boolean('auto_renew')->default(true);
            $table->string('version', 20);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('renews_at')->nullable();
            $table->foreignId('installed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'marketplace_tool_id'], 'marketplace_one_install_per_workspace');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_installations');
        Schema::dropIfExists('marketplace_releases');
        Schema::dropIfExists('marketplace_plans');
        Schema::dropIfExists('marketplace_features');
        Schema::dropIfExists('marketplace_tools');
    }
};
