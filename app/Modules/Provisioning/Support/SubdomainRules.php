<?php

namespace App\Modules\Provisioning\Support;

use Illuminate\Validation\Rule;

/**
 * İşletme alt alan adı kuralları: 3–30 karakter, küçük harf/rakam/tire, tireyle başlayıp
 * bitemez, ayrılmış kelimeler ve kullanımdaki adlar alınamaz.
 */
final class SubdomainRules
{
    public const PATTERN = '/^[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9])$/';

    /** @return list<mixed> */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'min:3',
            'max:30',
            'regex:'.self::PATTERN,
            'not_regex:/--/',
            Rule::notIn((array) config('platform.reserved_subdomains', [])),
            Rule::unique('master.tenants', 'subdomain'),
        ];
    }

    /** @return array<string, string> */
    public static function messages(string $field = 'subdomain'): array
    {
        return [
            "{$field}.regex" => 'Alt alan adı yalnızca küçük harf, rakam ve tire içerebilir; tireyle başlayıp bitemez.',
            "{$field}.not_regex" => 'Alt alan adında art arda iki tire kullanılamaz.',
            "{$field}.not_in" => 'Bu alt alan adı sistem tarafından ayrılmıştır.',
            "{$field}.unique" => 'Bu alt alan adı kullanımda.',
        ];
    }

    public static function normalize(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }
}
