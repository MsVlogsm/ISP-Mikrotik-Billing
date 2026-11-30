<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The active ledger is created by the collision-free follow-up migration.
    }

    public function down(): void
    {
        // Preserve any pre-existing customer_advance_transactions table and its history.
    }
};
