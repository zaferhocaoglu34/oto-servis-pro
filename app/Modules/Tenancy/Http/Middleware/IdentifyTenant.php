<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Tenancy\Support\TenantResolver;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * İsteğin alt alan adından işletmeyi bulur ve bağlamı kurar; istek bitince bağlamı kapatır.
 *
 * Bilinmeyen, ayrılmış veya verisi silinmiş adres 404 döner. Kurulumu bitmemiş işletmede
 * "hazırlanıyor" sayfası gösterilir. Rota bağlama (model binding) bu katmandan sonra çalışır.
 */
class IdentifyTenant
{
    public const ATTRIBUTE = 'tenant';

    public function __construct(
        private readonly TenantResolver $resolver,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $subdomain = (string) $route?->parameter('subdomain');
        $tenant = $this->resolver->resolve($subdomain);

        if ($tenant === null || $tenant->status === TenantStatus::Purged) {
            abort(404);
        }

        // Rota adresleri bu işletmenin alt alan adıyla üretilir; denetleyicilere parametre geçmez.
        URL::defaults(['subdomain' => $tenant->subdomain]);
        $route?->forgetParameter('subdomain');

        if (in_array($tenant->status, [TenantStatus::Pending, TenantStatus::Provisioning, TenantStatus::ProvisionFailed], true)) {
            return response()->view('panel.preparing', ['tenant' => $tenant], 503);
        }

        $request->attributes->set(self::ATTRIBUTE, $tenant);
        $this->context->initialize($tenant);
        View::share('currentTenant', $tenant);

        try {
            return $next($request);
        } finally {
            $this->context->end();
        }
    }

    public static function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get(self::ATTRIBUTE);
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
