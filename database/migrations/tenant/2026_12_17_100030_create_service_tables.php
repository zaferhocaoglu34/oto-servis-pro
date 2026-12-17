<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * İşletme veritabanı – işçilik tanımları, randevu, servis kabul ve takip.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::create('labor_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('labor_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('labor_categories')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 255);
            $table->decimal('standard_hours', 6, 2)->nullable();
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->boolean('price_includes_vat')->default(true);
            $table->decimal('vat_rate', 5, 2);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
            $table->softDeletesDatetime();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            // Kayıtlı olmayan müşteri için iletişim bilgisi.
            $table->string('contact_name', 150)->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('requested_work')->nullable();
            $table->string('status', 20)->index();
            $table->foreignId('assigned_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            // service_orders tablosu oluştuktan sonra yabancı anahtar eklenir.
            $table->unsignedBigInteger('service_order_id')->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->index(['branch_id', 'starts_at']);
        });

        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('tracking_no', 20)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('advisor_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('status', 30);
            $table->string('priority', 20)->default('normal');
            $table->unsignedInteger('intake_km')->nullable();
            $table->text('complaint');
            $table->text('diagnosis')->nullable();
            $table->text('internal_note')->nullable();
            $table->dateTime('promised_at')->nullable();
            $table->dateTime('received_at');
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->boolean('is_locked')->default(false);
            $table->unsignedInteger('lock_version')->default(0);
            $table->unsignedSmallInteger('revision_no')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->index(['branch_id', 'status']);
            $table->index('received_at');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreign('service_order_id')->references('id')->on('service_orders')->restrictOnDelete();
        });

        Schema::create('service_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->string('line_type', 20);
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('labor_definition_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 255);
            $table->decimal('quantity', 12, 3);
            $table->foreignId('unit_id')->nullable()->constrained()->restrictOnDelete();
            // Fiyat ve maliyet satıra eklendiği andaki değerlerle saklanır (anlık görüntü).
            $table->decimal('unit_price', 14, 2);
            $table->decimal('unit_cost', 14, 4)->nullable();
            $table->decimal('discount_rate', 5, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2);
            $table->boolean('price_includes_vat')->default(true);
            $table->decimal('line_subtotal', 14, 2);
            $table->decimal('line_vat', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->foreignId('technician_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('status', 20)->index();
            $table->dateTime('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
        });

        Schema::create('service_order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('note', 500)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('created_at');
            $table->index(['service_order_id', 'id']);
        });

        DB::connection($this->connection)->unprepared(
            'CREATE TRIGGER service_order_status_history_block_update BEFORE UPDATE ON service_order_status_history FOR EACH ROW '
            ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'service_order_status_history kayitlari degistirilemez'"
        );
        DB::connection($this->connection)->unprepared(
            'CREATE TRIGGER service_order_status_history_block_delete BEFORE DELETE ON service_order_status_history FOR EACH ROW '
            ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'service_order_status_history kayitlari silinemez'"
        );

        Schema::create('service_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('fuel_level')->nullable();
            $table->json('damage_marks')->nullable();
            $table->json('checklist')->nullable();
            $table->text('items_left')->nullable();
            $table->foreignId('signature_document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->dateTime('signed_at')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
        });

        Schema::create('service_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->string('description', 500);
            $table->decimal('amount', 14, 2);
            $table->string('channel', 20);
            $table->string('status', 20)->index();
            $table->dateTime('requested_at');
            $table->dateTime('responded_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->datetimes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_approvals');
        Schema::dropIfExists('service_inspections');
        DB::connection($this->connection)->unprepared('DROP TRIGGER IF EXISTS service_order_status_history_block_delete');
        DB::connection($this->connection)->unprepared('DROP TRIGGER IF EXISTS service_order_status_history_block_update');
        Schema::dropIfExists('service_order_status_history');
        Schema::dropIfExists('service_order_items');
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropForeign(['service_order_id']);
        });
        Schema::dropIfExists('service_orders');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('labor_definitions');
        Schema::dropIfExists('labor_categories');
    }
};
