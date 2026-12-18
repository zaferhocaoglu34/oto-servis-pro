<x-mail::message>
# İşletme kurulumu başarısız

**{{ $tenant->code }} – {{ $tenant->display_name }}** işletmesinin kurulumu otomatik yeniden denemelere rağmen tamamlanamadı.

- Başarısız adım: {{ $stepLabel }}
- Hata: {{ $error }}

Sorunu giderdikten sonra işletme detayından "Kaldığı yerden devam et" ile kurulumu sürdürebilirsiniz.

<x-mail::button :url="$detailUrl">
İşletme detayını aç
</x-mail::button>
</x-mail::message>
