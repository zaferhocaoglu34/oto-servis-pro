<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dinamik paketler, ek modüller, abonelikler ve platform ödemeleri.
 * Tutarlar DECIMAL(12,2); abonelik ve ödeme kayıtları silinmez, durumla kapatılır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->string('description', 500)->nullable();
            $table->datetimes();
        });

        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->decimal('monthly_price', 12, 2);
            $table->decimal('yearly_price', 12, 2);
            $table->char('currency', 3)->default('TRY');
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->boolean('is_public')->default(true);
            $table->foreignId('custom_for_tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('feature_id')->constrained()->restrictOnDelete();
            $table->string('value', 50);
            $table->datetimes();

            $table->unique(['plan_id', 'feature_id']);
        });

        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->foreignId('feature_id')->constrained()->restrictOnDelete();
            $table->string('value', 50);
            $table->decimal('monthly_price', 12, 2);
            $table->decimal('yearly_price', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('billing_cycle', 10);
            $table->string('status', 30);
            $table->decimal('price', 12, 2);
            $table->char('currency', 3)->default('TRY');
            $table->dateTime('trial_ends_at')->nullable();
            $table->dateTime('current_period_start')->nullable();
            $table->dateTime('current_period_end')->nullable();
            $table->dateTime('grace_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->string('provider', 30)->nullable();
            $table->string('provider_subscription_ref', 191)->nullable()->unique();
            $table->datetimes();

            $table->index(['tenant_id', 'status']);
            $table->index(['status', 'current_period_end']);
        });

        Schema::create('subscription_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->foreignId('addon_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2);
            $table->string('status', 30)->default('active');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->datetimes();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->text('provider_token');
            $table->string('card_brand', 30)->nullable();
            $table->char('last_four', 4)->nullable();
            $table->unsignedTinyInteger('expires_month')->nullable();
            $table->unsignedSmallInteger('expires_year')->nullable();
            $table->boolean('is_default')->default(false);
            $table->datetimes();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('number', 30)->unique();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax_rate', 5, 2);
            $table->decimal('tax_total', 12, 2);
            $table->decimal('total', 12, 2);
            $table->char('currency', 3)->default('TRY');
            $table->string('status', 30)->default('draft');
            $table->dateTime('issued_at')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->string('pdf_path', 255)->nullable();
            $table->uuid('e_invoice_uuid')->nullable();
            $table->datetimes();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->string('description', 255);
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->datetimes();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('TRY');
            $table->string('status', 30)->index();
            $table->string('provider', 30);
            $table->string('provider_payment_ref', 191)->nullable()->unique();
            $table->uuid('idempotency_key')->unique();
            $table->unsignedTinyInteger('attempt_no')->default(1);
            $table->string('failure_code', 100)->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->json('provider_response')->nullable();
            $table->datetimes();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('subscription_addons');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('addons');
        Schema::dropIfExists('plan_features');
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('features');
    }
};
