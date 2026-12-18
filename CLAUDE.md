# OTO SERVİS PRO – geliştirme kuralları

Bu depo, oto servis işletmelerine abonelikle sunulan çok kiracılı bir SaaS ürünüdür. Kod üretim kalitesinde yazılır.

## Çalışma kuralları (proje sahibinin talimatları)

- Aşamalar sırayla ilerler; bir aşama test edilip onaylanmadan sonrakine geçilmez. Her aşama ayrı bir Pull Request'tir.
- Mevcut çalışan kod izinsiz değiştirilmez. Kritik kararlar varsayımla verilmez; eksik gereksinim proje sahibine sorulur.
- Her aşamada oluşan dosya yapısı ve yapılan değişiklikler PR açıklamasında anlatılır.
- Arayüz metinleri, yorumlar ve PR açıklamaları Türkçe yazılır.

## Mimari kuralları

- İşletme başına ayrı veritabanı + merkezi `master` veritabanı. Master modelleri `MasterModel`'den türer ve `master` bağlantısını kullanır; işletme modelleri `tenant` bağlantısını açıkça kullanır. `tenant` bağlantısı tenant bağlamı kurulmadan kullanılırsa hata vermelidir.
- Kod `app/Modules/<Modül>` altında; modüller birbirinin tablosuna doğrudan yazmaz, servis sınıflarını çağırır.
- Para `DECIMAL`, miktar `DECIMAL(12,3)`; float yasak. Zaman UTC `DATETIME`. Durumlar `VARCHAR` + PHP enum.
- Stok ve cari bakiyesi hareket defterinden türetilir; hareketler silinmez, ters kayıtla düzeltilir. Bir iş olayının tüm kayıtları tek transaction'da, sabit kilit sırasıyla yazılır. Yan etkiler (WhatsApp vb.) commit sonrası kuyruğa atılır.
- Hassas alanlar `encrypted` cast ile saklanır ve `$hidden` listesindedir. Denetim günlüğüne parola/token yazılmaz.

## Test

- Testler MySQL üzerinde çalışır (`php artisan test`), kod standardı `vendor/bin/pint --test`, statik analiz `vendor/bin/phpstan analyse` (seviye 5).
- İşletme migration'ları `database/migrations/tenant` altındadır ve `$connection = 'tenant'` tanımlar. İşletme verisine yalnızca `TenantContext` ile kurulan bağlamda erişilir; uygulama hesabının şema yetkisi yoktur.
- Eşzamanlılık gerektiren davranışlar (numara sayacı, stok, cari) paralel süreçlerle test edilir.
- Kurulum testleri (`tests/Feature/Provisioning`) gerçek veritabanı ve kullanıcı açar; `tservis_`/`tts_` test önekini kullanır. Kurulum hattına eklenen her adım tekrar çalıştırılabilir olmalı ve kesinti testine (veri sağlayıcı) otomatik girer.
- Tenant izolasyonu `tests/Isolation` setiyle doğrulanır (CI'da ayrı, zorunlu adım); tek sızıntı sürümü durdurur. Yeni panel rotaları `panel.auth` altında olmalıdır; rota taraması bunları misafir ve yabancı oturumla otomatik dener.
- Panel ekranları `izin:<izin>` middleware'i ile korunur; işletme olayları `ActivityLogger` ile günlüğe yazılır.
