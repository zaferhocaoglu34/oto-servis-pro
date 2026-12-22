<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İşletme veritabanı – müşteri araması için indeksler (Aşama 5).
 * Telefonun son hanelerinden arama, ters çevrilmiş numara üzerinde önek aramasıyla indeks kullanır.
 */
return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('phone_reversed', 20)->nullable()->storedAs('REVERSE(`phone`)')->after('phone')->index();
            $table->index('phone_secondary');
            $table->index('first_name');
            $table->index('last_name');
            $table->index('company_name');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['company_name']);
            $table->dropIndex(['last_name']);
            $table->dropIndex(['first_name']);
            $table->dropIndex(['phone_secondary']);
            $table->dropIndex(['phone_reversed']);
            $table->dropColumn('phone_reversed');
        });
    }
};
