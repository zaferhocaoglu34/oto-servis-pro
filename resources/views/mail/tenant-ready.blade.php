<x-mail::message>
# Hoş geldiniz, {{ $ownerName }}

**{{ $tenant->display_name }}** işletmeniz {{ config('app.name') }} üzerinde hazır. Ücretsiz deneme süreniz başladı.

@if ($invitationUrl)
Panelinize girebilmek için önce parolanızı oluşturun. Bu bağlantı {{ $invitationTtlHours }} saat geçerlidir ve yalnızca bir kez kullanılabilir.

<x-mail::button :url="$invitationUrl">
Parolamı oluştur
</x-mail::button>
@else
Mevcut {{ config('app.name') }} hesabınızın e-posta ve parolasıyla giriş yapabilirsiniz.
@endif

Panel adresiniz: {{ $panelUrl }}

Bu e-postayı siz talep etmediyseniz dikkate almayın; hesabınız parola oluşturulmadan kullanılamaz.

{{ config('app.name') }}
</x-mail::message>
