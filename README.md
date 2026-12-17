# OTO SERVİS PRO

Oto servis işletmelerine abonelikle sunulan, çok kiracılı (multi-tenant) servis yönetim ve müşteri takip sistemi.

- **Mimari:** Her işletmeye ayrı MySQL veritabanı (`servis_NNNNNN`) + merkezi `oto_servis_master` veritabanı.
- **Teknoloji:** PHP 8.3, Laravel 13, MySQL 8.4, Redis, Bootstrap 5, Vite.
- **Paneller:** Süper Admin (`admin.<alan adı>`) ve İşletme Paneli (`<işletme>.<alan adı>`, Aşama 4).

Sistem analizi, onaylanan kararlar ve yol haritası proje dokümanlarındadır. Bu depo aşama aşama geliştirilir; her aşama bir Pull Request ile incelenir.

## Klasör yapısı

```
app/Modules/
  Platform/            Master veritabanı: işletmeler, kimlik, abonelik, destek, denetim
    Enums/             Durum alanlarının PHP enum karşılıkları
    Models/            Master modelleri (hepsi 'master' bağlantısını kullanır)
    Support/           Numara sayacı, denetim günlüğü, 2FA, admin giriş durumu
    Http/              Süper admin controller ve middleware'leri
    Console/           platform:create-admin komutu
database/migrations/   Master migration'ları (işletme migration'ları Aşama 2'de database/migrations/tenant altına)
routes/admin.php       Süper admin rotaları (admin alt alan adı)
config/platform.php    Alan adı, ayrılmış alt alan adları, admin giriş kuralları
docker/                Yerel geliştirme için PHP ve Nginx ayarları
```

## Yerel kurulum

Gereken: Docker ve Docker Compose.

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
npm install && npm run build
```

`/etc/hosts` dosyasına şunu ekleyin:

```
127.0.0.1 otoservispro.test admin.otoservispro.test
```

İlk süper admin hesabı (şifre sorulur, kodda veya komut geçmişinde yer almaz):

```bash
docker compose exec app php artisan platform:create-admin info@ornek.com --name="Ad Soyad"
```

Panel: http://admin.otoservispro.test/login. İlk girişte iki adımlı doğrulama kurulumu zorunludur.

## Testler

Testler gerçek bir MySQL veritabanında çalışır (`oto_servis_master_test`).

```bash
docker compose exec mysql mysql -uroot -proot -e "CREATE DATABASE oto_servis_master_test CHARACTER SET utf8mb4 COLLATE utf8mb4_tr_0900_ai_ci"
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint --test
```

GitHub Actions her Pull Request'te kod standardını, migration kurulum/geri alma döngüsünü ve testleri çalıştırır.

## Temel kurallar

- Tutarlar `DECIMAL`, zamanlar UTC ve `DATETIME`; float kullanılmaz.
- Durum alanları `VARCHAR` + PHP enum; MySQL `ENUM` kullanılmaz.
- Parola, 2FA sırrı, veritabanı ve ödeme anahtarları şifreli alanlarda tutulur.
- İşletme, abonelik, ödeme ve fatura kayıtları silinmez; denetim günlüğü yalnızca eklenebilir (veritabanı tetikleyicisiyle korunur).
- Master modelleri `master`, işletme modelleri `tenant` bağlantısını açıkça kullanır.
