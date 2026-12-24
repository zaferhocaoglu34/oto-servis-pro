<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kasa hareketine işlem tarihi, açıklama ve form anahtarı (Aşama 8). Gider, açılış ve transfer gibi tahsilat/ödeme
 * kaydı olmayan hareketler bilgisini kendi üzerinde taşır; aynı form iki kez gönderilirse ikinci hareket yazılmaz.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::table('cash_movements', function (Blueprint $table) {
            $table->dateTime('movement_date')->after('movement_type');
            $table->string('description', 255)->nullable()->after('balance_after');
            $table->uuid('idempotency_key')->nullable()->unique()->after('reversal_of_id');
            $table->index(['cash_account_id', 'movement_date']);
        });
    }

    public function down(): void
    {
        Schema::table('cash_movements', function (Blueprint $table) {
            // MySQL, yabancı anahtarın kullandığı dizini düşürmeyi reddeder; (cash_account_id, id) dizini kaldığı için sorun olmaz.
            $table->dropIndex(['cash_account_id', 'movement_date']);
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['movement_date', 'description', 'idempotency_key']);
        });
    }
};
