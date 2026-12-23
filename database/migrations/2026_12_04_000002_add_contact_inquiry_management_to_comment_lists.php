<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comment_lists', function (Blueprint $table) {
            $table->string('status')->default('new')->index();
            $table->text('admin_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('comment_lists', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'admin_notes']);
        });
    }
};
