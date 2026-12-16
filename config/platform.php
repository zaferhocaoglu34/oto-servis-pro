<?php

return [

    /*
     * Kök alan adı. İşletmeler <subdomain>.domain, süper admin paneli
     * <admin_subdomain>.domain adresinde çalışır.
     */
    'domain' => env('APP_DOMAIN', 'otoservispro.test'),

    'admin_subdomain' => env('ADMIN_SUBDOMAIN', 'admin'),

    /*
     * İşletme alt alan adı olarak kullanılamayacak kelimeler.
     */
    'reserved_subdomains' => [
        'admin', 'api', 'www', 'app', 'mail', 'smtp', 'ftp', 'panel', 'destek',
        'support', 'status', 'static', 'cdn', 'assets', 'webhooks', 'takip',
    ],

    'admin_auth' => [
        // Bu kadar hatalı denemeden sonra hesap geçici olarak kilitlenir.
        'max_attempts' => (int) env('ADMIN_MAX_LOGIN_ATTEMPTS', 5),
        'lockout_minutes' => (int) env('ADMIN_LOCKOUT_MINUTES', 15),
        // 2FA adımında oturumun bekleyebileceği en uzun süre (dakika).
        'two_factor_pending_minutes' => 10,
        'recovery_code_count' => 8,
    ],

    'two_factor' => [
        'issuer' => env('APP_NAME', 'OTO SERVIS PRO'),
        // Saat kaymasına tolerans: önceki ve sonraki 30 saniyelik pencere.
        'window' => 1,
    ],

];
