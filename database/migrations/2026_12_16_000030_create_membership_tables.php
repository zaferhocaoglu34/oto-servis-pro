<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kullanıcı ↔ işletme üyelikleri ve süper adminin işletme adına giriş izinleri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_tenant_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->boolean('is_owner')->default(false);
            $table->string('status', 30)->default('invited');
            $table->foreignId('invited_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('invitation_token_hash', 64)->nullable()->unique();
            $table->dateTime('invitation_expires_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('last_accessed_at')->nullable();
            $table->datetimes();

            $table->unique(['user_id', 'tenant_id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('impersonation_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('platform_admin_id')->constrained()->restrictOnDelete();
            // support_ticket_id yabancı anahtarı, support_tickets oluştuktan sonra eklenir.
            $table->unsignedBigInteger('support_ticket_id')->nullable();
            $table->string('reason', 500);
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->datetimes();

            $table->index(['tenant_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impersonation_grants');
        Schema::dropIfExists('user_tenant_memberships');
    }
};
