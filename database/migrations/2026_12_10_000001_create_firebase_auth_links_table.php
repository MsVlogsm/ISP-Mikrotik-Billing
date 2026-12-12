<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firebase_auth_links', function (Blueprint $table): void {
            $table->id();
            $table->string('firebase_uid', 128)->unique();
            $table->string('authenticatable_type');
            $table->unsignedBigInteger('authenticatable_id');
            $table->string('provider', 32);
            $table->string('email')->nullable()->index();
            $table->string('phone_number', 32)->nullable()->index();
            $table->timestamps();

            $table->index(['authenticatable_type', 'authenticatable_id'], 'firebase_auth_links_account_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firebase_auth_links');
    }
};
