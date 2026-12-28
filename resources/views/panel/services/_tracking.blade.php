{{-- Müşteri takibi kutusu (Aşama 9); yalnız servis.yonet izniyle gelir. --}}
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between"><span>Müşteri takibi</span>
        @if ($tracking['state'] === 'open')<span class="badge text-bg-success">Bağlantı açık</span>
        @elseif ($tracking['state'] === 'revoked')<span class="badge text-bg-secondary">Kapatıldı</span>
        @elseif ($tracking['state'] === 'expired')<span class="badge text-bg-secondary">Süresi doldu</span>@endif
    </div>
    <div class="card-body small">
        @if ($tracking['state'] === 'open')
            @unless ($tracking['page_open'])
                <div class="alert alert-warning py-2">Takip sayfası ayarlardan kapalı; bağlantı yalnız şube iletişim bilgisini gösterir.</div>
            @endunless
            <label class="form-label" for="trackingUrl">Müşterinin bağlantısı</label>
            <div class="input-group input-group-sm mb-2">
                <input type="text" class="form-control" id="trackingUrl" value="{{ $tracking['url'] }}" readonly>
                <button type="button" class="btn btn-outline-primary" data-copy="#trackingUrl">Kopyala</button>
            </div>
            <div class="d-flex flex-wrap gap-2 mb-2">
                @if ($tracking['whatsapp'])<a href="{{ $tracking['whatsapp'] }}" class="btn btn-sm btn-success" target="_blank" rel="noopener noreferrer">WhatsApp'ta aç</a>@endif
                <a href="{{ route('panel.services.tracking.card', $order) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener">Takip kartı yazdır</a>
            </div>
            @if (! $tracking['whatsapp'])<div class="text-secondary mb-2">Müşterinin bildirim izni olmadığı için WhatsApp düğmesi gösterilmiyor.</div>@endif
            <div class="text-secondary mb-2">{{ $tracking['expires_at'] ? 'Bağlantı '.$tracking['expires_at']->timezone('Europe/Istanbul')->format('d.m.Y H:i').' tarihinde kapanır.' : 'Bağlantı teslimden '.\App\Modules\Service\Support\ServiceTracking::EXPIRES_AFTER_DAYS.' gün sonra kapanır.' }}</div>
            @unless ($panelRestricted)
                <details class="border-top pt-2">
                    <summary>Bağlantıyı yenile veya kapat</summary>
                    <p class="text-secondary mt-2 mb-2">Bağlantı yanlış kişiye gittiyse yenileyin veya kapatın. İki durumda da müşterideki eski bağlantı artık açılmaz.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('panel.services.tracking.renew', $order) }}">@csrf<button class="btn btn-sm btn-outline-primary">Yenile</button></form>
                        <form method="POST" action="{{ route('panel.services.tracking.destroy', $order) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Kapat</button></form>
                    </div>
                </details>
            @endunless
        @elseif ($tracking['state'] === 'expired')
            <div class="text-secondary">Servis kapanalı {{ \App\Modules\Service\Support\ServiceTracking::EXPIRES_AFTER_DAYS }} günden fazla olduğu için müşteri sayfası kapandı.</div>
        @elseif ($order->customer?->isAnonymized())
            <div class="text-secondary">Müşteri anonimleştirildiği için takip bağlantısı açılamaz.</div>
        @else
            <p class="text-secondary mb-2">{{ $tracking['state'] === 'revoked' ? 'Bağlantı kapatıldı. Yeniden açınca yeni bir bağlantı oluşur, eskisi çalışmaz.' : 'Bu servis için takip bağlantısı henüz yok.' }}</p>
            @unless ($panelRestricted)
                <form method="POST" action="{{ $tracking['state'] === 'revoked' ? route('panel.services.tracking.renew', $order) : route('panel.services.tracking.store', $order) }}">@csrf<button class="btn btn-sm btn-outline-primary">{{ $tracking['state'] === 'revoked' ? 'Yeniden aç' : 'Bağlantı oluştur' }}</button></form>
            @endunless
        @endif
    </div>
</div>
