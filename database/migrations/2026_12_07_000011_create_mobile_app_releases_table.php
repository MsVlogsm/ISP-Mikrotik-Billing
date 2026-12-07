<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mobile_app_releases')) {
            return;
        }

        Schema::create('mobile_app_releases', function (Blueprint $table) {
            $table->id();
            $table->string('track', 20);
            $table->string('package_name', 160);
            $table->unsignedBigInteger('version_code');
            $table->string('version_name', 80);
            $table->unsignedBigInteger('minimum_supported_version_code')->default(1);
            $table->text('release_notes')->nullable();
            $table->boolean('mandatory')->default(false);
            $table->string('file_path', 500);
            $table->char('file_sha256', 64);
            $table->unsignedBigInteger('file_size');
            $table->boolean('published')->default(true);
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['track', 'package_name', 'version_code'], 'mobile_app_releases_track_package_version_unique');
            $table->index(['track', 'package_name', 'published', 'version_code'], 'mobile_app_releases_latest_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('mobile_app_releases')
            && DB::table('mobile_app_releases')->exists()) {
            return;
        }

        Schema::dropIfExists('mobile_app_releases');
    }
};