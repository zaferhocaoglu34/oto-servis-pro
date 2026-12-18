<?php

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\TenantContext;
use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * İşletmeye özel önbellek. Her anahtarın başına etkin işletmenin UUID'si eklenir; bağlam yoksa
 * hata verir. İşletme verisi önbelleğe yalnızca bu sınıfla yazılır, böylece iki işletmenin aynı
 * adlı anahtarları asla çakışmaz.
 */
class TenantCache
{
    public function __construct(
        private readonly Cache $cache,
        private readonly TenantContext $context,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->cache->get($this->key($key), $default);
    }

    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        return $this->cache->put($this->key($key), $value, $ttl);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $key, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback): mixed
    {
        return $this->cache->remember($this->key($key), $ttl, $callback);
    }

    public function forget(string $key): bool
    {
        return $this->cache->forget($this->key($key));
    }

    public function key(string $key): string
    {
        return 'tenant:'.$this->context->tenantOrFail()->uuid.':'.$key;
    }
}
