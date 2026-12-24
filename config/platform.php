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

    'tenant_database' => [
        // İşletme veritabanı ve kullanıcı adı önekleri: servis_000001 / ts_000001. Testler, geliştirme
        // veritabanlarıyla çakışmamak için farklı önek kullanır (phpunit.xml).
        'database_prefix' => env('TENANT_DB_PREFIX', 'servis_'),
        'user_prefix' => env('TENANT_DB_USER_PREFIX', 'ts_'),
        // İşletme veritabanı kullanıcısının bağlanabileceği istemci adresi (MySQL kullanıcı "host" kısmı).
        // Canlıda uygulama sunucularının iç ağ adresiyle daraltılmalıdır, örn. 10.0.0.%.
        'user_host' => env('TENANT_DB_USER_HOST', '%'),
    ],

    'provisioning' => [
        // Başarısız kurulum adımı bu aralıklarla (saniye) otomatik yeniden denenir.
        'retry_backoff' => [60, 300, 900],
        // İşletme sahibine gönderilen davet bağlantısının geçerlilik süresi (saat).
        'invitation_ttl_hours' => 48,
    ],

    'registration' => [
        // Self-service kayıt formu varsayılan olarak kapalıdır; süper admin oluşturma her zaman açıktır.
        'enabled' => (bool) env('REGISTRATION_ENABLED', false),
        // Doğrulanmamış kayıt talepleri bu süre sonunda "süresi doldu" olur (saat).
        'request_ttl_hours' => 48,
        // Self-service kayıt: e-posta doğrulama kodunun geçerlilik süresi ve deneme hakkı.
        'code_ttl_minutes' => 15,
        'max_code_attempts' => 5,
        // IP başına saatte en fazla kayıt talebi.
        'max_requests_per_hour' => 5,
    ],

    // Cloudflare Turnstile (captcha). Gizli anahtar tanımlı değilse doğrulama atlanır (geliştirme).
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'admin_auth' => [
        // Bu kadar hatalı denemeden sonra hesap geçici olarak kilitlenir.
        'max_attempts' => (int) env('ADMIN_MAX_LOGIN_ATTEMPTS', 5),
        'lockout_minutes' => (int) env('ADMIN_LOCKOUT_MINUTES', 15),
        // 2FA adımında oturumun bekleyebileceği en uzun süre (dakika).
        'two_factor_pending_minutes' => 10,
        'recovery_code_count' => 8,
    ],

    'panel_auth' => [
        // İşletme paneli: bu kadar hatalı denemeden sonra hesap geçici olarak kilitlenir.
        'max_attempts' => (int) env('PANEL_MAX_LOGIN_ATTEMPTS', 5),
        'lockout_minutes' => (int) env('PANEL_LOCKOUT_MINUTES', 15),
        // "Beni hatırla" süresi (gün). Oturumun boşta kalma süresi SESSION_LIFETIME (dakika, 120).
        'remember_days' => 14,
    ],

    'accounting' => [
        // Aynı kişiyle aynı gün yapılan nakit işlem bu tutarı aşarsa uyarı gösterilir (tevsik zorunluluğu, TL).
        // Sınır mevzuatla değişir; kayıt engellenmez. Boş bırakılırsa uyarı kapanır.
        'daily_cash_limit' => (string) env('DAILY_CASH_LIMIT', '30000'),
    ],

    'two_factor' => [
        'issuer' => env('APP_NAME', 'OTO SERVIS PRO'),
        // Saat kaymasına tolerans: önceki ve sonraki 30 saniyelik pencere.
        'window' => 1,
    ],

];
