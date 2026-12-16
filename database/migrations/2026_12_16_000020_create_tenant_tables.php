<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İşletme (tenant) kaydı ve işletme veritabanlarının altyapı bilgisi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 20)->unique();
            $table->string('subdomain', 63)->unique();
            $table->string('legal_name', 255);
            $table->string('display_name', 150);
            $table->string('business_type', 30)->index();
            $table->string('tax_office', 100)->nullable();
            $table->string('tax_number', 11)->nullable();
            $table->string('email', 191);
            $table->string('phone', 20);
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('timezone', 50)->default('Europe/Istanbul');
            $table->string('locale', 10)->default('tr');
            $table->string('status', 30)->index();
            $table->dateTime('status_changed_at');
            // registration_request_id yabancı anahtarı, registration_requests tablosu oluştuktan sonra eklenir.
            $table->unsignedBigInteger('registration_request_id')->nullable();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('suspended_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('data_retention_until')->nullable();
            $table->dateTime('purged_at')->nullable();
            $table->datetimes();
        });

        Schema::create('database_servers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('host', 255);
            $table->unsignedSmallInteger('port')->default(3306);
            $table->string('provisioner_username', 32);
            $table->text('provisioner_password');
            $table->unsignedInteger('max_tenants')->default(500);
            $table->unsignedInteger('tenant_count')->default(0);
            $table->boolean('accepting_new')->default(true);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('tenant_database_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('database_server_id')->constrained()->restrictOnDelete();
            $table->string('database_name', 64)->unique();
            $table->string('username', 32)->unique();
            $table->text('password');
            $table->string('schema_version', 100)->nullable();
            $table->dateTime('migrated_at')->nullable();
            $table->string('migration_status', 30)->default('pending')->index();
            $table->text('last_migration_error')->nullable();
            $table->datetimes();
        });

        Schema::create('tenant_provisioning_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('step', 50);
            $table->unsignedTinyInteger('sequence');
            $table->string('status', 30)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('context')->nullable();
            $table->datetimes();

            $table->unique(['tenant_id', 'step']);
        });

        Schema::create('tenant_usage_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->date('stat_date');
            $table->unsignedInteger('active_users')->default(0);
            $table->unsignedInteger('branches')->default(0);
            $table->unsignedInteger('service_orders_opened')->default(0);
            $table->unsignedInteger('whatsapp_messages_sent')->default(0);
            $table->decimal('database_size_mb', 10, 2)->default(0);
            $table->decimal('storage_size_mb', 10, 2)->default(0);
            $table->datetimes();

            $table->unique(['tenant_id', 'stat_date']);
        });

        Schema::create('master_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50);
            $table->string('period', 10)->default('');
            $table->unsignedBigInteger('last_value')->default(0);
            $table->datetimes();

            $table->unique(['key', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_sequences');
        Schema::dropIfExists('tenant_usage_stats');
        Schema::dropIfExists('tenant_provisioning_steps');
        Schema::dropIfExists('tenant_database_connections');
        Schema::dropIfExists('database_servers');
        Schema::dropIfExists('tenants');
    }
};
