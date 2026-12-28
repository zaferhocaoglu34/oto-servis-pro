<?php

namespace Tests\Support;

use App\Modules\Accounting\Enums\CashAccountType;
use App\Modules\Accounting\Models\CashAccount;
use App\Modules\Accounting\Models\CurrentAccount;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Employee;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Service\Models\ServiceOrder;
use App\Modules\Service\Models\ServiceOrderItem;
use App\Modules\Service\Support\LaborCatalog;
use App\Modules\Vehicle\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Ücretlendirme ve cari testlerinin ortak adımları (Aşama 8). InteractsWithPanel ve InteractsWithProvisioning
 * ile birlikte kullanılır. assertBooksBalance her testin sonunda çağrılır: bakiye = hareket toplamı,
 * servis toplamı = satır toplamı.
 */
trait InteractsWithAccounting
{
    private Tenant $tenant;

    private function bootAccounting(string $subdomain): void
    {
        $this->tenant = $this->provisionTenant($subdomain, 'profesyonel');
        $this->loginOwner();
    }

    private function loginOwner(): void
    {
        $this->panelLogin($this->tenant, $this->ownerOf($this->tenant)->email, self::OWNER_PASSWORD);
    }

    /** @param  list<string>  $roles */
    private function loginAs(string $name, array $roles): Employee
    {
        $this->post($this->panelUrl($this->tenant, 'cikis'));
        $email = "{$name}@{$this->tenant->subdomain}.example.test";
        $user = $this->addStaff($this->tenant, $email, $roles, in_array('teknisyen', $roles, true));
        $this->panelLogin($this->tenant, $email, self::STAFF_PASSWORD)->assertSessionHasNoErrors();

        return $this->db(fn () => Employee::query()->where('user_id', $user->id)->firstOrFail());
    }

    private function db(\Closure $callback): mixed
    {
        return $this->inTenant($this->tenant, $callback);
    }

    private function ownerEmployee(): Employee
    {
        $id = $this->ownerOf($this->tenant)->id;

        return $this->db(fn () => Employee::query()->where('user_id', $id)->firstOrFail());
    }

    /** @param  array<string, mixed>  $data */
    private function send(string $path, array $data = [], string $method = 'post'): TestResponse
    {
        return $this->{$method}($this->panelUrl($this->tenant, $path), $data);
    }

    private function open(string $path): TestResponse
    {
        return $this->get($this->panelUrl($this->tenant, $path));
    }

    private function newService(string $plate = '34 CAR 01'): ServiceOrder
    {
        $this->send('musteriler', ['type' => 'individual', 'first_name' => 'Ayşe', 'last_name' => 'Borçlu', 'phone' => '0532 123 45 67', 'confirm_duplicate_phone' => '1'])->assertSessionHasNoErrors();
        $customer = $this->db(fn () => Customer::query()->latest('id')->firstOrFail());

        return $this->serviceFor($customer, $plate);
    }

    private function serviceFor(Customer $customer, string $plate): ServiceOrder
    {
        $this->send('araclar', ['owner_mode' => 'existing', 'customer_id' => $customer->id, 'plate' => $plate, 'current_km' => 1000])->assertSessionHasNoErrors();
        $vehicle = $this->db(fn () => Vehicle::query()->latest('id')->firstOrFail());
        $this->send('servisler', ['vehicle_mode' => 'existing', 'vehicle_id' => $vehicle->id, 'complaint' => 'Bakım', 'priority' => 'normal'])->assertSessionHasNoErrors();

        return $this->db(fn () => ServiceOrder::query()->latest('id')->firstOrFail());
    }

    /** @param  array<string, mixed>  $data */
    private function addLine(ServiceOrder $order, array $data): TestResponse
    {
        return $this->send("servisler/{$order->uuid}/satirlar", $data + ['line_type' => 'labor', 'quantity' => '1']);
    }

    /** @param  array<string, mixed>  $data */
    private function priceLine(ServiceOrder $order, ServiceOrderItem $line, array $data): TestResponse
    {
        return $this->send("servisler/{$order->uuid}/satirlar/{$line->id}/fiyat", $data + ['unit_price' => (string) $line->unit_price, 'price_includes_vat' => $line->price_includes_vat ? '1' : '0', 'vat_rate' => (string) $line->vat_rate], 'put');
    }

    /** @param  array<string, mixed>  $data */
    private function move(ServiceOrder $order, string $to, array $data = []): TestResponse
    {
        return $this->send("servisler/{$order->uuid}/durum", ['to' => $to, 'lock_version' => $this->reload($order)->lock_version] + $data);
    }

