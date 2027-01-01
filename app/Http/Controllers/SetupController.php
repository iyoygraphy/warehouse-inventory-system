<?php

namespace App\Http\Controllers;

use App\Models\{Category, InventoryStock, Partner, Product, Rack, Role, Setting, StockMovement, StockTransaction, TransactionItem, Unit, User, Warehouse};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan, DB, Hash, Schema};

class SetupController extends Controller
{
    private function installed(): bool
    {
        try {
            return Schema::hasTable('settings') && Setting::getValue('installed') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public function show()
    {
        if ($this->installed()) {
            return redirect('/login');
        }
        $path = storage_path('app/public/uploads');
        if (!is_dir($path)) {
            @mkdir($path, 0775, true);
        }
        $checks = [
            'PHP 8.4.1+'       => PHP_VERSION_ID >= 80401,
            'pdo_mysql'        => extension_loaded('pdo_mysql'),
            'gd'               => extension_loaded('gd'),
            'mbstring'         => extension_loaded('mbstring'),
            'intl'             => extension_loaded('intl'),
            'uploads writable' => is_writable($path),
        ];
        return view('install', ['checks' => $checks, 'canInstall' => !in_array(false, $checks, true)]);
    }

    public function store(Request $request)
    {
        if ($this->installed()) {
            return redirect('/login');
        }
        abort_if(
            PHP_VERSION_ID < 80401 || !extension_loaded('pdo_mysql') || !extension_loaded('gd') || !extension_loaded('mbstring') || !extension_loaded('intl') || !is_writable(storage_path('app/public/uploads')),
            500,
            'Persyaratan server belum terpenuhi.'
        );
        $v = $request->validate([
            'db_host'        => 'required',
            'db_port'        => 'required|integer',
            'db_name'        => 'required',
            'db_user'        => 'required',
            'db_password'    => 'nullable',
            'admin_name'     => 'required|string|max:120',
            'admin_email'    => 'required|email',
            'admin_password' => 'required|min:10|confirmed',
            'demo'           => 'nullable',
        ]);
        try {
            $envPath = base_path('.env');
            $env = is_file($envPath) ? file_get_contents($envPath) : file_get_contents(base_path('.env.example'));
            if (!str_contains($env, 'APP_KEY=base64:')) {
                $env = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=base64:' . base64_encode(random_bytes(32)), $env);
            }
            foreach ([
                'DB_CONNECTION' => 'mysql',
                'DB_HOST'       => $v['db_host'],
                'DB_PORT'       => $v['db_port'],
                'DB_DATABASE'   => $v['db_name'],
                'DB_USERNAME'   => $v['db_user'],
                'DB_PASSWORD'   => $v['db_password'] ?? '',
            ] as $key => $value) {
                $line = $key . '="' . str_replace('"', '\\"', (string)$value) . '"';
                $env = preg_match('/^' . preg_quote($key, '/') . '=.*/m', $env)
                    ? preg_replace('/^' . preg_quote($key, '/') . '=.*/m', $line, $env)
                    : $env . PHP_EOL . $line;
            }
            file_put_contents($envPath, $env, LOCK_EX);

            foreach ([
                'database.default'                      => 'mysql',
                'database.connections.mysql.host'       => $v['db_host'],
                'database.connections.mysql.port'       => $v['db_port'],
                'database.connections.mysql.database'   => $v['db_name'],
                'database.connections.mysql.username'   => $v['db_user'],
                'database.connections.mysql.password'   => $v['db_password'] ?? '',
            ] as $key => $value) {
                config([$key => $value]);
            }
            DB::purge('mysql');
            DB::connection('mysql')->getPdo();

            Artisan::call('migrate', ['--force' => true]);
            try {
                Artisan::call('storage:link');
            } catch (\Throwable) {
            }
            $this->defaults();

            $role = Role::where('slug', 'super-admin')->first();
            $admin = User::updateOrCreate(
                ['email' => $v['admin_email']],
                ['name' => $v['admin_name'], 'password' => Hash::make($v['admin_password']), 'role_id' => $role->id, 'is_active' => true]
            );

            if ($request->boolean('demo')) {
                $this->seedRichDemoData($admin);
            }

            Setting::put('installed', '1');
            return redirect('/login')->with('status', 'Instalasi selesai. Silakan masuk menggunakan akun Super Admin.');
        } catch (\Throwable $e) {
            return back()
                ->withInput($request->except(['db_password', 'admin_password', 'admin_password_confirmation']))
                ->withErrors(['setup' => 'Koneksi atau instalasi gagal: ' . $e->getMessage()]);
        }
    }

    public function defaults(): void
    {
        $all = [
            'super-admin'       => ['Super Admin', ['*']],
            'warehouse-manager' => ['Warehouse Manager', ['dashboard.view', 'products.view', 'products.manage', 'warehouses.manage', 'transactions.create', 'transactions.approve', 'reports.view', 'scanner.use']],
            'warehouse-staff'   => ['Staff Gudang', ['dashboard.view', 'products.view', 'transactions.create', 'scanner.use']],
            'auditor'           => ['Auditor / Viewer', ['dashboard.view', 'products.view', 'reports.view', 'logs.view']],
        ];
        foreach ($all as $slug => [$name, $permissions]) {
            Role::updateOrCreate(['slug' => $slug], ['name' => $name, 'permissions' => $permissions]);
        }
        foreach ([
            'business_name'   => 'WarehouseOS Demo',
            'address'         => 'Kawasan Industri Cikupa Mas, Tangerang, Banten',
            'phone'           => '0851-6359-0027',
            'business_email'  => 'demo@iyoygraphy.com',
            'tax_id'          => '01.234.567.8-415.000',
            'language'        => 'id',
            'currency'        => 'IDR',
            'currency_symbol' => 'Rp',
            'timezone'        => 'Asia/Jakarta',
            'date_format'     => 'd/m/Y',
            'theme_color'     => '#0a0a0a',
            'theme_mode'      => 'light',
            'prefix_sku'      => 'SKU-',
            'prefix_in'       => 'IN-',
            'prefix_out'      => 'OUT-',
            'prefix_transfer' => 'TRF-',
            'prefix_opname'   => 'OPN-',
            'installed'       => '0',
        ] as $key => $value) {
            Setting::put($key, $value);
        }
        foreach (['Piece' => 'pcs', 'Box' => 'box', 'Carton' => 'ctn', 'Kilogram' => 'kg', 'Liter' => 'L'] as $name => $symbol) {
            Unit::firstOrCreate(['symbol' => $symbol], ['name' => $name]);
        }
    }

    private function seedRichDemoData(User $admin): void
    {
        $whJkt = Warehouse::firstOrCreate(['code' => 'WH-JKT'], ['name' => 'Gudang Pusat Jakarta', 'address' => 'Kawasan Industri Cikupa, Tangerang', 'pic' => $admin->name, 'active' => true]);
        $whSby = Warehouse::firstOrCreate(['code' => 'WH-SBY'], ['name' => 'Gudang Cabang Surabaya', 'address' => 'Rungkut Industri Raya No. 45, Surabaya', 'pic' => 'Hendra Gunawan', 'active' => true]);

        $rA1 = Rack::firstOrCreate(['warehouse_id' => $whJkt->id, 'code' => 'A-01'], ['description' => 'Rak Elektronik & Sensor']);
        $rA2 = Rack::firstOrCreate(['warehouse_id' => $whJkt->id, 'code' => 'A-02'], ['description' => 'Rak Sparepart Elektrikal']);
        $rB1 = Rack::firstOrCreate(['warehouse_id' => $whJkt->id, 'code' => 'B-01'], ['description' => 'Rak Kemasan & Safety']);
        $rS1 = Rack::firstOrCreate(['warehouse_id' => $whSby->id, 'code' => 'S-01'], ['description' => 'Rak Distribusi Timur']);

        $cElec = Category::firstOrCreate(['name' => 'Elektronik & IT'], ['description' => 'Perangkat IT, barcode scanner, jaringan']);
        $cPart = Category::firstOrCreate(['name' => 'Sparepart Industri'], ['description' => 'Komponen PLC, relay, sensor, kabel']);
        $cPack = Category::firstOrCreate(['name' => 'Kemasan & ATK'], ['description' => 'Label thermal, dus karton, lakban']);
        $cSafe = Category::firstOrCreate(['name' => 'Safety & APD'], ['description' => 'Helm proyek, sarung tangan, rompi']);

        $uPcs = Unit::where('symbol', 'pcs')->first();
        $uBox = Unit::where('symbol', 'box')->first();
        $uCtn = Unit::where('symbol', 'ctn')->first();

        $sup1 = Partner::firstOrCreate(['code' => 'SUP-01'], ['type' => 'supplier', 'name' => 'PT Sumber Komponen Jaya', 'phone' => '021-5550112', 'email' => 'order@sumberkomponen.example', 'address' => 'Jakarta Barat']);
        $sup2 = Partner::firstOrCreate(['code' => 'SUP-02'], ['type' => 'supplier', 'name' => 'CV Mitra Elektrikal Nusantara', 'phone' => '021-5550899', 'email' => 'sales@mitraelektrikal.example', 'address' => 'Tangerang']);
        $cus1 = Partner::firstOrCreate(['code' => 'CUS-01'], ['type' => 'customer', 'name' => 'PT Maju Manufaktur Sejahtera', 'phone' => '021-7778123', 'email' => 'proc@majumanufaktur.example', 'address' => 'Cikarang']);
        Partner::firstOrCreate(['code' => 'CUS-02'], ['type' => 'customer', 'name' => 'Toko Teknik Sentosa', 'phone' => '031-8441290', 'email' => 'info@tekniksentosa.example', 'address' => 'Surabaya']);

        if (Product::count() > 0) {
            return;
        }

        $catalog = [
            ['SKU-0001', '8991001000011', 'EAN13', 'Barcode Scanner 2D Wireless Bluetooth', $cElec->id, $uPcs->id, 680000, 950000, 10, $rA1->id, 42, 12],
            ['SKU-0002', '8991001000028', 'EAN13', 'Printer Label Thermal 80mm USB/LAN', $cElec->id, $uPcs->id, 1150000, 1550000, 8, $rA1->id, 18, 6],
            ['SKU-0003', '8991001000035', 'CODE128', 'PLC Modular 24VDC 16-Channel I/O', $cPart->id, $uPcs->id, 2450000, 3200000, 5, $rA2->id, 9, 4],
            ['SKU-0004', '8991001000042', 'CODE128', 'Sensor Suhu & Kelembapan Industrial Modbus', $cPart->id, $uPcs->id, 385000, 540000, 15, $rA2->id, 7, 3], // Low stock!
            ['SKU-0005', '8991001000059', 'CODE128', 'Power Supply Switching 24V 10A DIN Rail', $cPart->id, $uPcs->id, 290000, 425000, 12, $rA2->id, 34, 15],
            ['SKU-0006', '8991001000066', 'EAN13', 'Roll Stiker Thermal Barcode 50x30mm (1000 pcs)', $cPack->id, $uBox->id, 65000, 95000, 25, $rB1->id, 14, 10], // Low stock!
            ['SKU-0007', '8991001000073', 'EAN13', 'Karton Box Double Wall 40x30x30cm', $cPack->id, $uCtn->id, 145000, 195000, 20, $rB1->id, 65, 30],
            ['SKU-0008', '8991001000080', 'CODE128', 'Helm Safety Industrial SNI + Chinstrap', $cSafe->id, $uPcs->id, 85000, 130000, 15, $rB1->id, 50, 20],
        ];

        $txIn = StockTransaction::create([
            'number'       => 'IN-' . date('Ymd') . '-001',
            'type'         => 'in',
            'status'       => 'completed',
            'warehouse_id' => $whJkt->id,
            'partner_id'   => $sup1->id,
            'reference'    => 'PO-2026-8810',
            'notes'        => 'Penerimaan stok awal gudang pusat (demo)',
            'created_by'   => $admin->id,
            'approved_by'  => $admin->id,
            'approved_at'  => now()->subDays(5),
        ]);

        $txOut = StockTransaction::create([
            'number'       => 'OUT-' . date('Ymd') . '-001',
            'type'         => 'out',
            'status'       => 'completed',
            'warehouse_id' => $whJkt->id,
            'partner_id'   => $cus1->id,
            'reference'    => 'DO-2026-4412',
            'notes'        => 'Pengiriman pesanan ke PT Maju Manufaktur',
            'created_by'   => $admin->id,
            'approved_by'  => $admin->id,
            'approved_at'  => now()->subDays(2),
        ]);

        $txTrf = StockTransaction::create([
            'number'                   => 'TRF-' . date('Ymd') . '-001',
            'type'                     => 'transfer',
            'status'                   => 'received',
            'warehouse_id'             => $whJkt->id,
            'destination_warehouse_id' => $whSby->id,
            'reference'                => 'MUT-SBY-09',
            'notes'                    => 'Distribusi stok cabang Surabaya',
            'created_by'               => $admin->id,
            'approved_by'              => $admin->id,
            'approved_at'              => now()->subDay(),
        ]);

        foreach ($catalog as $idx => [$sku, $barcode, $btype, $name, $catId, $unitId, $cost, $sell, $min, $rackId, $qtyJkt, $qtySby]) {
            $prod = Product::create([
                'sku'           => $sku,
                'barcode'       => $barcode,
                'barcode_type'  => $btype,
                'name'          => $name,
                'category_id'   => $catId,
                'unit_id'       => $unitId,
                'cost_price'    => $cost,
                'selling_price' => $sell,
                'minimum_stock' => $min,
                'active'        => true,
            ]);

            InventoryStock::create(['product_id' => $prod->id, 'warehouse_id' => $whJkt->id, 'rack_id' => $rackId, 'quantity' => $qtyJkt]);
            InventoryStock::create(['product_id' => $prod->id, 'warehouse_id' => $whSby->id, 'rack_id' => $rS1->id, 'quantity' => $qtySby]);

            $inQty = $qtyJkt + ($idx < 3 ? 5 : 0);
            TransactionItem::create(['stock_transaction_id' => $txIn->id, 'product_id' => $prod->id, 'rack_id' => $rackId, 'quantity' => $inQty, 'unit_cost' => $cost]);
            StockMovement::create([
                'product_id'           => $prod->id,
                'warehouse_id'         => $whJkt->id,
                'stock_transaction_id' => $txIn->id,
                'user_id'              => $admin->id,
                'quantity_in'          => $inQty,
                'quantity_out'         => 0,
                'balance_before'       => 0,
                'balance_after'        => $inQty,
                'description'          => 'Stok masuk ' . $txIn->number,
            ]);

            if ($idx < 3) {
                TransactionItem::create(['stock_transaction_id' => $txOut->id, 'product_id' => $prod->id, 'rack_id' => $rackId, 'quantity' => 5, 'unit_cost' => $cost]);
                StockMovement::create([
                    'product_id'           => $prod->id,
                    'warehouse_id'         => $whJkt->id,
                    'stock_transaction_id' => $txOut->id,
                    'user_id'              => $admin->id,
                    'quantity_in'          => 0,
                    'quantity_out'         => 5,
                    'balance_before'       => $inQty,
                    'balance_after'        => $qtyJkt,
                    'description'          => 'Pengiriman keluar ' . $txOut->number,
                ]);
            }

            TransactionItem::create(['stock_transaction_id' => $txTrf->id, 'product_id' => $prod->id, 'rack_id' => $rS1->id, 'quantity' => $qtySby, 'unit_cost' => $cost]);
            StockMovement::create([
                'product_id'           => $prod->id,
                'warehouse_id'         => $whSby->id,
                'stock_transaction_id' => $txTrf->id,
                'user_id'              => $admin->id,
                'quantity_in'          => $qtySby,
                'quantity_out'         => 0,
                'balance_before'       => 0,
                'balance_after'        => $qtySby,
                'description'          => 'Transfer masuk dari WH-JKT (' . $txTrf->number . ')',
            ]);
        }

        // Also seed a Warehouse Manager demo account
        $mgrRole = Role::where('slug', 'warehouse-manager')->first();
        if ($mgrRole) {
            User::firstOrCreate(
                ['email' => 'manager@demo.local'],
                ['name' => 'Rina Kusuma (Manager)', 'password' => Hash::make('Password123!'), 'role_id' => $mgrRole->id, 'is_active' => true]
            );
        }
    }
}
