<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * İşletme veritabanı – parça ve stok: ürün, depo, stok defteri, tedarikçi, alış faturası, sayım.
 * Stok bakiyesi (product_stocks) stock_movements defterinden türetilen önbellektir.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 50);
            $table->boolean('allows_decimal')->default(false);
            $table->datetimes();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('product_categories')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->datetimes();
            $table->unique(['parent_id', 'name']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('sku', 50)->unique();
            $table->string('barcode', 50)->nullable()->index();
            $table->string('oem_no', 50)->nullable()->index();
            $table->string('name', 255)->index();
            $table->string('brand', 100)->nullable();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('purchase_price', 14, 2)->nullable();
            $table->decimal('sale_price', 14, 2)->default(0);
            $table->boolean('price_includes_vat')->default(true);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('critical_level', 12, 3)->nullable();
            $table->decimal('average_cost', 14, 4)->default(0);
            $table->boolean('is_stock_tracked')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->softDeletesDatetime();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('product_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 3)->default(0);
            $table->decimal('reserved_quantity', 12, 3)->default(0);
            $table->unsignedInteger('lock_version')->default(0);
            $table->dateTime('updated_at')->nullable();
            $table->unique(['product_id', 'warehouse_id']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('supplier_no', 20)->unique();
            $table->string('company_name', 255)->index();
            $table->string('tax_number', 11)->nullable()->index();
            $table->string('tax_office', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->text('address')->nullable();
            $table->string('contact_person', 150)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->softDeletesDatetime();
        });

        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('invoice_no', 50);
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->string('status', 20)->index();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->dateTime('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->unique(['supplier_id', 'invoice_no']);
        });

        Schema::create('purchase_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price', 14, 4);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('line_subtotal', 14, 2);
            $table->decimal('line_vat', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->datetimes();
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('count_no', 20)->unique();
            $table->string('status', 20)->index();
            $table->dateTime('started_at');
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
        });

        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('expected_quantity', 12, 3);
            $table->decimal('counted_quantity', 12, 3)->nullable();
            $table->decimal('difference', 12, 3)->nullable();
            $table->datetimes();
            $table->unique(['stock_count_id', 'product_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('movement_type', 30);
            // Giriş artı, çıkış eksi.
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('total_cost', 14, 2);
            $table->decimal('balance_after', 12, 3);
            $table->decimal('average_cost_after', 14, 4);
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->dateTime('created_at');
            $table->index(['product_id', 'warehouse_id', 'id']);
            $table->index(['source_type', 'source_id']);
        });

        $this->blockChanges('stock_movements');
    }

    public function down(): void
    {
        $this->dropBlocks('stock_movements');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('purchase_invoice_items');
        Schema::dropIfExists('purchase_invoices');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('product_stocks');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('units');
    }

    /** Defter tablosu yalnızca eklenebilir: güncelleme ve silme veritabanı seviyesinde reddedilir. */
    private function blockChanges(string $table): void
    {
        DB::connection($this->connection)->unprepared(
            "CREATE TRIGGER {$table}_block_update BEFORE UPDATE ON {$table} FOR EACH ROW "
            ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} kayitlari degistirilemez'"
        );
        DB::connection($this->connection)->unprepared(
            "CREATE TRIGGER {$table}_block_delete BEFORE DELETE ON {$table} FOR EACH ROW "
            ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} kayitlari silinemez'"
        );
    }

    private function dropBlocks(string $table): void
    {
        DB::connection($this->connection)->unprepared("DROP TRIGGER IF EXISTS {$table}_block_delete");
        DB::connection($this->connection)->unprepared("DROP TRIGGER IF EXISTS {$table}_block_update");
    }
};
