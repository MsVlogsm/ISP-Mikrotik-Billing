<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('stock_inventory_suppliers', 'contact_person')) {
            Schema::table('stock_inventory_suppliers', function (Blueprint $table) {
                $table->string('contact_person', 160)->nullable()->after('name');
            });
        }

        if (! Schema::hasColumn('stock_inventory_suppliers', 'website')) {
            Schema::table('stock_inventory_suppliers', function (Blueprint $table) {
                $table->string('website', 255)->nullable()->after('email');
            });
        }

        if (! Schema::hasColumn('stock_inventory_suppliers', 'logo_path')) {
            Schema::table('stock_inventory_suppliers', function (Blueprint $table) {
                $table->string('logo_path', 255)->nullable()->after('website');
            });
        }

        if (! Schema::hasColumn('stock_inventory_products', 'selling_price')) {
            Schema::table('stock_inventory_products', function (Blueprint $table) {
                $table->decimal('selling_price', 12, 2)->default(0)->after('unit_cost');
            });
        }

        if (! Schema::hasTable('stock_inventory_categories')) {
            Schema::create('stock_inventory_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->foreignId('parent_category_id')->nullable()->constrained('stock_inventory_categories')->nullOnDelete();
                $table->string('status', 20)->default('active');
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['parent_category_id', 'status']);
            });
        }

        if (! Schema::hasTable('stock_inventory_clients')) {
            Schema::create('stock_inventory_clients', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('contact_person', 160)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('email', 190)->nullable();
                $table->string('website', 255)->nullable();
                $table->text('address')->nullable();
                $table->string('status', 20)->default('active');
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['name', 'status']);
            });
        }

        if (! Schema::hasTable('stock_inventory_sale_invoices')) {
            Schema::create('stock_inventory_sale_invoices', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_no', 80)->unique();
                $table->foreignId('client_id')->constrained('stock_inventory_clients')->restrictOnDelete();
                $table->date('invoice_date');
                $table->decimal('subtotal_amount', 12, 2)->default(0);
                $table->decimal('discount_amount', 12, 2)->default(0);
                $table->decimal('tax_amount', 12, 2)->default(0);
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->decimal('paid_amount', 12, 2)->default(0);
                $table->string('status', 20)->default('unpaid');
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['client_id', 'invoice_date']);
                $table->index(['status', 'invoice_date']);
            });
        }

        if (! Schema::hasTable('stock_inventory_sale_invoice_items')) {
            Schema::create('stock_inventory_sale_invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sale_invoice_id')->constrained('stock_inventory_sale_invoices')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('stock_inventory_products')->restrictOnDelete();
                $table->unsignedInteger('quantity');
                $table->decimal('unit_price', 12, 2);
                $table->decimal('line_total', 12, 2);
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('stock_inventory_sale_invoice_items', ['sale_invoice_id', 'product_id'])) {
            Schema::table('stock_inventory_sale_invoice_items', function (Blueprint $table) {
                $table->index(['sale_invoice_id', 'product_id'], 'stock_inv_sale_items_invoice_product_idx');
            });
        }

        $existingCategories = DB::table('stock_inventory_products')
            ->select('category')
            ->whereNotNull('category')
            ->where('category', '<>', '')
            ->distinct()
            ->pluck('category');

        foreach ($existingCategories as $categoryName) {
            DB::table('stock_inventory_categories')->insertOrIgnore([
                'name' => $categoryName,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_inventory_sale_invoice_items');
        Schema::dropIfExists('stock_inventory_sale_invoices');
        Schema::dropIfExists('stock_inventory_clients');
        Schema::dropIfExists('stock_inventory_categories');

        Schema::table('stock_inventory_products', function (Blueprint $table) {
            $table->dropColumn('selling_price');
        });

        Schema::table('stock_inventory_suppliers', function (Blueprint $table) {
            $table->dropColumn(['contact_person', 'website', 'logo_path']);
        });
    }
};
