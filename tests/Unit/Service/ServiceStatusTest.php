<?php

namespace Tests\Unit\Service;

use App\Modules\Service\Enums\ServiceStatus;
use PHPUnit\Framework\TestCase;

/** Onaylı Aşama 6 planındaki geçiş tablosu: her durum çifti tek tek denetlenir. */
class ServiceStatusTest extends TestCase
{
    private const ALLOWED = [
        'received' => ['diagnosing', 'awaiting_approval', 'in_progress', 'cancelled'],
        'diagnosing' => ['awaiting_approval', 'in_progress', 'cancelled'],
        'awaiting_approval' => ['in_progress', 'diagnosing', 'cancelled'],
        'in_progress' => ['awaiting_approval', 'waiting_parts', 'quality_check', 'ready', 'cancelled'],
        'waiting_parts' => ['in_progress', 'cancelled'],
        'quality_check' => ['in_progress', 'ready', 'cancelled'],
        'ready' => ['delivered', 'in_progress', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    public function test_every_pair_of_the_transition_table(): void
    {
        $this->assertSame(array_map(fn (ServiceStatus $s) => $s->value, ServiceStatus::cases()), array_keys(self::ALLOWED));

        foreach (ServiceStatus::cases() as $from) {
            foreach (ServiceStatus::cases() as $to) {
                $this->assertSame(
                    in_array($to->value, self::ALLOWED[$from->value], true),
                    $from->canMoveTo($to),
                    "{$from->value} → {$to->value}",
                );
            }
        }
    }

    public function test_closed_open_and_workshop_states(): void
    {
        $this->assertSame([ServiceStatus::Delivered, ServiceStatus::Cancelled], array_values(array_filter(ServiceStatus::cases(), fn ($s) => $s->isClosed())));
        $this->assertCount(7, ServiceStatus::open());
        $this->assertSame(
            ['diagnosing', 'in_progress', 'waiting_parts', 'quality_check'],
            array_map(fn ($s) => $s->value, array_values(array_filter(ServiceStatus::cases(), fn ($s) => $s->technicianMayEnter()))),
        );

        foreach (ServiceStatus::cases() as $status) {
            $this->assertNotSame('', $status->label());
            $this->assertNotSame('', $status->badge());
        }
    }
}
