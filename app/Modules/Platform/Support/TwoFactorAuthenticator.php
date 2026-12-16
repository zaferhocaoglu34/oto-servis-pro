<?php

namespace App\Modules\Platform\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Zaman tabanlı tek kullanımlık kod (TOTP) doğrulaması.
 * Aynı kod, geçerlilik penceresi içinde ikinci kez kullanılamaz (tekrar saldırısı koruması).
 */
class TwoFactorAuthenticator
{
    public function __construct(
        private readonly Google2FA $engine,
        private readonly Cache $cache,
    ) {}

    public function generateSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    public function qrCodeSvg(string $accountName, string $secret): string
    {
        $uri = $this->engine->getQRCodeUrl((string) config('platform.two_factor.issuer'), $accountName, $secret);

        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }

    /**
     * @param  string  $replayKey  Kodun sahibini tanımlayan anahtar (örn. "admin:5").
     */
    public function verify(string $secret, string $code, string $replayKey): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $cacheKey = 'two-factor:last-timestamp:'.$replayKey;

        // Eski zaman damgası her zaman verilir (yoksa 0); böylece kütüphane eşleşen zaman adımını döner
        // ve aynı veya daha eski adımdaki bir kod bir daha kabul edilmez.
        $matchedTimestamp = $this->engine->verifyKeyNewer(
            $secret,
            $code,
            (int) $this->cache->get($cacheKey, 0),
            (int) config('platform.two_factor.window', 1),
        );

        if (! is_int($matchedTimestamp)) {
            return false;
        }

        $this->cache->put($cacheKey, $matchedTimestamp, now()->addMinutes(5));

        return true;
    }

    /**
     * @return list<string>
     */
    public function generateRecoveryCodes(int $count): array
    {
        return collect(range(1, $count))
            ->map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)))
            ->all();
    }
}
