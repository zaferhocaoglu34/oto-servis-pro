<?php

namespace App\Modules\Provisioning\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Self-service kayıt kapalıyken kayıt sayfaları hiç yokmuş gibi 404 döner.
 */
class EnsureRegistrationEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('platform.registration.enabled'), 404);

        return $next($request);
    }
}
