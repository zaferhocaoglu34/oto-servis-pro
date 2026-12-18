<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İşletme veritabanı – müşteri ve araç kayıtları.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('customer_no', 20)->unique();
            $table->string('type', 20);
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('company_name', 255)->nullable();
            $table->string('display_name', 255)->index();
            // TCKN şifreli saklanır; arama geri döndürülemez özet (HMAC-SHA256) üzerinden yapılır.
            $table->text('national_id')->nullable();
            $table->char('national_id_hash', 64)->nullable()->index();
            $table->string('tax_number', 11)->nullable()->index();
            $table->string('tax_office', 100)->nullable();
            $table->string('phone', 20)->nullable()->index();
            $table->string('phone_secondary', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 60)->nullable();
            $table->string('district', 60)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('kvkk_consent_at')->nullable();
            $table->boolean('notification_consent')->default(false);
            $table->boolean('marketing_consent')->default(false);
            $table->dateTime('marketing_consent_at')->nullable();
            $table->foreignId('preferred_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->softDeletesDatetime();
        });

        Schema::create('vehicle_brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('source', 20)->default('platform');
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('vehicle_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained('vehicle_brands')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('source', 20)->default('platform');
            $table->boolean('is_active')->default(true);
            $table->datetimes();
            $table->unique(['brand_id', 'name']);
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            // Plaka boşluksuz, büyük harfle saklanır (34ABC123).
            $table->string('plate', 15);
            // Plaka yalnızca silinmemiş araçlar arasında benzersizdir; silinen aracın plakası yeniden kaydedilebilir.
            $table->string('active_plate', 15)->nullable()->storedAs('IF(`deleted_at` IS NULL, `plate`, NULL)')->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('vehicle_brands')->restrictOnDelete();
            $table->foreignId('model_id')->nullable()->constrained('vehicle_models')->restrictOnDelete();
            $table->unsignedSmallInteger('model_year')->nullable();
            $table->string('vin', 17)->nullable()->index();
            $table->string('engine_no', 30)->nullable();
            $table->string('fuel_type', 20)->nullable();
            $table->string('transmission', 20)->nullable();
            $table->string('color', 40)->nullable();
            $table->unsignedInteger('current_km')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index('plate');
        });

        Schema::create('vehicle_ownerships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->dateTime('created_at');
            $table->index(['vehicle_id', 'ended_at']);
        });

        Schema::create('vehicle_km_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('km');
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->boolean('is_rollback_warning')->default(false);
            $table->foreignId('recorded_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->dateTime('recorded_at');
            $table->index(['vehicle_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_km_logs');
        Schema::dropIfExists('vehicle_ownerships');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('vehicle_models');
        Schema::dropIfExists('vehicle_brands');
        Schema::dropIfExists('customers');
    }
};
