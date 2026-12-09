<?php

namespace Tests\Feature\Api;

use App\Enums\DebtEntryType;
use App\Enums\ReceiptStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Stall;
use App\Models\User;
use App\Services\DebtService;
use App\Services\ShiftService;
use App\Support\MarketSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Dựng sẵn Sạp A1 theo số liệu trong mẫu giao diện: 13:42 ngày 08/12/2026,
 * ba lô hàng và khách sỉ Quán cơm Út Mười đang nợ 18.400.000đ.
 */
abstract class MarketTestCase extends TestCase
{
    use RefreshDatabase;

    protected Stall $stall;

    protected User $staff;

    /** @var array<string, Product> */
    protected array $products = [];

    /** @var array<string, ProductPackaging> */
    protected array $packagings = [];

    /** @var array<string, Lot> */
    protected array $lots = [];

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        MarketSettings::flush();
        Date::setTestNow(CarbonImmutable::parse('2026-12-08 13:42:00', 'Asia/Ho_Chi_Minh'));

        $this->stall = Stall::create(['code' => 'A1', 'name' => 'Sạp A1']);
        $this->staff = $this->makeStaff($this->stall, '0935555447', 'Trần Thị Mai');

        $this->makeProduct('Cà tím', 'kg', ['Thùng 20 kg' => ['thùng', 20], 'Ký' => ['kg', 1]]);
        $this->makeProduct('Su su', 'kg', ['Bịch 10 kg' => ['bịch', 10], 'Ký' => ['kg', 1]]);
        $this->makeProduct('Bắp cải', 'kg', ['Ký' => ['kg', 1]]);

        $this->lots['Cà tím'] = $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 4, 340000, '2026-12-05 21:15', 295000);
        $this->lots['Su su'] = $this->makeLot($this->stall, 'Su su', 'Bịch 10 kg', 12, 95000, '2026-12-07 21:40', 80000);
        $this->lots['Bắp cải'] = $this->makeLot($this->stall, 'Bắp cải', 'Ký', 142, 12000, '2026-12-06 20:50', 9500);

        $this->customer = $this->makeCustomer($this->stall, 'Quán cơm Út Mười', '0908555214', 18400000);

        Sanctum::actingAs($this->staff, ['stall-app']);
    }

    protected function makeStaff(Stall $stall, string $phone, string $name = 'Nhân viên'): User
    {
        $user = User::factory()->create(['name' => $name, 'email' => null, 'phone' => $phone, 'password' => 'matkhau-thu-nghiem']);
        $user->forceFill(['role' => UserRole::StallStaff, 'stall_id' => $stall->id])->save();

        return $user->refresh();
    }

    /**
     * @param  array<string, array{0: string, 1: int}>  $packagings
     */
    protected function makeProduct(string $name, string $baseUnit, array $packagings): Product
    {
        $product = Product::create(['name' => $name, 'base_unit' => $baseUnit]);
        $this->products[$name] = $product;

        foreach ($packagings as $label => [$unit, $base]) {
            $this->packagings[$name.'|'.$label] = ProductPackaging::create([
                'product_id' => $product->id,
                'label' => $label,
                'unit_name' => $unit,
                'base_qty' => $base * 1000,
            ]);
        }

        return $product;
    }

    protected function makeLot(Stall $stall, string $product, string $label, int|float $units, ?int $price, string $receivedAt, ?int $bao = null): Lot
    {
        $packaging = $this->packagings[$product.'|'.$label];
        $base = (int) round($units * $packaging->base_qty);

        return Lot::create([
            'stall_id' => $stall->id,
            'product_id' => $this->products[$product]->id,
            'packaging_id' => $packaging->id,
            'packaging_label' => $packaging->label,
            'unit_name' => $packaging->unit_name,
            'unit_base_qty' => $packaging->base_qty,
            'received_at' => CarbonImmutable::parse($receivedAt, 'Asia/Ho_Chi_Minh')->utc(),
            'received_qty' => $base,
            'remaining_qty' => $base,
            'default_sale_price' => $price,
            'bao_price' => $bao,
        ]);
    }

    protected function makeCustomer(Stall $stall, string $name, ?string $phone = null, int $debt = 0): Customer
    {
        $customer = Customer::create(['stall_id' => $stall->id, 'name' => $name, 'phone' => $phone]);

        if ($debt > 0) {
            $shift = app(ShiftService::class)->current($stall);
            app(DebtService::class)->post($customer, DebtEntryType::Opening, $debt, $shift, null);
        }

        return $customer;
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: int}>  $lines  [sản phẩm, quy cách, số trên phiếu]
     */
    protected function makeReceipt(Stall $stall, string $code, array $lines): Receipt
    {
        $receipt = Receipt::create(['code' => $code, 'stall_id' => $stall->id, 'status' => ReceiptStatus::Waiting, 'sent_at' => now()]);

        foreach ($lines as $index => [$product, $label, $qty]) {
            $packaging = $this->packagings[$product.'|'.$label];

            ReceiptLine::create([
                'receipt_id' => $receipt->id,
                'product_id' => $this->products[$product]->id,
                'packaging_id' => $packaging->id,
                'packaging_label' => $packaging->label,
                'unit_name' => $packaging->unit_name,
                'unit_base_qty' => $packaging->base_qty,
                'expected_qty' => $qty * 1000,
                'sort_order' => $index,
            ]);
        }

        return $receipt;
    }

    /**
     * Đơn mẫu trong thiết kế: 1.515.000đ, khách đưa 1.000.000đ, ghi nợ 515.000đ.
     *
     * @return array<string, mixed>
     */
    protected function designOrder(int $cash = 1000000, ?int $customerId = null): array
    {
        return [
            'customer_id' => $customerId ?? $this->customer->id,
            'cash_given' => $cash,
            'lines' => [
                ['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 2, 'unit_price' => 340000],
                ['lot_id' => $this->lots['Su su']->id, 'quantity' => 5, 'unit_price' => 95000],
                ['lot_id' => $this->lots['Bắp cải']->id, 'quantity' => 30, 'unit_price' => 12000],
            ],
        ];
    }

    protected function remaining(string $product): int
    {
        return $this->lots[$product]->refresh()->remaining_qty;
    }

    /** Chốt ca đang mở với số đếm khớp sổ, trả về ngày của ca mới. */
    protected function closeShiftCleanly(): void
    {
        $sheet = $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->json('lines');

        // Ca của một ngày chỉ chốt được từ sáng hôm sau.
        $workDate = (string) $this->getJson('/api/v1/shifts/current')->json('data.work_date');
        if ($workDate >= CarbonImmutable::now('Asia/Ho_Chi_Minh')->toDateString()) {
            Date::setTestNow(CarbonImmutable::parse($workDate.' 06:10:00', 'Asia/Ho_Chi_Minh')->addDay());
        }

        $this->postJson('/api/v1/shifts/current/close', [
            'lines' => array_map(fn (array $l): array => [
                'lot_id' => $l['lot_id'],
                'book_qty' => $l['book_qty'],
                'counted_qty' => $l['book_qty'],
            ], $sheet),
        ])->assertOk();
    }
}
