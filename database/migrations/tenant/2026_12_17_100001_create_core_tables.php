<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * İşletme veritabanı – çekirdek: şube, personel, ayar, numara sayacı, denetim günlüğü,
 * belgeler ve özel alanlar.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 60)->nullable();
            $table->string('district', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            // Yalnızca tek bir varsayılan şube olabilir: varsayılan olmayanlarda NULL tutulur.
            $table->boolean('default_marker')->nullable()->storedAs('IF(`is_default` = 1, 1, NULL)')->unique();
            $table->datetimes();
            $table->softDeletesDatetime();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            // Master users.id; veritabanları arası yabancı anahtar olmadığı için uygulama katmanında doğrulanır.
            $table->unsignedBigInteger('user_id')->nullable()->unique();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('title', 100)->nullable();
            $table->boolean('is_technician')->default(false);
            $table->boolean('can_login')->default(false);
            $table->decimal('hourly_cost', 14, 2)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->date('hired_at')->nullable();
            $table->date('left_at')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
        });

        Schema::create('branch_employee', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->primary(['branch_id', 'employee_id']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->json('value');
            $table->string('type', 20);
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
        });

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50);
            $table->string('period', 10)->default('');
            $table->unsignedBigInteger('last_value')->default(0);
            $table->datetimes();
            $table->unique(['key', 'period']);
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('event', 50);
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->uuid('request_id')->nullable();
            $table->dateTime('created_at')->index();
            $table->index(['subject_type', 'subject_id']);
        });

        // İşletme içi denetim günlüğü yalnızca eklenebilir.
        DB::connection($this->connection)->unprepared(<<<'SQL'
            CREATE TRIGGER activity_log_block_update BEFORE UPDATE ON activity_log
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_log kayitlari degistirilemez'
        SQL);
        DB::connection($this->connection)->unprepared(<<<'SQL'
            CREATE TRIGGER activity_log_block_delete BEFORE DELETE ON activity_log
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_log kayitlari silinemez'
        SQL);

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('documentable_type', 100);
            $table->unsignedBigInteger('documentable_id');
            $table->string('category', 30);
            $table->string('disk', 20);
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['documentable_type', 'documentable_id']);
        });

        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 50);
            $table->string('key', 50);
            $table->string('label', 100);
            $table->string('field_type', 20);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
            $table->unique(['entity', 'key']);
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('definition_id')->constrained('custom_field_definitions')->restrictOnDelete();
            $table->string('entity_type', 100);
            $table->unsignedBigInteger('entity_id');
            $table->text('value')->nullable();
            $table->datetimes();
            $table->unique(['definition_id', 'entity_type', 'entity_id'], 'custom_field_values_definition_entity_unique');
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_field_definitions');
        Schema::dropIfExists('documents');
        DB::connection($this->connection)->unprepared('DROP TRIGGER IF EXISTS activity_log_block_delete');
        DB::connection($this->connection)->unprepared('DROP TRIGGER IF EXISTS activity_log_block_update');
        Schema::dropIfExists('activity_log');
        Schema::dropIfExists('number_sequences');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('branch_employee');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('branches');
    }
};
