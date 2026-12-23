<?php

namespace App\Modules\Service\Enums;

/**
 * Servis kaydının durumları ve izin verilen geçişler (onaylı Aşama 6 planı, 2. karar:
 * arıza tespit, müşteri onayı, parça bekleniyor ve kalite kontrol atlanabilir).
 */
enum ServiceStatus: string
{
    case Received = 'received';
    case Diagnosing = 'diagnosing';
    case AwaitingApproval = 'awaiting_approval';
    case InProgress = 'in_progress';
    case WaitingParts = 'waiting_parts';
    case QualityCheck = 'quality_check';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Araç kabul',
            self::Diagnosing => 'Arıza tespit',
            self::AwaitingApproval => 'Müşteri onayı bekleniyor',
            self::InProgress => 'İşlemde',
            self::WaitingParts => 'Parça bekleniyor',
            self::QualityCheck => 'Kalite kontrol',
            self::Ready => 'Teslime hazır',
            self::Delivered => 'Teslim edildi',
            self::Cancelled => 'İptal',
        };
    }

    /** Bootstrap rozet rengi. */
    public function badge(): string
    {
        return match ($this) {
            self::Received, self::Diagnosing => 'secondary',
            self::AwaitingApproval, self::WaitingParts => 'warning',
            self::InProgress, self::QualityCheck => 'primary',
            self::Ready => 'info',
            self::Delivered => 'success',
            self::Cancelled => 'dark',
        };
    }

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Received => [self::Diagnosing, self::AwaitingApproval, self::InProgress, self::Cancelled],
            self::Diagnosing => [self::AwaitingApproval, self::InProgress, self::Cancelled],
            self::AwaitingApproval => [self::InProgress, self::Diagnosing, self::Cancelled],
            self::InProgress => [self::AwaitingApproval, self::WaitingParts, self::QualityCheck, self::Ready, self::Cancelled],
            self::WaitingParts => [self::InProgress, self::Cancelled],
            self::QualityCheck => [self::InProgress, self::Ready, self::Cancelled],
            self::Ready => [self::Delivered, self::InProgress, self::Cancelled],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->next(), true);
    }

    public function isClosed(): bool
    {
        return $this === self::Delivered || $this === self::Cancelled;
    }

    /** Atanan servislerde çalışan teknisyenin (servis.atanan) ilerletebileceği durumlar. */
    public function technicianMayEnter(): bool
    {
        return in_array($this, [self::Diagnosing, self::InProgress, self::WaitingParts, self::QualityCheck], true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => ! $s->isClosed()));
    }
}
