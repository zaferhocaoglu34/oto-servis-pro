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
  Tenancy/             İşletme bağlamı: 'tenant' bağlantısı, dosya diski, kuyruk, migration komutları
    TenantContext.php  Bağlamı kurar/kapatır; bağlam yoksa 'tenant' bağlantısı hata verir
    Models/            TenantModel (işletme modellerinin tabanı)
    Support/           TenantMigrator (işletme şemasını kurar, sürümü master'a yazar)
    Queue/             Kuyruk işlerine işletme kimliğini taşır
    Console/           tenant:migrate, tenant:reset, tenant:backfill-suppliers, tenant:reconcile
    Http/Middleware/   IdentifyTenant: alt alan adından işletmeyi bulur, durum kapısı, bağlamı istek sonunda kapatır
    Support/           TenantResolver (alt alan adı → işletme, 60 sn önbellek), TenantCache (işletme önekli önbellek)
  Core/                İşletme çekirdeği: şube, personel, rol/izin, ayar, sayaç, günlük, belge
    Http/Controllers/  Personel, rol, şube ve ayar ekranları (Aşama 4)
    Support/           StaffService (davet/güncelleme/pasifleştirme), ActivityLogger, TenantSettings,
                       DocumentNumbers (M-000001 gibi belge numaraları), Money (TL gösterimi)
    Exceptions/        BusinessRuleViolation (iş kuralı ihlali → form hatası)
  Customer/            Müşteri kartı (Aşama 5): bireysel/kurumsal, KVKK anonimleştirme, arama
    Support/           CustomerService, CustomerSearch, PhoneNumber (E.164), NationalId (TCKN/VKN, hash)
    Http/              Müşteri ekranları ve form doğrulaması (CustomerInput)
  Vehicle/             Araç kartı (Aşama 5): plaka, şasi, km geçmişi, sahiplik devri, marka/model tanımları
    Support/           VehicleService, VehicleSearch, VehicleCatalog, PlateNumber
    Http/              Araç ve marka/model ekranları
  Service/             Servis kabul ve takip (Aşama 6): servis kaydı, durum makinesi, satırlar, müşteri onayı, işçilik tanımları
    Enums/             ServiceStatus (geçiş tablosu), LineType, LineStatus, ApprovalStatus, ApprovalChannel, ServicePriority
    Models/            ServiceOrder, ServiceOrderItem, ServiceOrderStatusHistory, ServiceInspection, ServiceApproval, ServiceTrackingLink, LaborCategory, LaborDefinition
    Support/           ServiceIntake (kabul), ServiceStateMachine (geçişler), ServiceLines, ServiceApprovals, ServiceSearch,
                       ServicePermissions, ServiceHistory, LaborCatalog, LinePricing ve ServicePricing (fiyat, KDV, indirim),
                       ServiceClosing (kapanış, borçla teslim), ServiceRevisions (teslim sonrası revizyon),
                       ServiceTracking (müşteri bağlantısı), TrackingPage (müşterinin görebileceği alanlar), ServiceReceipt (PDF)
    Events/            ServiceStatusChanged (commit sonrası; WhatsApp bildirimi Aşama 12'de bağlanacak)
    Http/Controllers/  Servis, satır, onay, dosya, işçilik ve müşteri takip ekranları
  Appointment/         Randevular (Aşama 6): gün/hafta takvimi, servise dönüştürme
  Inventory/           Parça ve stok (Aşama 7): ürün kartı, depolar, tedarikçi, alış faturası, transfer, sayım
    Enums/             MovementType (hareket türleri), PurchaseStatus, StockCountStatus
    Models/            Product, ProductStock, StockMovement, Warehouse, Supplier, PurchaseInvoice(+Item), StockTransfer(+Item), StockCount(+Item)
    Support/           StockLedger (stok ve ortalama maliyeti değiştiren tek yer), ProductService, WarehouseService,
                       SupplierService, PurchaseService, TransferService, StockCountService, StockAdjustments,
                       ServiceStock (servis modülünün stok kapısı), ProductSearch, Quantity
    Http/Controllers/  Ürün, depo, tedarikçi, alış, transfer, sayım ve hareket ekranları
  Accounting/          Cari ve kasa (Aşama 8): müşteri/tedarikçi carisi, tahsilat, iade, ödeme, kasa/banka/POS, mutabakat
    Enums/             TransactionType, CashMovementType, CashAccountType, PaymentMethod, PaymentDirection, PaymentStatus
    Models/            CurrentAccount, AccountTransaction, CashAccount, CashMovement, Payment
    Support/           AccountLedger ve CashLedger (bakiyeyi değiştiren tek yerler), PaymentService, CashAccountService,
                       ManualEntries, AccountStatement, ServicePostings ve SupplierPostings (diğer modüllerin cari kapısı),
                       Reconciliation (gece mutabakatı), CurrentAccountService (hesap açılışı)
    Http/Controllers/  Cari, tahsilat/ödeme ve kasa ekranları
  Panel/               İşletme paneli (Aşama 4): giriş, parola sıfırlama, 2FA, profil, menü, şube seçimi
    Http/Middleware/   AuthenticatePanelUser (panel.auth), RequirePermission (izin:...)
    Support/           PanelAccess (kim girebilir), PanelSession, PanelLoginState (kilit, 2FA bekleme), PanelMenu
  Reporting/           Raporlar ve genel bakış (Aşama 10): yalnız okur, tablo eklemez
    Reports/           Yedi rapor; her biri ReportResult döner
    Support/           Dönem, süzgeç, ciro hesabı, borç yaşı, genel bakış rakamları
    Export/            Excel (openspout) ve PDF (dompdf)
  Provisioning/        İşletme kurulum otomasyonu (Aşama 3)
    TenantProvisioner.php  9 adımlı kurulum hattı (start / run / resume / markFailed)
    Jobs/              ProvisionTenantJob (yeniden denemeli kuyruk işi)
    Support/           Veritabanı oluşturucu, sunucu seçici, kurulum kilidi, sahip daveti, kayıt servisi, Turnstile
    Http/              Süper admin işletme ekranları, self-service kayıt, davet kabul sayfası
    Mail/              Hazır/davet, doğrulama kodu ve kurulum hatası e-postaları
    Console/           platform:add-database-server, platform:expire-registrations
database/migrations/        Master migration'ları
database/migrations/tenant/ İşletme veritabanı migration'ları (47 tablo)
database/seeders/Tenant/    Yeni işletmenin başlangıç verileri (roller, izinler, ayarlar, birimler, şube, depo, kasa, markalar)
routes/admin.php       Süper admin rotaları (admin alt alan adı)
routes/web.php         Ana alan adı (self-service kayıt) ve işletme alt alan adı (davet, panel) rotaları
tests/Isolation/       Tenant izolasyon test seti (CI'da ayrı, zorunlu adım)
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

İşletme veritabanlarını barındıracak MySQL sunucusunu ekleyin (kurulum hesabının parolası sorulur ve bağlantı denenir):

```bash
docker compose exec app php artisan platform:add-database-server db-01 --host=mysql --username=root
```

Kurulum ve e-postalar kuyrukta çalışır: `php artisan queue:work` ve zamanlanmış görevler için `php artisan schedule:work` çalışıyor olmalıdır. Geliştirmede e-postalar Mailpit'te görünür.

## Testler

Testler gerçek bir MySQL veritabanında çalışır (`oto_servis_master_test`).

```bash
docker compose exec mysql mysql -uroot -proot -e "CREATE DATABASE oto_servis_master_test CHARACTER SET utf8mb4 COLLATE utf8mb4_tr_0900_ai_ci"
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint --test
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G
```

İşletme testleri her test için geçici `servis_test_*` veritabanları ve kısıtlı MySQL kullanıcıları açar ve test bitince siler; bu yüzden test veritabanı kullanıcısının `CREATE DATABASE` ve `CREATE USER` yetkisi olmalıdır. Kurulum testleri gerçek kurulum hattını `tservis_NNNNNN` / `tts_NNNNNN` önekiyle çalıştırır (phpunit.xml); geliştirmedeki `servis_*` veritabanlarına dokunmaz.

GitHub Actions her Pull Request'te kod standardını, statik analizi, migration kurulum/geri alma döngüsünü, **izolasyon test setini** (`php artisan test --testsuite=Isolation`, ayrı adım) ve diğer testleri çalıştırır. İzolasyon setinde tek bir başarısızlık işi kırmızıya çevirir; sürüm çıkmaz.

## İşletme veritabanı

Her işletmenin veritabanına iki ayrı MySQL hesabıyla bağlanılır:

- **Uygulama hesabı** (işletmeye özel): yalnızca kendi veritabanında `SELECT, INSERT, UPDATE, DELETE`. Tablo silemez, defter tetikleyicilerini kaldıramaz, başka işletmenin veritabanını göremez.
- **Kurulum hesabı** (sunucu başına, `database_servers`): yalnızca migration çalıştırırken kullanılır.

```bash
php artisan tenant:migrate T000001 T000002   # bekleyen işletme migration'larını uygular
php artisan tenant:reset T000001             # tüm tabloları geri alır (canlıda çalışmaz)
```

```bash
php artisan tenant:migrate --all --chunk=50  # aktif/askıda/iptal tüm işletmeler; hatalıları sonda listeler
```

## İşletme kurulumu (Aşama 3)

İşletme iki yoldan açılır: Süper Admin panelindeki **İşletmeler → Yeni işletme** formu ya da ana alan adındaki self-service kayıt (`/kayit`, varsayılan kapalı, `REGISTRATION_ENABLED=true` ile açılır; e-posta kodu ve Cloudflare Turnstile ile korunur).

Kurulum 9 adımdır ve her adımın durumu `tenant_provisioning_steps` tablosunda tutulur:

1. İşletme kaydı · 2. Kimlik ve veritabanı adı · 3. Veritabanı ve kullanıcı · 4. Şifreli bağlantı bilgisi · 5. Migration · 6. İlk yönetici · 7. Varsayılan veriler · 8. Deneme aboneliği · 9. Aktifleştirme ve hoş geldin e-postası

- 1–2 tek transaction'da çalışır; 3–9 kuyrukta, işletme bazında MySQL kilidi altında çalışır.
- Her adım tekrar çalıştırılabilir: kesilen kurulum kaldığı adımdan devam eder, kayıt tekrarlanmaz.
- Hata olursa 1, 5 ve 15 dakika sonra otomatik yeniden denenir; denemeler biterse işletme "kurulum hatalı" olur ve süper adminlere e-posta gider. Panelde **Kaldığı yerden devam et** düğmesi vardır.
- İşletme sahibi parolasını e-postadaki tek kullanımlık, 48 saat geçerli bağlantıyla kendisi belirler; süper admin parolayı görmez.

## İşletme paneli (Aşama 4)

Her işletmenin paneli kendi adresindedir: `https://<alt-alan>.<alan adı>/giris`. Bir oturum yalnızca açıldığı işletmede geçerlidir; başka işletmenin adresine giden oturum kapatılır ve olay denetim günlüğüne yazılır.

- **Giriş kuralları:** 5 hatalı denemede hesap 15 dakika kilitlenir; IP başına dakikada 10 deneme. 2FA isteğe bağlıdır, işletme sahibi **Yönetim → Ayarlar**'dan zorunlu yapabilir. Oturum 120 dakika hareketsizlikte kapanır; "Beni hatırla" 14 gün.
- **İşletme durumu:** askıda/iptal işletmede yalnız sahip salt okunur girer; kurulmakta olan işletme "hazırlanıyor" sayfası, silinmiş/bilinmeyen adres 404 döner.
- **Yetki:** her ekran `izin:<izin>` ile korunur; menü yalnız izinli bağlantıları gösterir. Hazır roller değiştirilemez, işletme kendi rollerini (`ozel_*`) oluşturur. Sahip rolü atanamaz.
- **Paket limitleri:** personel daveti `users.max`, şube ekleme `branches.max` ile sınırlıdır (davetli + aktif üyelikler sayılır).
- **İşlem günlüğü:** giriş, yetkisiz erişim, personel/rol/şube/ayar değişiklikleri işletmenin `activity_log` tablosuna yazılır; parola ve token yazılmaz.

## Müşteri ve araç (Aşama 5)

- **Müşteri:** bireyselde ad, soyad ve telefon; kurumsalda ünvan ve telefon zorunludur. TCKN/VKN isteğe bağlıdır, şifreli saklanır ve aramada hash ile eşleşir. Aynı telefonla ikinci kayıt uyarıdan sonra açılabilir. Her müşteriyle aynı transaction'da bir cari hesap (C-000001) açılır.
- **Silme ve KVKK:** aracı ya da cari hareketi olmayan müşteri silinir (geri alınabilir yumuşak silme). Diğerleri `musteri.sil` izniyle anonimleştirilir: kişisel veriler silinir, müşteri no, cari ve araç geçmişi kalır; geri alınamaz.
- **Araç:** plaka büyük harfe ve boşluksuz biçime çevrilir, Türkiye plaka kuralı denetlenir ("Yabancı/özel plaka" kutusu kuralı atlar). Aynı plaka işletmede bir kez kayıtlıdır; veritabanındaki benzersiz sütun paralel kayıtta da ikinciyi engeller. Km düşüşü onay ister ve geçmişte işaretlenir. Sahiplik devri geçmişte tutulur.
- **Marka/model:** markalar platformdan gelir, işletme kendi markasını ekleyebilir; modeller işletmede ilk kullanımda oluşur.
- **Genel arama:** üst çubuktan plaka, şasi no öneki, ad/soyad/ünvan öneki, telefonun tamamı ya da son haneleri, müşteri no (`m12` → M-000012) ve TCKN ile arar. Sorgular indeks kullanır (10.000 müşterilik testte doğrulanır).

## Servis kabul ve takip (Aşama 6)

- **Kabul:** plaka aranır; kayıtlı araç, kayıtlı müşteriye yeni araç ya da yeni müşteri + yeni araç tek ekranda ve tek transaction'da açılır. Giriş km'si araç km geçmişine servis kaynağıyla yazılır; düşük km onay ister. Aracın açık servisi varsa uyarı ve onay kutusu çıkar.
- **Ön kontrol:** 14 bölgeli araç krokisinde 4 hasar türü, yakıt seviyesi (0–8), bırakılan eşyalar ve tablette parmakla müşteri imzası. İmza ayarla (`servis.imza_zorunlu`) zorunlu yapılabilir.
- **Takip no:** `S2026-000001` biçiminde, her yıl yeniden başlar; sayaç satırı iş transaction'ından önce hazırlanır, paralel kabulde numaralar boşluksuz ve tekildir.
- **Durumlar:** Araç kabul → Arıza tespit → Müşteri onayı → İşlemde → Parça bekleniyor → Kalite kontrol → Teslime hazır → Teslim edildi (+ İptal). Ara adımlar atlanabilir; izinli geri adımlar: İşlemde → Müşteri onayı, Kalite kontrol → İşlemde, Teslime hazır → İşlemde. Her geçiş geçmişe ve işlem günlüğüne yazılır; aynı anda yapılan iki değişiklikten yalnız biri kazanır (`lock_version`).
- **Satırlar:** işçilik, parça ve dış hizmet satırları fiyatsız taslak olarak eklenir, müşteri onayıyla ya da doğrudan "İşlemde"ye geçişte kesinleşir. Taslak satır varken servis "Teslime hazır" olmaz. Teknisyen satır bazında atanır.
- **Yetki:** teknisyen yalnız bir satırına atandığı servisi görür ve atölye durumlarına (tespit, işlemde, parça, kalite) geçirir; şubeye bağlı personel yalnız kendi şubelerinin servis ve randevularını görür, sahip ve yönetici hepsini.
- **Dosyalar:** JPEG, PNG, WebP ve PDF; tür dosya içeriğinden anlaşılır. Dosya başına 15 MB, servis başına 40 dosya. Fotoğraflar uzun kenarı 2000 px olacak şekilde küçültülüp EXIF'siz JPEG'e çevrilir. Dosyalar işletmenin kendi diskindedir ve yalnız 5 dakikalık imzalı bağlantıyla, servisi görebilen personele açılır.
- **Randevu:** kayıtlı araç ya da iletişim bilgisiyle alınır, gün ve hafta görünümünde listelenir, tek tıkla servise dönüşür. Kapasite sınırı yoktur.
- **Ücret:** fiyat, cari borç ve ödeme için aşağıdaki "Ücretlendirme ve cari" bölümüne bakın.

## Parça ve stok (Aşama 7)

- **Hareket defteri:** stok miktarı `stock_movements` defterinden türetilir; `product_stocks` depo bazında önbellektir ve yalnız `StockLedger` yazar. Hareketler değiştirilemez ve silinemez (veritabanı tetikleyicisi); düzeltme ters kayıtla yapılır. Testler her adımda bakiye = defter toplamı olduğunu doğrular.
- **Maliyet:** ağırlıklı ortalama, ürün bazında (tüm depolar). Açılış, alış ve servis iadesi ortalamayı yeniden hesaplatır; çıkış, transfer, sayım farkı ve elle düzeltme güncel ortalamayla yazılır. Alış birim maliyeti indirim sonrası KDV hariç satır tutarı / miktardır. Hesaplar bcmath ile (`Core/Support/Decimal`), kayan nokta kullanılmadan yapılır.
- **Alış faturası:** taslak düzenlenir, kesinleşince stoka girer; kesinleşmiş fatura yalnız iptal edilir ve alış maliyetiyle ters kayıt yazılır. Kesinleşen faturanın genel toplamı tedarikçi carisine borcumuz olarak yazılır (Aşama 8).
- **Servis:** parça satırı ürün kartına bağlanır (stok kodu, ad, OEM veya barkod okuyucu). Stok satır onaylanınca (müşteri onayı ya da doğrudan "İşlemde") servisin şubesinin varsayılan deposundan düşer; çıkış maliyeti satıra yazılır. Onaylı satır veya servis iptal edilince parça aynı maliyetle depoya döner. Kilit sırası: servis → ürünler (id artan) → depo bakiyeleri.
- **Eksi stok:** `stok.negatif_stok_izni` kapalıyken (varsayılan) eksik parçalı satır onaylanmaz; mesaj hangi parçanın hangi depoda ne kadar eksik olduğunu söyler. Açıkken stok eksiye düşer ve kritik stok ekranında işaretlenir. Ayar, Ayarlar ekranındadır.
- **Depo ve transfer:** her şubenin bir varsayılan deposu vardır, ek depo tanımlanabilir. Transfer (`TR2026-0001`) çıkış ve giriş hareketini tek transaction'da yazar. Paralel süreç testi ters sırada ürün içeren transferlerde kilitlenme olmadığını doğrular.
- **Sayım:** depo bazında (`SY2026-0001`); servis ve alış sayım sırasında durmaz. Tamamlamada fark, o anki bakiyeye göre "sayım farkı" hareketi olarak yazılır; boş bırakılan ürün değişmez.
- **Yetki:** `stok.goruntule` liste, kart, hareketler, depolar ve kritik stok; `stok.yonet` kart, depo, tedarikçi, transfer; alışlar ayrıca `maliyet.goruntule`; `stok.sayim` sayım ve elle düzeltme. Alış fiyatı ve maliyetler yalnız `maliyet.goruntule` ile görünür ve yazılır; teknisyen yalnız miktarı görür.
- **Sonraya kalanlar:** Excel/CSV içe aktarma ve kritik stok bildirimi.

## Temel kurallar

- Tutarlar `DECIMAL`, zamanlar UTC ve `DATETIME`; float kullanılmaz.
- Durum alanları `VARCHAR` + PHP enum; MySQL `ENUM` kullanılmaz.
- Parola, 2FA sırrı, veritabanı ve ödeme anahtarları şifreli alanlarda tutulur.
- İşletme, abonelik, ödeme ve fatura kayıtları silinmez; denetim günlüğü yalnızca eklenebilir (veritabanı tetikleyicisiyle korunur).
- Master modelleri `master`, işletme modelleri `tenant` bağlantısını açıkça kullanır.

## Ücretlendirme ve cari (Aşama 8)

- **Satır fiyatı:** birim fiyat ve KDV ürün veya işçilik kartından gelir, danışman değiştirebilir. İndirim her zaman KDV dahil tutardan düşülür, sonra KDV ayrılır; satır bazında kuruşa yuvarlanır. Genel indirim satırlara oranlı dağıtılır, artan kuruş en büyük satıra yazılır. Danışmanın toplam indirimi `servis.indirim_siniri` ayarını (varsayılan %10) aşamaz; kart fiyatının altına inmek de indirim sayılır.
- **Kapanış:** "Teslime hazır" tutarı kilitler ve müşteriye genel toplam kadar tek borç yazar. Teslimden önce gerekçeyle geri alınır (ters kayıt); teslimden sonra yalnız `servis.revize` yetkisiyle revizyon açılır, toplam değiştiyse eski borç ters kayıtla kapanır ve yenisi yazılır.
- **Teslim:** servis ödenmişse veya müşterinin borcu yoksa serbesttir. Borç kalıyorsa `servis.acik_bakiyeli_teslim`, borç risk limitini aşıyorsa `cari.odeme` ister. Tahsilat teslim formunda aynı transaction'da alınabilir.
- **Defterler:** cari ve kasa bakiyesi `account_transactions` ve `cash_movements` defterlerinden türetilir; yalnız `AccountLedger` ve `CashLedger` yazar, hareketler silinmez. Artı cari bakiye hesap sahibinin işletmeye borcudur. Kilit sırası: servis → ürün → depo bakiyesi → cari hesap → kasa.
- **Tahsilat ve ödeme:** `T2026-000001` numarası alır; form anahtarı aynı formun iki kez kaydedilmesini önler. Nakit kasaya, kart POS'a, havale bankaya yazılır. Yanlış kayıt gerekçeyle iptal edilir. Nakit kasa eksiye düşemez (yanlış tahsilatın iptali hariç). İade en çok müşterinin alacağı kadardır.
- **Nakit uyarısı:** aynı hesapla aynı gün yapılan nakit işlem `DAILY_CASH_LIMIT` (varsayılan 30000 TL) üstüne çıkarsa uyarı gösterilir, kayıt engellenmez.
- **Mutabakat:** her gece 03:30'da (İstanbul) `tenant:reconcile --all` stok, cari, kasa ve servis toplamlarını hareketlerle karşılaştırır. Fark bulunursa düzeltmez; genel bakışta uyarı gösterir, günlüğe yazar ve komut hata koduyla biter. Zamanlayıcının (`php artisan schedule:run`, dakikada bir) çalışması gerekir.
- **KVKK:** cari bakiyesi sıfır olmayan müşteri anonimleştirilemez.

Bu sürüme geçerken bir kez, sırayla:

```bash
php artisan tenant:migrate --all
php artisan tenant:backfill-suppliers --all   # tedarikçi carilerini açar, kesinleşmiş alışları borç yazar; tekrar çalıştırılabilir
```

Fiyatlandırmadan önce "Teslime hazır" yapılmış servisler teslimden önce fiyatlandırılıp **Servisi kapat** ile kapatılmalıdır; teslim edilmiş eski servislere borç yazılmaz.

## Müşteri takip sayfası ve servis fişi (Aşama 9)

- **Bağlantı:** her servis kabulünde `firma.alanadi/takip/{40 karakterlik kod}` oluşur. Kod şifreli saklanır, arama SHA-256 özetiyle yapılır; işlem günlüğüne ve web sunucusu günlüğüne yazılmaz. Servis açıkken geçerlidir, teslim veya iptalden 30 gün sonra kapanır. Danışman yenileyebilir veya kapatabilir; kapatılan kod bir daha açılmaz.
- **Görünen bilgiler:** yalnız `TrackingPage` dizisindekiler. Yeni bir alan müşteriye ancak oraya eklenirse görünür. Müşteri adı, telefon, şasi no, şikayet, tespit, iç not, teknisyen ve iptal gerekçesi gösterilmez.
- **Güvenlik:** oturum, çerez ve betik yoktur. Yanlış, kapatılmış, süresi dolmuş ve başka işletmeye ait kod aynı yanıtı alır. Sınırlar: IP başına dakikada 60 açılış ve 10 geçersiz kod, bağlantı başına dakikada 5 PDF.
- **Servis fişi (PDF):** kapanmış ve revizyonda olmayan servis için istendiği anda üretilir, saklanmaz. Takip sayfasından inen fişte müşteri adı ve numarası yoktur.
- **Ayarlar:** `takip.acik` ve `takip.tutar_goster`, ikisi de varsayılan açık. İşletme askıda veya iptalse sayfa yalnız şube iletişim bilgisini gösterir.
- **Sunucu:** `/takip/` için günlük kapalı olmalıdır (örnek: `docker/nginx/default.conf`). Önünde başka bir vekil sunucu veya CDN varsa orada da aynı ayar yapılmalıdır. `storage/fonts` yazılabilir olmalıdır.

Bu sürüme geçerken `composer install` ve `php artisan tenant:migrate --all` çalıştırılır. Önceden açılmış servislerde bağlantı, servis ekranındaki **Bağlantı oluştur** düğmesiyle açılır.

## Raporlar ve genel bakış (Aşama 10)

| Rapor | Gereken izinler (hepsi) |
|---|---|
| Servis | `rapor.servis` |
| Ciro ve kâr | `rapor.finans`; maliyet ve kâr için ayrıca `maliyet.goruntule` |
| Teknisyen | `rapor.servis`, `personel.yonet` |
| Tahsilat ve kasa | `rapor.finans` |
| Müşteri alacakları | `rapor.finans`; telefon için ayrıca `musteri.goruntule` |
| Tedarikçi borçları | `rapor.finans`, `maliyet.goruntule` |
| Stok | `rapor.stok`; değer için ayrıca `maliyet.goruntule` |

- **Ciro:** servisin kapandığı güne (`closed_at`) yazılır, ana rakam KDV hariçtir. Revizyon tutarı ilk kapanış gününde kalır. KDV dahil ciro, cari defterdeki geçerli servis borçlarına eşittir. Tek hesap yeri `RevenueFigures` sınıfıdır.
- **Brüt kâr:** KDV hariç satış − parça çıkış maliyeti. Maliyeti kayıtlı olmayan (boş veya sıfır) parça ve dış hizmet kâra katılmaz, ayrı gösterilir.
- **Borç yaşı:** servise bağlı tahsilat önce o servisi, kalanı en eski borcu kapatır. Yalnız raporda hesaplanır, deftere yazılmaz. Grupların toplamı cari bakiyesine eşittir.
- **Dönem ve şube:** günler Türkiye saatine göredir, en çok 1 yıl seçilir. Sahip ve yönetici bütün şubeleri, diğerleri yalnız kendi şubelerini görür. Alacak ve borç raporları işletme genelidir.
- **İndirme:** Excel bütün satırları, PDF en çok 1.000 satırı alır. Dosya sunucuda saklanmaz, her indirme günlüğe `report.exported` olarak yazılır. Excel'de metinler `StringCell` ile yazılır; "=" ile başlayan ad formül olarak çalışmaz.
- **Yeni rapor:** `Report` arayüzünü uygulayan sınıf `ReportCatalog` listesine eklenir; ekran, Excel ve PDF kendiliğinden gelir.

Bu sürüme geçerken `composer install`, `npm run build` ve `php artisan tenant:migrate --all` çalıştırılır (yalnız dizin ekler).
