<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Raporların tarih aralığı sorguları için dizinler (Aşama 10). Veri değiştirmez. */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->index('closed_at');
            $table->index('delivered_at');
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index(['movement_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['movement_type', 'created_at']);
        });
        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropIndex(['delivered_at']);
            $table->dropIndex(['closed_at']);
        });
    }
};
