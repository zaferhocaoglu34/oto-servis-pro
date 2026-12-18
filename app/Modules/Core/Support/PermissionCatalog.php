<?php

namespace App\Modules\Core\Support;

/**
 * İşletme izinleri ve varsayılan rollerin izin matrisi.
 * Matris, onaylı analiz dokümanındaki "Varsayılan yetki matrisi" tablosundan alınmıştır.
 * "Kısıtlı" yetkilerin sınırları (indirim yüzdesi, risk limiti, atanan servisler) ilgili
 * modül aşamasında iş kuralı olarak uygulanır.
 */
final class PermissionCatalog
{
    public const GUARD = 'web';

    public const OWNER_ROLE = 'isletme_sahibi';

    /** @return array<string, array{label: string, group: string}> */
    public static function permissions(): array
    {
        return [
            'musteri.goruntule' => ['label' => 'Müşterileri görüntüleme', 'group' => 'musteri'],
            'musteri.yonet' => ['label' => 'Müşteri ekleme ve düzenleme', 'group' => 'musteri'],
            'musteri.sil' => ['label' => 'Müşteri silme', 'group' => 'musteri'],
            'arac.goruntule' => ['label' => 'Araçları görüntüleme', 'group' => 'arac'],
            'arac.yonet' => ['label' => 'Araç ekleme ve düzenleme', 'group' => 'arac'],
            'randevu.goruntule' => ['label' => 'Randevuları görüntüleme', 'group' => 'randevu'],
            'randevu.yonet' => ['label' => 'Randevu oluşturma ve düzenleme', 'group' => 'randevu'],
            'servis.goruntule' => ['label' => 'Servis kayıtlarını görüntüleme', 'group' => 'servis'],
            'servis.yonet' => ['label' => 'Servis kabul ve düzenleme', 'group' => 'servis'],
            'servis.atanan' => ['label' => 'Yalnızca atanan servislerde çalışma', 'group' => 'servis'],
            'servis.kapat' => ['label' => 'Servis kapatma', 'group' => 'servis'],
            'servis.revize' => ['label' => 'Kapalı servisi revize etme', 'group' => 'servis'],
            'servis.indirim' => ['label' => 'İndirim uygulama', 'group' => 'servis'],
            'servis.acik_bakiyeli_teslim' => ['label' => 'Açık bakiyeli teslim', 'group' => 'servis'],
            'maliyet.goruntule' => ['label' => 'Maliyet ve kâr görme', 'group' => 'stok'],
            'stok.goruntule' => ['label' => 'Stok görüntüleme', 'group' => 'stok'],
            'stok.yonet' => ['label' => 'Stok kartı ve alış', 'group' => 'stok'],
            'stok.sayim' => ['label' => 'Stok sayım ve düzeltme', 'group' => 'stok'],
            'cari.goruntule' => ['label' => 'Cari hesap ve ekstre görüntüleme', 'group' => 'cari'],
            'cari.tahsilat' => ['label' => 'Tahsilat alma', 'group' => 'cari'],
            'cari.odeme' => ['label' => 'Tedarikçiye ödeme, kasa ve banka işlemleri', 'group' => 'cari'],
            'rapor.servis' => ['label' => 'Servis raporları', 'group' => 'rapor'],
            'rapor.finans' => ['label' => 'Finans raporları', 'group' => 'rapor'],
            'rapor.stok' => ['label' => 'Stok raporları', 'group' => 'rapor'],
            'personel.yonet' => ['label' => 'Personel, rol ve şube yönetimi', 'group' => 'yonetim'],
            'ayar.yonet' => ['label' => 'İşletme ayarları', 'group' => 'yonetim'],
            'whatsapp.yonet' => ['label' => 'WhatsApp bağlantısı ve şablonları', 'group' => 'yonetim'],
            'abonelik.yonet' => ['label' => 'Abonelik ve platform faturaları', 'group' => 'yonetim'],
        ];
    }

    /** @return array<string, array{label: string, permissions: list<string>}> */
    public static function roles(): array
    {
        $all = array_keys(self::permissions());

        return [
            self::OWNER_ROLE => [
                'label' => 'İşletme sahibi',
                'permissions' => $all,
            ],
            'isletme_yoneticisi' => [
                'label' => 'İşletme yöneticisi',
                'permissions' => array_values(array_diff($all, ['whatsapp.yonet', 'abonelik.yonet', 'servis.atanan'])),
            ],
            'servis_danismani' => [
                'label' => 'Servis danışmanı',
                'permissions' => [
                    'musteri.goruntule', 'musteri.yonet', 'arac.goruntule', 'arac.yonet',
                    'randevu.goruntule', 'randevu.yonet',
                    'servis.goruntule', 'servis.yonet', 'servis.kapat', 'servis.indirim', 'servis.acik_bakiyeli_teslim',
                    'stok.goruntule', 'cari.goruntule', 'cari.tahsilat', 'rapor.servis',
                ],
            ],
            'teknisyen' => [
                'label' => 'Teknisyen',
                'permissions' => [
                    'musteri.goruntule', 'arac.goruntule', 'randevu.goruntule', 'servis.atanan', 'stok.goruntule',
                ],
            ],
            'muhasebe' => [
                'label' => 'Muhasebe',
                'permissions' => [
                    'musteri.goruntule', 'arac.goruntule', 'servis.goruntule', 'servis.acik_bakiyeli_teslim',
                    'maliyet.goruntule', 'stok.goruntule',
                    'cari.goruntule', 'cari.tahsilat', 'cari.odeme', 'rapor.finans',
                ],
            ],
            'depo' => [
                'label' => 'Depo',
                'permissions' => [
                    'servis.goruntule', 'maliyet.goruntule', 'stok.goruntule', 'stok.yonet', 'stok.sayim', 'rapor.stok',
                ],
            ],
        ];
    }
}
