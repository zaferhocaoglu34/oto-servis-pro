<?php

namespace Tests\Feature\Platform;

use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Support\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_sensitive_fields_are_never_written(): void
    {
        $log = app(AuditLogger::class)->log('test.event', properties: [
            'email' => 'a@b.com',
            'password' => 'gizli-sifre',
            'nested' => ['token' => 'abc', 'safe' => 1],
        ]);

        $this->assertSame(ActorType::System, $log->actor_type);
        $this->assertSame('[gizlendi]', $log->properties['password']);
        $this->assertSame('[gizlendi]', $log->properties['nested']['token']);
        $this->assertSame(1, $log->properties['nested']['safe']);
        $this->assertStringNotContainsString('gizli-sifre', (string) DB::connection('master')->table('audit_logs')->value('properties'));
    }

    public function test_model_refuses_update_and_delete(): void
    {
        $log = app(AuditLogger::class)->log('test.event');

        $this->expectException(LogicException::class);
        $log->update(['event' => 'degisti']);
    }

    public function test_database_trigger_refuses_update(): void
    {
        app(AuditLogger::class)->log('test.event');

        $this->expectException(QueryException::class);
        DB::connection('master')->table('audit_logs')->update(['event' => 'degisti']);
    }

    public function test_database_trigger_refuses_delete(): void
    {
        app(AuditLogger::class)->log('test.event');

        $this->expectException(QueryException::class);
        DB::connection('master')->table('audit_logs')->delete();
    }

    public function test_model_refuses_delete(): void
    {
        $log = app(AuditLogger::class)->log('test.event');

        $this->expectException(LogicException::class);
        AuditLog::query()->findOrFail($log->id)->delete();
    }
}
