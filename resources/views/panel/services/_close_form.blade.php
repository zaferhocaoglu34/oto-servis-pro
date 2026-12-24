{{-- Kapanış formu: ekranda görülen toplam gönderilir; bu arada tutar değişmişse sunucu reddeder. --}}
<form method="POST" action="{{ $action }}" class="card card-body mt-2 text-body" style="min-width: 320px; max-width: 420px" novalidate>
    @csrf
    @if ($to)<input type="hidden" name="to" value="{{ $to }}">@endif
    <input type="hidden" name="lock_version" value="{{ $order->lock_version }}">
    <input type="hidden" name="expected_total" value="{{ $order->grand_total }}">
    <div class="small mb-2">Müşterinin carisine <strong>{{ \App\Modules\Core\Support\Money::format((string) $order->grand_total) }}</strong> borç yazılır ve tutar kilitlenir.</div>
    @if ($order->items->contains(fn ($line) => $line->status !== \App\Modules\Service\Enums\LineStatus::Cancelled && \App\Modules\Core\Support\Decimal::isZero((string) $line->unit_price)) || $errors->has('confirm_zero_price') || $order->items->isEmpty())
        <div class="form-check mb-2">
            <input class="form-check-input @error('confirm_zero_price') is-invalid @enderror" type="checkbox" name="confirm_zero_price" value="1" id="confirm_zero_price">
            <label class="form-check-label small" for="confirm_zero_price">Fiyatı 0 olan işler ücretsiz, onaylıyorum</label>
            @error('confirm_zero_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @endif
    <button type="submit" class="btn btn-sm btn-success">{{ $button }}</button>
</form>
