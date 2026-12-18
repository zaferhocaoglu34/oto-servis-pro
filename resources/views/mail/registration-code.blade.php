<x-mail::message>
# E-posta doğrulama

{{ config('app.name') }} kaydınızı tamamlamak için doğrulama kodunuz:

<x-mail::panel>
**{{ $code }}**
</x-mail::panel>

Kod {{ $ttlMinutes }} dakika geçerlidir. Bu kaydı siz başlatmadıysanız bu e-postayı dikkate almayın.

{{ config('app.name') }}
</x-mail::message>
