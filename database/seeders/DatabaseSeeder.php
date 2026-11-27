<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Create Roles (Spatie)
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin']);
        $leadRole       = Role::firstOrCreate(['name' => 'warehouse_lead']);
        $staffRole      = Role::firstOrCreate(['name' => 'staff']);

        // 2. Create Warehouse Branches
        $whJkt = Warehouse::create([
            'code' => 'WH-JKT-01',
            'name' => 'Jakarta Central Warehouse',
            'address' => '10 Industri Raya St., South Jakarta',
        ]);

        $whBdg = Warehouse::create([
            'code' => 'WH-BDG-01',
            'name' => 'Bandung Branch Warehouse',
            'address' => '45 Soekarno-Hatta St., Bandung',
        ]);

        // 3. Create Demo Accounts (Password for all accounts: password123)
        $admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@invtrack.test',
            'password' => Hash::make('password123'),
            'warehouse_id' => null, // Access to all warehouses
        ]);
        $admin->assignRole($superAdminRole);

        $lead = User::create([
            'name' => 'Jakarta Warehouse Lead',
            'email' => 'lead.jkt@invtrack.test',
            'password' => Hash::make('password123'),
            'warehouse_id' => $whJkt->id,
        ]);
        $lead->assignRole($leadRole);

        $staff = User::create([
            'name' => 'Bandung Warehouse Staff',
            'email' => 'staff.bdg@invtrack.test',
            'password' => Hash::make('password123'),
            'warehouse_id' => $whBdg->id,
        ]);
        $staff->assignRole($staffRole);

        // 4. Create Sample Categories & Products
        $catElec = Category::create(['name' => 'Electronics', 'slug' => 'electronics']);
        $catAcc  = Category::create(['name' => 'Accessories', 'slug' => 'accessories']);

        $prod1 = Product::create([
            'category_id' => $catElec->id,
            'sku' => 'LAP-PRO-001',
            'name' => 'Work Laptop Pro 14"',
            'unit' => 'unit',
        ]);

        $prod2 = Product::create([
            'category_id' => $catAcc->id,
            'sku' => 'MOU-WRL-002',
            'name' => 'Ergonomic Wireless Mouse',
            'unit' => 'pcs',
        ]);

        // 5. Seed Initial Stock in Each Warehouse
        Inventory::create(['warehouse_id' => $whJkt->id, 'product_id' => $prod1->id, 'quantity' => 50, 'min_stock' => 10]);
        Inventory::create(['warehouse_id' => $whJkt->id, 'product_id' => $prod2->id, 'quantity' => 120, 'min_stock' => 20]);
        Inventory::create(['warehouse_id' => $whBdg->id, 'product_id' => $prod1->id, 'quantity' => 8,  'min_stock' => 10]); // Low stock!
        Inventory::create(['warehouse_id' => $whBdg->id, 'product_id' => $prod2->id, 'quantity' => 45, 'min_stock' => 15]);
    }
}