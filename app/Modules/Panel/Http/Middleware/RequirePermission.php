<?php

namespace App\Modules\Panel\Http\Middleware;

use App\Modules\Core\Models\Employee;
use App\Modules\Core\Support\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * İzin kontrolü: `izin:personel.yonet` ya da `izin:servis.yonet|servis.atanan` (biri yeterli).
 * İzinsiz istek 403 döner ve işletme günlüğüne yazılır.
 */
class RequirePermission
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $employee = $request->attributes->get('employee');
        $required = explode('|', $permissions);

        if (! $employee instanceof Employee || ! self::allows($employee, $required)) {
            $this->activity->log('auth.forbidden', null, null, [
                'route' => $request->route()?->getName(),
                'permissions' => $required,
            ]);

            abort(403, 'Bu işlem için yetkiniz yok.');
        }

        return $next($request);
    }

    /** @param  list<string>  $permissions */
    public static function allows(Employee $employee, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($employee->checkPermissionTo($permission)) {
                return true;
            }
        }

        return false;
    }
}
