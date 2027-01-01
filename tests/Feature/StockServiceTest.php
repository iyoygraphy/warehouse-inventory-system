<?php

namespace Tests\Feature;

use App\Http\Controllers\SetupController;
use App\Models\Category;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private function seedFixture(): array
    {
        app(SetupController::class)->defaults();
        Setting::put('installed', '1');

        $role = Role::where('slug', 'super-admin')->firstOrFail();
        $user = User::create([
            'name' => 'Test Admin',
            'email' => 'admin@warehouse.test',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
            'is_active' => true,
        ]);

        $whA = Warehouse::create(['code' => 'WH-A', 'name' => 'Gudang A', 'active' => true]);
        $whB = Warehouse::create(['code' => 'WH-B', 'name' => 'Gudang B', 'active' => true]);
        $cat = Category::create(['name' => 'Elektronik']);
        $unit = Unit::where('symbol', 'pcs')->firstOrFail();
        $product = Product::create([
            'sku' => 'SKU-TEST-01',
            'barcode' => '8990001000010',
            'barcode_type' => 'EAN13',
            'name' => 'Barcode Scanner Test',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'cost_price' => 500000,
            'selling_price' => 750000,
            'minimum_stock' => 2,
            'active' => true,
        ]);

        return [$user, $whA, $whB, $product];
    }

    public function test_install_page_loads_before_installation(): void
    {
        $response = $this->get('/install');

        $response->assertOk();
    }

    public function test_login_page_loads_and_dashboard_requires_auth_when_installed(): void
    {
        $this->seedFixture();

        $this->get('/login')->assertOk();
        $this->get('/')->assertRedirect('/login');
    }

    public function test_stock_in_out_and_negative_stock_protection(): void
    {
        [$user, $whA, , $product] = $this->seedFixture();
        $service = app(StockService::class);

        $service->create(
            ['type' => 'in', 'warehouse_id' => $whA->id],
            [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 500000]],
            $user->id
        );
        $this->assertEquals(10.0, (float) InventoryStock::where('product_id', $product->id)->where('warehouse_id', $whA->id)->value('quantity'));

        $service->create(
            ['type' => 'out', 'warehouse_id' => $whA->id],
            [['product_id' => $product->id, 'quantity' => 4]],
            $user->id
        );
        $this->assertEquals(6.0, (float) InventoryStock::where('product_id', $product->id)->where('warehouse_id', $whA->id)->value('quantity'));

        $this->expectException(ValidationException::class);
        $service->create(
            ['type' => 'out', 'warehouse_id' => $whA->id],
            [['product_id' => $product->id, 'quantity' => 99]],
            $user->id
        );
    }

    public function test_transfer_moves_stock_between_warehouses(): void
    {
        [$user, $whA, $whB, $product] = $this->seedFixture();
        $service = app(StockService::class);

        $service->create(
            ['type' => 'in', 'warehouse_id' => $whA->id],
            [['product_id' => $product->id, 'quantity' => 12]],
            $user->id
        );

        $tx = $service->create(
            ['type' => 'transfer', 'warehouse_id' => $whA->id, 'destination_warehouse_id' => $whB->id, 'status' => 'in_transit'],
            [['product_id' => $product->id, 'quantity' => 5]],
            $user->id
        );
        $this->assertEquals(7.0, (float) InventoryStock::where('product_id', $product->id)->where('warehouse_id', $whA->id)->value('quantity'));

        $service->receiveTransfer($tx, $user->id);
        $this->assertEquals(5.0, (float) InventoryStock::where('product_id', $product->id)->where('warehouse_id', $whB->id)->value('quantity'));
    }
}
