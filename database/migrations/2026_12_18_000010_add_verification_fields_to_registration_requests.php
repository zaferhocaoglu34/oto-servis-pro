<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aşama 3: self-service kayıtta e-posta kodunun süresi ve hatalı deneme sayısı.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registration_requests', function (Blueprint $table) {
            $table->dateTime('email_code_expires_at')->nullable()->after('email_code_hash');
            $table->unsignedTinyInteger('verification_attempts')->default(0)->after('email_code_expires_at');
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('registration_requests', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn(['email_code_expires_at', 'verification_attempts']);
        });
    }
};
