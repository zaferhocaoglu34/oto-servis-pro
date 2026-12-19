<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\ActivityLog;
use App\Modules\Core\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * İşletme içi denetim günlüğü (işletme veritabanındaki activity_log). Yalnızca eklenir.
 * Parola, token ve kod alanları hiçbir koşulda yazılmaz.
 */
class ActivityLogger
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'token', 'code',
        'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'recovery_code',
    ];

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function log(string $event, ?Model $subject = null, ?array $old = null, ?array $new = null, ?Employee $actor = null, ?int $userId = null): ActivityLog
    {
        $actor ??= $this->request->attributes->get('employee');

        if (! $this->request->attributes->has('request_id')) {
            $this->request->attributes->set('request_id', (string) Str::uuid7());
        }

        return ActivityLog::query()->create([
            'employee_id' => $actor instanceof Employee ? $actor->id : null,
            'user_id' => $userId ?? ($actor instanceof Employee ? $actor->user_id : null),
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'old_values' => $old === null ? null : $this->scrub($old),
            'new_values' => $new === null ? null : $this->scrub($new),
            'ip_address' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 500) ?: null,
            'request_id' => $this->request->attributes->get('request_id'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function scrub(array $values): array
    {
        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $values[$key] = '[gizlendi]';
            } elseif (is_array($value)) {
                $values[$key] = $this->scrub($value);
            }
        }

        return $values;
    }
}
