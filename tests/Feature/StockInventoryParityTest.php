<?php

namespace Tests\Feature;

use App\Models\StockInventoryCategory;
use App\Models\StockInventoryClient;
use App\Models\StockInventoryProduct;
use App\Models\StockInventoryPurchase;
use App\Models\StockInventorySaleInvoice;
use App\Models\StockInventorySupplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StockInventoryParityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($user);
    }

    public function test_item_categories_can_be_managed_and_keep_existing_products_linked_by_name(): void
    {
        $category = StockInventoryCategory::create(['name' => 'Networking']);

        $product = StockInventoryProduct::create([
            'sku' => 'CAT-001',
            'name' => 'Reference Router',
            'category' => 'Networking',
            'unit' => 'pcs',
            'quantity' => 1,
            'reorder_level' => 0,
            'unit_cost' => 100,
            'selling_price' => 150,
        ]);

        $category = StockInventoryCategory::where('name', 'Networking')->firstOrFail();

        $this->put(route('stock-inventory.categories.update', $category), [
            'name' => 'Network Hardware',
            'parent_category_id' => '',
            'status' => 'active',
            'notes' => 'Updated category label',
        ])->assertRedirect();

        $this->assertDatabaseHas('stock_inventory_products', [
            'id' => $product->id,
            'category' => 'Network Hardware',
        ]);
        $this->assertDatabaseHas('stock_inventory_categories', [
            'id' => $category->id,
            'name' => 'Network Hardware',
        ]);
    }

    public function test_stock_inventory_parity_migration_recovers_from_a_partial_schema_application(): void
    {
        $category = StockInventoryCategory::create(['name' => 'Existing Category']);
        $migration = '2026_12_15_000001_expand_stock_inventory_reference_parity';
        $compositeIndex = collect(Schema::getIndexes('stock_inventory_sale_invoice_items'))
            ->first(fn (array $index) => $index['columns'] === ['sale_invoice_id', 'product_id']);

        $this->assertNotNull($compositeIndex);

        Schema::table('stock_inventory_sale_invoice_items', function (Blueprint $table) use ($compositeIndex) {
            $table->dropIndex($compositeIndex['name']);
        });

        DB::table('migrations')->where('migration', $migration)->delete();

        $exitCode = Artisan::call('migrate', [
            '--path' => "database/migrations/{$migration}.php",
            '--force' => true,
            '--no-interaction' => true,
        ]);

        $this->assertSame(0, $exitCode, Artisan::output());
        $this->assertTrue(Schema::hasIndex(
            'stock_inventory_sale_invoice_items',
            'stock_inv_sale_items_invoice_product_idx'
        ));
        $this->assertDatabaseHas('stock_inventory_categories', [
            'id' => $category->id,
            'name' => 'Existing Category',
        ]);
        $this->assertSame(1, StockInventoryCategory::where('name', 'Existing Category')->count());
        $this->assertDatabaseHas('migrations', ['migration' => $migration]);
    }

    public function test_provider_supports_reference_fields_and_public_logo_upload(): void
    {
        Storage::fake('public');

        $this->post(route('stock-inventory.suppliers.store'), [
            'name' => 'Fiber Supply Ltd',
            'contact_person' => 'Operations Contact',
            'phone' => '01700000000',
            'email' => 'sales@example.test',
            'website' => 'https://example.test',
            'address' => 'Dhaka',
            'status' => 'active',
            'logo' => UploadedFile::fake()->createWithContent('provider.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/n2sAAAAASUVORK5CYII=')),
        ])->assertRedirect();

        $provider = StockInventorySupplier::where('name', 'Fiber Supply Ltd')->firstOrFail();

        $this->assertSame('Operations Contact', $provider->contact_person);
        $this->assertSame('https://example.test', $provider->website);
        $this->assertNotEmpty($provider->logo_path);
        Storage::disk('public')->assertExists($provider->logo_path);
    }

    public function test_purchase_bill_receives_multiple_items_and_updates_stock_ledger(): void
    {
        $firstProduct = StockInventoryProduct::create([
            'sku' => 'PUR-001',
            'name' => 'ONU',
            'category' => 'Network Hardware',
            'unit' => 'pcs',
            'quantity' => 0,
            'reorder_level' => 1,
            'unit_cost' => 0,
            'selling_price' => 900,
        ]);
        $secondProduct = StockInventoryProduct::create([
            'sku' => 'PUR-002',
            'name' => 'Router',
            'category' => 'Network Hardware',
            'unit' => 'pcs',
            'quantity' => 1,
            'reorder_level' => 1,
            'unit_cost' => 40,
            'selling_price' => 100,
        ]);

        $this->from(route('stock-inventory.purchases'))->post(route('stock-inventory.purchases.store'), [
            'invoice_no' => 'PB-2026-001',
            'purchase_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $firstProduct->id, 'quantity' => 2, 'unit_cost' => 100],
                ['product_id' => $secondProduct->id, 'quantity' => 3, 'unit_cost' => 50],
            ],
            'notes' => 'Multiple item purchase bill',
        ])->assertRedirect()->assertSessionHas('inventory_message', 'Purchase bill received, stock updated, and movement ledger recorded.');

        $purchase = StockInventoryPurchase::with('items')->where('invoice_no', 'PB-2026-001')->firstOrFail();

        $this->assertSame('350.00', $purchase->total_amount);
        $this->assertCount(2, $purchase->items);
        $this->assertDatabaseHas('stock_inventory_products', ['id' => $firstProduct->id, 'quantity' => 2, 'unit_cost' => '100.00']);
        $this->assertDatabaseHas('stock_inventory_products', ['id' => $secondProduct->id, 'quantity' => 4, 'unit_cost' => '47.50']);
        $this->assertDatabaseHas('stock_inventory_movements', [
            'product_id' => $firstProduct->id,
            'movement_type' => 'stock-in',
            'quantity' => 2,
            'reference' => 'PB-2026-001',
        ]);
        $this->assertDatabaseHas('stock_inventory_movements', [
            'product_id' => $secondProduct->id,
            'movement_type' => 'stock-in',
            'quantity' => 3,
            'reference' => 'PB-2026-001',
        ]);
    }

    public function test_client_and_sale_invoice_registers_render(): void
    {
        StockInventoryClient::create([
            'name' => 'Inventory Client',
            'contact_person' => 'Accounts Contact',
            'phone' => '01900000000',
            'status' => 'active',
        ]);

        $this->get(route('stock-inventory.clients'))
            ->assertOk()
            ->assertSee('Client Register')
            ->assertSee('Inventory Client');

        $this->get(route('stock-inventory.sale-invoices'))
            ->assertOk()
            ->assertSee('Create Sale Invoice')
            ->assertSee('Sale Invoice Register');
    }

    public function test_sale_invoice_deducts_stock_and_records_a_sale_movement(): void
    {
        $client = StockInventoryClient::create([
            'name' => 'Network Client',
            'phone' => '01800000000',
            'status' => 'active',
        ]);

        $product = StockInventoryProduct::create([
            'sku' => 'SALE-001',
            'name' => 'ONU',
            'category' => 'Network Hardware',
            'unit' => 'pcs',
            'quantity' => 5,
            'reorder_level' => 1,
            'unit_cost' => 500,
            'selling_price' => 800,
        ]);

        $this->post(route('stock-inventory.sale-invoices.store'), [
            'client_id' => $client->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'discount_amount' => 100,
            'tax_amount' => 0,
            'paid_amount' => 500,
            'notes' => 'Counter sale',
        ])->assertRedirect();

        $invoice = StockInventorySaleInvoice::with('items')->firstOrFail();

        $this->assertDatabaseHas('stock_inventory_products', [
            'id' => $product->id,
            'quantity' => 3,
        ]);
        $this->assertSame('partial', $invoice->status);
        $this->assertSame('1500.00', $invoice->total_amount);
        $this->assertDatabaseHas('stock_inventory_movements', [
            'product_id' => $product->id,
            'movement_type' => 'sale',
            'quantity' => 2,
            'reference' => $invoice->invoice_no,
        ]);
    }

    public function test_sale_invoice_rejects_sales_exceeding_available_stock(): void
    {
        $client = StockInventoryClient::create(['name' => 'Stock Limit Client']);
        $product = StockInventoryProduct::create([
            'sku' => 'SALE-002',
            'name' => 'Router',
            'category' => 'Network Hardware',
            'unit' => 'pcs',
            'quantity' => 1,
            'reorder_level' => 0,
            'unit_cost' => 1000,
            'selling_price' => 1500,
        ]);

        $this->from(route('stock-inventory.sale-invoices'))->post(route('stock-inventory.sale-invoices.store'), [
            'client_id' => $client->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'discount_amount' => 0,
            'tax_amount' => 0,
            'paid_amount' => 0,
        ])->assertSessionHasErrors('items.0.quantity');

        $this->assertDatabaseHas('stock_inventory_products', [
            'id' => $product->id,
            'quantity' => 1,
        ]);
    }
}
