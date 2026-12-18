<?php

namespace App\Modules\Tenancy\Support;

use App\Modules\Platform\Models\Tenant;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Alt alan adından işletmeyi bulur.
 *
 * Sonuç kısa süre (60 sn) önbellekte tutulur; işletme kaydı değişince önbellek hemen silinir
 * (bkz. TenancyServiceProvider). Ayrılmış veya biçimsiz adlar veritabanına hiç sorulmaz.
 */
class TenantResolver
{
    private const TTL_SECONDS = 60;

    public function __construct(private readonly Cache $cache) {}

    public function resolve(string $subdomain): ?Tenant
    {
        $subdomain = mb_strtolower(trim($subdomain));

        if (! $this->isValid($subdomain)) {
            return null;
        }

        /** @var array<string, mixed>|false $attributes */
        $attributes = $this->cache->remember(
            $this->key($subdomain),
            self::TTL_SECONDS,
            fn () => Tenant::query()->where('subdomain', $subdomain)->first()?->getAttributes() ?? false,
        );

        if ($attributes === false) {
            return null;
        }

        return (new Tenant)->newFromBuilder($attributes, 'master');
    }

    public function forget(?string $subdomain): void
    {
        if ($subdomain !== null && $subdomain !== '') {
            $this->cache->forget($this->key(mb_strtolower($subdomain)));
        }
    }

    private function isValid(string $subdomain): bool
    {
        return preg_match('/^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])$/', $subdomain) === 1
            && ! in_array($subdomain, (array) config('platform.reserved_subdomains', []), true);
    }

    private function key(string $subdomain): string
    {
        return 'tenancy:resolve:'.$subdomain;
    }
}
