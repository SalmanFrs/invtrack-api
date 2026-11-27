<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $adminRole = Role::create(['name' => 'super_admin']);
        $staffRole = Role::create(['name' => 'staff']);

        $warehouse = Warehouse::create([
            'code' => 'WH-JKT-01',
            'name' => 'Gudang Jakarta',
        ]);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@invtrack.test',
            'password' => Hash::make('password123'),
        ]);
        $this->admin->assignRole($adminRole);

        $this->staff = User::create([
            'name' => 'Staff Gudang',
            'email' => 'staff@invtrack.test',
            'password' => Hash::make('password123'),
            'warehouse_id' => $warehouse->id,
        ]);
        $this->staff->assignRole($staffRole);
    }

    public function test_user_can_login_and_get_bearer_token(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'admin@invtrack.test',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'token', 'user' => ['id', 'name', 'email', 'roles']]);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'admin@invtrack.test',
            'password' => 'salah123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_staff_cannot_create_warehouse(): void
    {
        $response = $this->actingAs($this->staff, 'sanctum')
            ->postJson('/api/warehouses', [
                'code' => 'WH-SBY-01',
                'name' => 'Gudang Surabaya',
            ]);

        $response->assertForbidden();
    }

    public function test_super_admin_can_create_warehouse(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/warehouses', [
                'code' => 'WH-SBY-01',
                'name' => 'Gudang Surabaya',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'WH-SBY-01');

        $this->assertDatabaseHas('warehouses', ['code' => 'WH-SBY-01']);
    }
}