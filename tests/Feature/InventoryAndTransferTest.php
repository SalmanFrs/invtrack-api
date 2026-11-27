<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventoryAndTransferTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Warehouse $whJkt;
    protected Warehouse $whBdg;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $adminRole = Role::create(['name' => 'super_admin']);

        $this->whJkt = Warehouse::create(['code' => 'WH-JKT-01', 'name' => 'Gudang Jakarta']);
        $this->whBdg = Warehouse::create(['code' => 'WH-BDG-01', 'name' => 'Gudang Bandung']);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@invtrack.test',
            'password' => Hash::make('password123'),
        ]);
        $this->admin->assignRole($adminRole);

        $category = Category::create(['name' => 'Elektronik', 'slug' => 'elektronik']);

        $this->product = Product::create([
            'category_id' => $category->id,
            'sku' => 'LAP-001',
            'name' => 'Laptop Pro',
            'unit' => 'unit',
        ]);

        Inventory::create([
            'warehouse_id' => $this->whJkt->id,
            'product_id' => $this->product->id,
            'quantity' => 50,
            'min_stock' => 10,
        ]);

        Inventory::create([
            'warehouse_id' => $this->whBdg->id,
            'product_id' => $this->product->id,
            'quantity' => 5,
            'min_stock' => 10,
        ]);
    }

    public function test_inbound_mutation_increases_stock_and_logs_audit(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/inventories/mutate', [
                'warehouse_id' => $this->whBdg->id,
                'product_id' => $this->product->id,
                'type' => 'inbound',
                'quantity' => 15,
                'reference_no' => 'PO-TEST-01',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.mutation.stock_before', 5)
            ->assertJsonPath('data.mutation.stock_after', 20);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $this->whBdg->id,
            'product_id' => $this->product->id,
            'quantity' => 20,
        ]);

        $this->assertDatabaseHas('stock_mutations', [
            'reference_no' => 'PO-TEST-01',
            'type' => 'inbound',
            'qty_change' => 15,
        ]);
    }

    public function test_outbound_mutation_fails_when_stock_is_insufficient(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/inventories/mutate', [
                'warehouse_id' => $this->whBdg->id,
                'product_id' => $this->product->id,
                'type' => 'outbound',
                'quantity' => 100, // Stok hanya 5
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);
    }

    public function test_full_stock_transfer_lifecycle_updates_both_warehouses(): void
    {
        // 1. Request transfer 10 unit dari Jakarta ke Bandung
        $createRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/stock-transfers', [
                'from_warehouse_id' => $this->whJkt->id,
                'to_warehouse_id' => $this->whBdg->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 10],
                ],
            ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.status', 'requested');

        $transferId = $createRes->json('data.id');

        // 2. Approve (Jakarta: 50 -> 40, status: in_transit)
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/stock-transfers/{$transferId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_transit');

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $this->whJkt->id,
            'quantity' => 40,
        ]);

        // 3. Receive (Bandung: 5 -> 15, status: received)
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/stock-transfers/{$transferId}/receive")
            ->assertOk()
            ->assertJsonPath('data.status', 'received');

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $this->whBdg->id,
            'quantity' => 15,
        ]);

        // 4. Pastikan kedua mutasi (transfer_out & transfer_in) tercatat
        $this->assertDatabaseHas('stock_mutations', ['type' => 'transfer_out', 'qty_change' => -10]);
        $this->assertDatabaseHas('stock_mutations', ['type' => 'transfer_in', 'qty_change' => 10]);
    }
}