<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aşama 6: teslimde kaydedilen bilgiler (analizdeki "teslim alan kişi ve teslim km'si").
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->string('delivered_to_name', 150)->nullable()->after('delivered_at');
            $table->unsignedInteger('delivery_km')->nullable()->after('delivered_to_name');
            $table->index(['vehicle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            // MySQL, vehicle_id yabancı anahtarının kendi indeksini bileşik indeks eklenince kaldırır;
            // bileşik indeks silinmeden önce yabancı anahtar için tek sütunlu indeks geri eklenir.
            $table->index('vehicle_id', 'service_orders_vehicle_id_foreign');
            $table->dropIndex(['vehicle_id', 'status']);
            $table->dropColumn(['delivered_to_name', 'delivery_km']);
        });
    }
};
