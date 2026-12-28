@if ($contact['tel'])
    <a href="tel:{{ $contact['tel'] }}" class="btn btn-lg btn-outline-primary w-100">Servisi ara</a>
@endif
@if ($contact['address'] || $contact['phone'])
    <address class="small text-secondary text-center mt-3 mb-0">
        @if ($contact['address']){{ $contact['address'] }}@endif
        @if ($contact['phone'])<div>{{ $contact['phone'] }}</div>@endif
    </address>
@endif
