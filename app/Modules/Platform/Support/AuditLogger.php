<?php

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Enums\Severity;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Master denetim günlüğüne olay yazar. Parola, token ve 2FA sırrı gibi alanlar
 * hiçbir koşulda günlüğe geçmez.
 */
class AuditLogger
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'token',
        'two_factor_secret', 'two_factor_recovery_codes', 'code', 'remember_token',
    ];

    public function __construct(private readonly ?Request $request = null) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(
        string $event,
        ?Model $actor = null,
        ?Model $subject = null,
        array $properties = [],
        Severity $severity = Severity::Info,
        ?int $tenantId = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'occurred_at' => now(),
            'actor_type' => $this->actorType($actor),
            'actor_id' => $actor?->getKey(),
            'tenant_id' => $tenantId,
            'event' => $event,
            'severity' => $severity,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'ip_address' => $this->request?->ip(),
            'user_agent' => $this->request ? mb_substr((string) $this->request->userAgent(), 0, 500) : null,
            'properties' => $properties === [] ? null : $this->scrub($properties),
        ]);
    }

    private function actorType(?Model $actor): ActorType
    {
        return match (true) {
            $actor instanceof PlatformAdmin => ActorType::PlatformAdmin,
            $actor instanceof User => ActorType::User,
            default => ActorType::System,
        };
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function scrub(array $properties): array
    {
        foreach ($properties as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $properties[$key] = '[gizlendi]';
            } elseif (is_array($value)) {
                $properties[$key] = $this->scrub($value);
            }
        }

        return $properties;
    }
}
