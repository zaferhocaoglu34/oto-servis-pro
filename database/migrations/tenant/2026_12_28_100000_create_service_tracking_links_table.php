<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aşama 9: müşteri takip bağlantıları. Servis başına tek kayıt; yenilemede aynı kayıt yeni kod alır.
 * Kod şifreli saklanır, arama geri döndürülemez özet (SHA-256) üzerinden yapılır.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::create('service_tracking_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->unique()->constrained()->restrictOnDelete();
            $table->text('token');
            $table->char('token_hash', 64)->unique();
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('employees')->restrictOnDelete();
            $table->datetimes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_tracking_links');
    }
};
