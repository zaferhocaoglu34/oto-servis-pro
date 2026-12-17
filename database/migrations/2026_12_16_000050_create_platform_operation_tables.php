<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Self-service kayıt, destek, denetim günlüğü ve sistem ayarları.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('business_name', 255);
            $table->string('business_type', 30);
            $table->string('contact_name', 150);
            $table->string('email', 191)->index();
            $table->string('phone', 20)->index();
            $table->string('city', 100)->nullable();
            $table->string('requested_subdomain', 63);
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->restrictOnDelete();
            $table->string('billing_cycle', 10)->nullable();
            $table->char('email_code_hash', 64)->nullable();
            $table->char('phone_code_hash', 64)->nullable();
            $table->dateTime('email_verified_at')->nullable();
            $table->dateTime('phone_verified_at')->nullable();
            $table->dateTime('terms_accepted_at');
            $table->dateTime('kvkk_acknowledged_at');
            $table->string('status', 30)->index();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('ip_address', 45)->index();
            $table->string('user_agent', 500)->nullable();
            $table->dateTime('expires_at');
            $table->datetimes();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $table->string('subject', 255);
            $table->string('category', 30);
            $table->string('priority', 10)->default('normal');
            $table->string('status', 30)->index();
            $table->dateTime('last_activity_at');
            $table->dateTime('closed_at')->nullable();
            $table->datetimes();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->restrictOnDelete();
            $table->string('author_type', 20);
            $table->unsignedBigInteger('author_id');
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->json('attachments')->nullable();
            $table->datetimes();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('occurred_at', 3);
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('event', 100);
            $table->string('severity', 10)->default('info');
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->json('properties')->nullable();

            $table->index(['actor_type', 'actor_id', 'occurred_at']);
            $table->index(['tenant_id', 'occurred_at']);
            $table->index(['event', 'occurred_at']);
        });

        // Denetim günlüğü yalnızca eklenebilir: güncelleme ve silme veritabanı seviyesinde reddedilir.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER audit_logs_block_update BEFORE UPDATE ON audit_logs
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs kayitlari degistirilemez'
        SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER audit_logs_block_delete BEFORE DELETE ON audit_logs
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs kayitlari silinemez'
        SQL);

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->json('value');
            $table->boolean('is_encrypted')->default(false);
            $table->string('description', 500)->nullable();
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $table->datetimes();
        });

        // Döngüsel bağımlılık nedeniyle sonradan eklenen yabancı anahtarlar.
        Schema::table('tenants', function (Blueprint $table) {
            $table->foreign('registration_request_id')->references('id')->on('registration_requests')->restrictOnDelete();
        });
        Schema::table('impersonation_grants', function (Blueprint $table) {
            $table->foreign('support_ticket_id')->references('id')->on('support_tickets')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('impersonation_grants', function (Blueprint $table) {
            $table->dropForeign(['support_ticket_id']);
        });
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropForeign(['registration_request_id']);
        });
        Schema::dropIfExists('system_settings');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_block_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_block_update');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('registration_requests');
    }
};
