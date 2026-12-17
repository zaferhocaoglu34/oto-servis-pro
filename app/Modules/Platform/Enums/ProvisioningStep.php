<?php

namespace App\Modules\Platform\Enums;

/**
 * İşletme kurulum hattının adımları (sıralı).
 */
enum ProvisioningStep: string
{
    case CreateRecord = 'create_record';
    case AllocateIds = 'allocate_ids';
    case CreateDatabase = 'create_database';
    case StoreConnection = 'store_connection';
    case RunMigrations = 'run_migrations';
    case CreateOwner = 'create_owner';
    case SeedDefaults = 'seed_defaults';
    case StartSubscription = 'start_subscription';
    case Activate = 'activate';

    public function label(): string
    {
        return match ($this) {
            self::CreateRecord => 'İşletme kaydı',
            self::AllocateIds => 'Kimlik ve veritabanı adı',
            self::CreateDatabase => 'Veritabanı ve kullanıcı',
            self::StoreConnection => 'Bağlantı bilgisi',
            self::RunMigrations => 'Migration',
            self::CreateOwner => 'İlk yönetici',
            self::SeedDefaults => 'Varsayılan ayarlar',
            self::StartSubscription => 'Abonelik/deneme',
            self::Activate => 'Panel erişimi',
        };
    }

    /** Adımın kurulum hattındaki sırası (1–9). */
    public function sequence(): int
    {
        return array_search($this, self::cases(), true) + 1;
    }
}
