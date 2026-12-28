@extends('layouts.panel')

@section('title', 'Ayarlar')

@section('content')
    <form method="POST" action="{{ route('panel.settings.update') }}" class="card" style="max-width: 720px">
        @csrf @method('PUT')
        <div class="card-header">Güvenlik ve giriş</div>
        <div class="card-body">
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" name="guvenlik_iki_adimli_zorunlu" value="1" id="require2fa" @checked($requireTwoFactor)>
                <label class="form-check-label" for="require2fa">Tüm personel için iki adımlı doğrulama zorunlu</label>
                <div class="form-text">Açılırsa doğrulamayı kurmamış personel bir sonraki girişinde kurmadan panele devam edemez.</div>
            </div>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" name="personel_teknisyen_girisi" value="1" id="technicianLogin" @checked($technicianLogin)>
                <label class="form-check-label" for="technicianLogin">Teknisyenler panele giriş yapabilir</label>
            </div>
        </div>
        <div class="card-header border-top">Servis kabulü</div>
        <div class="card-body">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" name="servis_imza_zorunlu" value="1" id="signatureRequired" @checked($signatureRequired)>
                <label class="form-check-label" for="signatureRequired">Servis kabulünde müşteri imzası zorunlu</label>
                <div class="form-text">Kapalıyken imza isteğe bağlıdır; tablette parmakla atılır.</div>
            </div>
        </div>
        <div class="card-header border-top">Servis fiyatlandırma</div>
        <div class="card-body">
            <label class="form-label" for="discountLimit">Danışman indirim sınırı (%)</label>
            <input id="discountLimit" name="servis_indirim_siniri" value="{{ old('servis_indirim_siniri', \App\Modules\Core\Support\Decimal::forInput($discountLimit)) }}" class="form-control @error('servis_indirim_siniri') is-invalid @enderror" style="max-width: 120px" inputmode="decimal">
            @error('servis_indirim_siniri')<div class="invalid-feedback">{{ $message }}</div>@enderror
            <div class="form-text">Satır indirimi, genel indirim ve kart fiyatının altındaki birim fiyat birlikte sayılır. Ayarları değiştirme yetkisi olanlar bu sınıra bağlı değildir.</div>
        </div>
        <div class="card-header border-top">Müşteri takip sayfası</div>
        <div class="card-body">
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" name="takip_acik" value="1" id="trackingEnabled" @checked($trackingEnabled)>
                <label class="form-check-label" for="trackingEnabled">Müşteriler aracının durumunu takip bağlantısından görebilir</label>
                <div class="form-text">Kapalıyken bağlantı yalnız şube iletişim bilgisini gösterir.</div>
            </div>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" name="takip_tutar_goster" value="1" id="trackingShowsAmounts" @checked($trackingShowsAmounts)>
                <label class="form-check-label" for="trackingShowsAmounts">Takip sayfasında tutarlar görünür</label>
                <div class="form-text">Kapalıyken müşteri tutar görmez ve servis fişini takip sayfasından indiremez.</div>
            </div>
            @if ($branchesWithoutPhone->isNotEmpty())
                <div class="alert alert-warning small mt-3 mb-0">Telefonu girilmemiş şube: {{ $branchesWithoutPhone->implode(', ') }}. Bu şubelerin takip sayfasında "Servisi ara" düğmesi çıkmaz.</div>
            @endif
        </div>
        <div class="card-header border-top">Stok</div>
        <div class="card-body">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" name="stok_negatif_stok_izni" value="1" id="negativeStock" @checked($negativeStock)>
                <label class="form-check-label" for="negativeStock">Stok eksiye düşebilir</label>
                <div class="form-text">Kapalıyken (önerilen) depoda yeterli parça yoksa servis satırı onaylanmaz, transfer ve çıkış yapılmaz. Açıkken stok eksiye düşer ve kritik stok ekranında işaretlenir.</div>
            </div>
        </div>
        <div class="card-footer text-end"><button type="submit" class="btn btn-primary">Kaydet</button></div>
    </form>
@endsection
