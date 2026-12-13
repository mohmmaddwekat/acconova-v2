<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_releases', function (Blueprint $table): void {
            $table->id();
            $table->string('title_ar', 140);
            $table->string('title_en', 140);
            $table->text('body_ar')->nullable();
            $table->text('body_en')->nullable();
            $table->string('link_url', 255)->nullable();
            $table->string('feature_path', 120)->nullable();
            $table->string('status', 12)->default('coming_soon');
            $table->string('delivery', 12)->default('notification');
            $table->string('audience_type', 8)->default('all');
            $table->json('plan_keys')->nullable();
            $table->timestamp('release_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->unsignedSmallInteger('new_days')->default(30);
            $table->unsignedSmallInteger('banner_days')->default(7);
            $table->timestamp('new_until')->nullable();
            $table->timestamp('banner_until')->nullable();
            $table->string('notified_stage', 12)->nullable();
            $table->unsignedInteger('notified_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_releases');
    }
};
