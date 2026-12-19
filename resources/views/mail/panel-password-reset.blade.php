<x-mail::message>
# Merhaba {{ $name }},

**{{ $tenant->display_name }}** paneli için parola sıfırlama talebi aldık.

<x-mail::button :url="$url">
Parolamı sıfırla
</x-mail::button>

Bağlantı {{ $expiresMinutes }} dakika geçerlidir. Bu talebi siz yapmadıysanız e-postayı yok sayabilirsiniz; parolanız değişmez.

{{ config('app.name') }}
</x-mail::message>