    /** Tek işçilik satırıyla, verilen KDV dahil tutarda kapatılmış (teslime hazır) servis. */
    private function closedService(string $price = '1000', string $plate = '34 CAR 01', ?Customer $customer = null): ServiceOrder
    {
        $order = $customer === null ? $this->newService($plate) : $this->serviceFor($customer, $plate);
        $this->addLine($order, ['description' => 'İşçilik', 'unit_price' => $price])->assertSessionHasNoErrors();
        $this->move($order, 'in_progress')->assertSessionHasNoErrors();
        $this->move($order, 'ready')->assertSessionHasNoErrors();

        return $this->reload($order);
    }

    /** @param  array<string, mixed>  $data */
    private function deliver(ServiceOrder $order, array $data = []): TestResponse
    {
        return $this->move($order, 'delivered', $data + ['delivered_to_name' => 'Ayşe Borçlu', 'delivery_km' => 1000]);
    }

    private function reload(ServiceOrder $order): ServiceOrder
    {
        return $this->db(fn () => ServiceOrder::query()->with('items')->findOrFail($order->id));
    }

    private function accountOf(ServiceOrder $order): CurrentAccount
    {
        return $this->db(fn () => CurrentAccount::query()->where('customer_id', $order->customer_id)->sole());
    }

    private function balanceOf(ServiceOrder $order): string
    {
        return (string) $this->accountOf($order)->balance;
    }

    private function cashAccount(CashAccountType $type = CashAccountType::Cash, string $name = 'Merkez kasa'): CashAccount
    {
        return $this->db(fn () => CashAccount::query()->where('account_type', $type->value)->where('name', $name)->first()
            ?? CashAccount::query()->create(['branch_id' => Branch::query()->where('is_default', true)->value('id'), 'account_type' => $type, 'name' => $name, 'is_active' => true]));
    }

    private function cashBalance(CashAccount $account): string
    {
        return $this->db(fn () => (string) CashAccount::query()->findOrFail($account->id)->balance);
    }

    /** @param  array<string, mixed>  $data */
    private function collect(CurrentAccount $account, string $amount, array $data = []): TestResponse
    {
        return $this->send("cari/hesaplar/{$account->code}/tahsilat", $data + ['amount' => $amount, 'cash_account_id' => $this->cashAccount()->id, 'idempotency_key' => (string) Str::uuid7()]);
    }

    /** @param  array<string, mixed>  $data */
    private function product(string $sku, array $data = []): Product
    {
        [$unitId, $warehouseId] = $this->db(fn () => [Unit::query()->where('code', 'ADET')->value('id'), Warehouse::query()->where('is_default', true)->value('id')]);
        $this->send('stok/urunler', $data + [
            'sku' => $sku, 'name' => 'Parça '.$sku, 'unit_id' => $unitId, 'is_stock_tracked' => '1',
            'opening_quantity' => '100', 'opening_cost' => '10', 'opening_warehouse_id' => $warehouseId,
        ])->assertSessionHasNoErrors();

        return $this->db(fn () => Product::query()->where('sku', $sku)->sole());
    }

    /** @param  array<string, mixed>  $data */
    private function labor(string $code, array $data): int
    {
        $owner = $this->ownerEmployee();

        return $this->db(fn () => app(LaborCatalog::class)->addDefinition(['code' => $code, 'name' => 'İşçilik '.$code] + $data, $owner)->id);
    }

    private function assertBooksBalance(): void
    {
        $this->db(function (): void {
            $db = DB::connection('tenant');
            $this->assertSame([], $db->select('SELECT a.code FROM current_accounts a LEFT JOIN account_transactions t ON t.current_account_id = a.id GROUP BY a.id, a.code, a.balance HAVING a.balance <> COALESCE(SUM(t.debit - t.credit), 0)'), 'Cari bakiyesi hareket toplamına eşit değil.');
            $this->assertSame([], $db->select('SELECT a.name FROM cash_accounts a LEFT JOIN cash_movements m ON m.cash_account_id = a.id GROUP BY a.id, a.name, a.balance HAVING a.balance <> COALESCE(SUM(m.amount), 0)'), 'Kasa bakiyesi hareket toplamına eşit değil.');
            $this->assertSame([], $db->select("SELECT o.tracking_no FROM service_orders o LEFT JOIN service_order_items i ON i.service_order_id = o.id AND i.status <> 'cancelled' GROUP BY o.id, o.tracking_no, o.grand_total, o.vat_total, o.subtotal, o.discount_total HAVING o.grand_total <> COALESCE(SUM(i.line_total), 0) OR o.vat_total <> COALESCE(SUM(i.line_vat), 0) OR o.discount_total <> COALESCE(SUM(i.discount_amount), 0) OR o.subtotal - o.discount_total <> o.grand_total"), 'Servis toplamı satır toplamına eşit değil.');
        });
    }
}
