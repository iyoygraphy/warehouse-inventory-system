<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('slug')->unique(); $table->json('permissions')->nullable(); $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->json('warehouse_scope')->nullable()->after('role_id');
            $table->string('phone')->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('phone');
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('code')->unique(); $table->string('address')->nullable(); $table->string('pic')->nullable(); $table->boolean('active')->default(true); $table->timestamps();
        });
        Schema::create('racks', function (Blueprint $table) {
            $table->id(); $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete(); $table->string('code'); $table->string('description')->nullable(); $table->timestamps(); $table->unique(['warehouse_id','code']);
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id(); $table->string('name')->unique(); $table->string('description')->nullable(); $table->timestamps();
        });
        Schema::create('units', function (Blueprint $table) {
            $table->id(); $table->string('name')->unique(); $table->string('symbol', 30)->unique(); $table->timestamps();
        });
        Schema::create('partners', function (Blueprint $table) {
            $table->id(); $table->enum('type',['supplier','customer']); $table->string('name'); $table->string('code')->nullable()->unique(); $table->string('phone')->nullable(); $table->string('email')->nullable(); $table->text('address')->nullable(); $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id(); $table->string('sku')->unique(); $table->string('barcode')->nullable()->unique(); $table->string('barcode_type',12)->default('CODE128'); $table->string('name'); $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete(); $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete(); $table->string('photo')->nullable(); $table->decimal('cost_price',16,2)->default(0); $table->decimal('selling_price',16,2)->default(0); $table->decimal('minimum_stock',14,3)->default(0); $table->boolean('active')->default(true); $table->timestamps();
        });
        Schema::create('inventory_stocks', function (Blueprint $table) {
            $table->id(); $table->foreignId('product_id')->constrained()->cascadeOnDelete(); $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete(); $table->foreignId('rack_id')->nullable()->constrained()->nullOnDelete(); $table->decimal('quantity',14,3)->default(0); $table->timestamps(); $table->unique(['product_id','warehouse_id']);
        });
        Schema::create('stock_transactions', function (Blueprint $table) {
            $table->id(); $table->string('number')->unique(); $table->enum('type',['in','out','transfer','opname','adjustment']); $table->enum('status',['draft','in_transit','pending_approval','completed','received','rejected'])->default('completed'); $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete(); $table->foreignId('destination_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete(); $table->foreignId('partner_id')->nullable()->constrained()->nullOnDelete(); $table->string('reference')->nullable(); $table->text('notes')->nullable(); $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete(); $table->timestamp('approved_at')->nullable(); $table->timestamps();
        });
        Schema::create('transaction_items', function (Blueprint $table) {
            $table->id(); $table->foreignId('stock_transaction_id')->constrained()->cascadeOnDelete(); $table->foreignId('product_id')->constrained()->restrictOnDelete(); $table->foreignId('rack_id')->nullable()->constrained()->nullOnDelete(); $table->decimal('quantity',14,3); $table->decimal('system_quantity',14,3)->nullable(); $table->decimal('physical_quantity',14,3)->nullable(); $table->decimal('unit_cost',16,2)->default(0); $table->string('reason')->nullable(); $table->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id(); $table->foreignId('product_id')->constrained()->restrictOnDelete(); $table->foreignId('warehouse_id')->constrained()->restrictOnDelete(); $table->foreignId('stock_transaction_id')->constrained()->cascadeOnDelete(); $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); $table->decimal('quantity_in',14,3)->default(0); $table->decimal('quantity_out',14,3)->default(0); $table->decimal('balance_before',14,3); $table->decimal('balance_after',14,3); $table->string('description')->nullable(); $table->timestamps(); $table->index(['product_id','warehouse_id','created_at']);
        });
        Schema::create('settings', function (Blueprint $table) { $table->id(); $table->string('key')->unique(); $table->longText('value')->nullable(); $table->timestamps(); });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); $table->string('action'); $table->string('subject_type')->nullable(); $table->unsignedBigInteger('subject_id')->nullable(); $table->json('before_data')->nullable(); $table->json('after_data')->nullable(); $table->string('ip_address',45)->nullable(); $table->timestamps(); $table->index(['subject_type','subject_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) { $table->dropConstrainedForeignId('role_id'); $table->dropColumn(['warehouse_scope','phone','is_active']); });
        Schema::dropIfExists('activity_logs'); Schema::dropIfExists('settings'); Schema::dropIfExists('stock_movements'); Schema::dropIfExists('transaction_items'); Schema::dropIfExists('stock_transactions'); Schema::dropIfExists('inventory_stocks'); Schema::dropIfExists('products'); Schema::dropIfExists('partners'); Schema::dropIfExists('units'); Schema::dropIfExists('categories'); Schema::dropIfExists('racks'); Schema::dropIfExists('warehouses'); Schema::dropIfExists('roles');
    }
};
