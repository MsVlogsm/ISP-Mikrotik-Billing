<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_app_devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('installation_id')->unique();
            $table->string('device_name', 120);
            $table->string('manufacturer', 120)->nullable();
            $table->string('model', 160)->nullable();
            $table->string('platform', 20)->default('android');
            $table->string('os_version', 80)->nullable();
            $table->string('app_version', 80)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('activated_at');
            $table->timestamps();
            $table->index('activated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_app_devices');
    }
};

[executed on device: aix.xlinkbd.net (a87a5a4d-4660-4979-a6af-48f7cb1908ba)]