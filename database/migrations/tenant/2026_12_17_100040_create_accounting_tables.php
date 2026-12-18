<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * İşletme veritabanı – cari hesap, tahsilat/ödeme, kasa ve banka.
 * Cari ve kasa bakiyeleri account_transactions ve cash_movements defterlerinden türetilen önbellektir.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::create('current_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('account_type', 20)->index();
            $table->foreignId('customer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('name', 255);
            // Artı bakiye: hesap sahibi işletmeye borçlu.
            $table->decimal('balance', 14, 2)->default(0);
            $table->decimal('risk_limit', 14, 2)->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('account_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('current_account_id')->constrained()->restrictOnDelete();
            $table->dateTime('transaction_date');
            $table->string('transaction_type', 30);
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->decimal('balance_after', 14, 2);
            $table->string('description', 255)->nullable();
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('account_transactions')->restrictOnDelete();
            $table->uuid('idempotency_key')->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->dateTime('created_at');
            $table->index(['current_account_id', 'id']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('account_type', 20);
            $table->string('name', 100);
            $table->string('bank_name', 100)->nullable();
            $table->string('iban', 34)->nullable();
            $table->decimal('balance', 14, 2)->default(0);
            $table->unsignedInteger('lock_version')->default(0);
            $table->boolean('is_active')->default(true);
            $table->datetimes();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('payment_no', 20)->unique();
            $table->string('direction', 10);
            $table->foreignId('current_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 14, 2);
            $table->dateTime('paid_at');
            $table->string('description', 255)->nullable();
            $table->string('status', 20)->index();
            $table->foreignId('reversed_by_payment_id')->nullable()->unique()->constrained('payments')->restrictOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
            $table->index(['current_account_id', 'paid_at']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_account_id')->constrained()->restrictOnDelete();
            $table->string('movement_type', 30);
            // Giriş artı, çıkış eksi.
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('cash_movements')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->dateTime('created_at');
            $table->index(['cash_account_id', 'id']);
            $table->index(['source_type', 'source_id']);
        });

        $connection = DB::connection($this->connection);

        // Borç ve alacak negatif olamaz ve bir harekette ikisinden yalnızca biri dolu olur.
        $connection->statement(
            'ALTER TABLE account_transactions ADD CONSTRAINT account_transactions_debit_credit_check '
            .'CHECK (debit >= 0 AND credit >= 0 AND ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)))'
        );
        $connection->statement(
            'ALTER TABLE payments ADD CONSTRAINT payments_amount_positive_check CHECK (amount > 0)'
        );
        $connection->statement(
            'ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_nonzero_check CHECK (amount <> 0)'
        );

        foreach (['account_transactions', 'cash_movements'] as $ledger) {
            $connection->unprepared(
                "CREATE TRIGGER {$ledger}_block_update BEFORE UPDATE ON {$ledger} FOR EACH ROW "
                ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$ledger} kayitlari degistirilemez'"
            );
            $connection->unprepared(
                "CREATE TRIGGER {$ledger}_block_delete BEFORE DELETE ON {$ledger} FOR EACH ROW "
                ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$ledger} kayitlari silinemez'"
            );
        }

        // Müşteri carisinde customer_id, tedarikçi carisinde supplier_id dolu olur; "diğer" tipte ikisi de boştur.
        // Sütunlarda yabancı anahtar eylemi olduğu için CHECK yerine tetikleyiciyle denetlenir.
        foreach (['INSERT', 'UPDATE'] as $event) {
            $name = 'current_accounts_owner_check_'.strtolower($event);
            $connection->unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$event} ON current_accounts FOR EACH ROW
                BEGIN
                    IF NOT (
                        (NEW.account_type = 'customer' AND NEW.customer_id IS NOT NULL AND NEW.supplier_id IS NULL)
                        OR (NEW.account_type = 'supplier' AND NEW.supplier_id IS NOT NULL AND NEW.customer_id IS NULL)
                        OR (NEW.account_type = 'other' AND NEW.customer_id IS NULL AND NEW.supplier_id IS NULL)
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'current_accounts hesap tipi ile bagli kart uyusmuyor';
                    END IF;
                END
            SQL);
        }
    }

    public function down(): void
    {
        $connection = DB::connection($this->connection);

        foreach (['insert', 'update'] as $event) {
            $connection->unprepared("DROP TRIGGER IF EXISTS current_accounts_owner_check_{$event}");
        }

        foreach (['cash_movements', 'account_transactions'] as $ledger) {
            $connection->unprepared("DROP TRIGGER IF EXISTS {$ledger}_block_delete");
            $connection->unprepared("DROP TRIGGER IF EXISTS {$ledger}_block_update");
        }

        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('cash_accounts');
        Schema::dropIfExists('account_transactions');
        Schema::dropIfExists('current_accounts');
    }
};
