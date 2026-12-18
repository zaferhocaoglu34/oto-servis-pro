<x-mail::message>
# Merhaba {{ $name }},

{{ $inviterName }}, sizi **{{ $tenant->display_name }}** işletme paneline davet etti.

<x-mail::button :url="$invitationUrl">
Daveti kabul et
</x-mail::button>

Bağlantı {{ $ttlHours }} saat geçerlidir ve yalnızca bir kez kullanılabilir. Bu daveti beklemiyorsanız e-postayı yok sayabilirsiniz.

{{ config('app.name') }}
</x-mail::message>
