<?php

namespace Tests\Feature\Crm;

use App\Enums\UserRole;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\ReceiptAdminService;
use App\Services\ReceiptService;
use App\Services\ShiftService;
use App\Support\MarketSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Tests\Feature\Api\MarketTestCase;

/**
 * Nền cho test tầng dịch vụ CRM: thêm thương lái, Sạp A2 và hai nhà cung cấp vào bộ dữ liệu của MarketTestCase.
 * Các test gọi thẳng dịch vụ vì trang CRM chưa có controller.
 */
abstract class CrmTestCase extends MarketTestCase
{
    protected User $admin;

    protected Stall $stallB;

    protected User $staffB;

    /** @var array<string, Supplier> */
    protected array $suppliers = [];

    protected function setUp(): void
    {
        parent::setUp();

        MarketSettings::flush();

        $this->admin = User::factory()->create(['name' => 'Thương lái']);
        $this->admin->forceFill(['role' => UserRole::Admin, 'phone' => '0901555001'])->save();
        $this->admin->refresh();

        $this->stallB = Stall::create(['code' => 'A2', 'name' => 'Sạp A2']);
        $this->staffB = $this->makeStaff($this->stallB, '0935555449', 'Lê Văn Tâm');

        $this->suppliers = [
            'Đà Lạt' => Supplier::create(['code' => 'NCC-001', 'name' => 'Vườn rau Đà Lạt']),
            'Lâm Đồng' => Supplier::create(['code' => 'NCC-002', 'name' => 'Hợp tác xã Lâm Đồng']),
        ];
    }

    protected function tearDown(): void
    {
        MarketSettings::flush();

        parent::tearDown();
    }

    /** Đặt giờ hiện tại theo giờ chợ, ví dụ "2026-12-09 07:00". */
    protected function at(string $local): void
    {
        Date::setTestNow(CarbonImmutable::parse($local, 'Asia/Ho_Chi_Minh'));
    }

    /**
     * Nhân viên thương lái theo một mẫu quyền. $stalls null là thấy mọi vựa.
     *
     * @param  array<int, Stall>|null  $stalls
     * @param  array<string, int>  $levels  Mức quyền ghi đè lên mẫu.
     */
    protected function makeWholesale(string $template, ?array $stalls = null, array $levels = [], ?bool $cost = null): User
    {
        $tpl = CrmAccess::TEMPLATES[$template];
        $cost ??= $tpl['cost'];

        $user = User::factory()->create(['name' => 'Nhân viên '.$template]);
        $user->forceFill([
            'role' => UserRole::WholesaleStaff,
            'permission_template' => $template,
            'crm_permissions' => $levels + $tpl['levels'],
            'can_view_cost' => $cost,
            'stall_scope' => $stalls === null ? 'all' : 'selected',
        ])->save();

        if ($stalls !== null) {
            $user->scopedStalls()->sync(array_map(fn (Stall $s): int => $s->id, $stalls));
        }

        return $user->refresh();
    }

    /**
     * Dữ liệu một phiếu như trang Tạo phiếu gửi lên.
     * Mỗi dòng: [sản phẩm, quy cách, số lượng, nhà cung cấp, giá bán mặc định, giá cho lái, giá vốn]; ba giá có thể bỏ trống.
     *
     * @param  array<int, array<int, mixed>>  $lines
     * @return array{stall_id: int, receipt_date: string, note: string|null, lines: array<int, array<string, mixed>>}
     */
    protected function receiptData(Stall $stall, array $lines, ?string $date = null): array
    {
        $rows = [];

        foreach ($lines as $line) {
            [$product, $label, $qty, $supplier] = $line;
            $rows[] = [
                'product_id' => $this->products[$product]->id,
                'supplier_id' => $this->suppliers[$supplier]->id,
                'packaging_id' => $this->packagings[$product.'|'.$label]->id,
                'expected_qty' => $qty,
                'default_sale_price' => $line[4] ?? 100000,
                'bao_price' => $line[5] ?? null,
                'cost_price' => $line[6] ?? null,
            ];
        }

        return [
            'stall_id' => $stall->id,
            'receipt_date' => $date ?? CarbonImmutable::now('Asia/Ho_Chi_Minh')->toDateString(),
            'note' => null,
            'lines' => $rows,
        ];
    }

    /**
     * Thương lái lập phiếu và gửi cho vựa.
     *
     * @param  array<int, array<int, mixed>>  $lines
     */
    protected function sendReceipt(Stall $stall, array $lines): Receipt
    {
        return app(ReceiptAdminService::class)->save($this->admin, null, $this->receiptData($stall, $lines), true)->refresh();
    }

    /**
     * Nhân viên vựa nhận hàng. Mặc định nhận đủ số trên phiếu.
     *
     * @param  array<string, int|float>  $received  Tên sản phẩm => số thực nhận khi khác số trên phiếu.
     */
    protected function receive(Receipt $receipt, array $received = []): Receipt
    {
        $staff = $receipt->stall_id === $this->stall->id ? $this->staff : $this->staffB;

        $lines = $receipt->lines()->with('product')->get()->map(fn (ReceiptLine $line): array => [
            'line_id' => $line->id,
            'received_qty' => $received[$line->product->name] ?? $line->expected_qty / 1000,
            'default_sale_price' => $line->default_sale_price,
        ])->all();

        return app(ReceiptService::class)->receive($receipt->stall, $staff, $receipt->id, $lines);
    }

    /**
     * Gửi phiếu rồi vựa nhận luôn.
     *
     * @param  array<int, array<int, mixed>>  $lines
     * @param  array<string, int|float>  $received
     */
    protected function receivedReceipt(Stall $stall, array $lines, array $received = []): Receipt
    {
        return $this->receive($this->sendReceipt($stall, $lines), $received);
    }

    protected function line(Receipt $receipt, string $product): ReceiptLine
    {
        return ReceiptLine::query()->where('receipt_id', $receipt->id)->where('product_id', $this->products[$product]->id)->firstOrFail();
    }

    protected function lotOf(Receipt $receipt, string $product): Lot
    {
        return Lot::query()->where('receipt_id', $receipt->id)->where('product_id', $this->products[$product]->id)->firstOrFail();
    }

    /**
     * Thương lái nhập giá cho các dòng của phiếu đã nhận.
     *
     * @param  array<string, array{bao?: int, cost?: int, sale?: int}>  $prices  Tên sản phẩm => các giá cần ghi.
     */
    protected function setPrices(Receipt $receipt, array $prices, ?User $actor = null): Receipt
    {
        $rows = [];

        foreach ($prices as $product => $set) {
            $row = ['line_id' => $this->line($receipt, $product)->id];
            foreach (['bao' => 'bao_price', 'cost' => 'cost_price', 'sale' => 'default_sale_price'] as $short => $field) {
                if (array_key_exists($short, $set)) {
                    $row[$field] = $set[$short];
                }
            }
            $rows[] = $row;
        }

        return app(ReceiptAdminService::class)->setPrices($actor ?? $this->admin, $receipt, $rows);
    }

    /**
     * Vựa chốt ca đang mở với số đếm khớp sổ. Phải đặt giờ sang ngày sau ngày của ca trước khi gọi.
     *
     * @param  array<int, array{kind: string, name?: string|null, amount: int, note?: string|null}>  $expenses  Các khoản vựa chi trong ca.
     */
    protected function closeShift(Stall $stall, array $expenses = []): Shift
    {
        $staff = $stall->id === $this->stall->id ? $this->staff : $this->staffB;

        $lines = Lot::query()->where('stall_id', $stall->id)->where('remaining_qty', '>', 0)->get()
            ->map(fn (Lot $lot): array => [
                'lot_id' => $lot->id,
                'book_qty' => $lot->remaining_qty / 1000,
                'counted_qty' => $lot->remaining_qty / 1000,
            ])->all();

        return app(ShiftService::class)->close($stall, $staff, $lines, $expenses)['closed'];
    }

    /** Chạy một thao tác và kiểm đúng mã lỗi nghiệp vụ. */
    protected function assertDomainError(string $code, callable $action): DomainException
    {
        try {
            $action();
        } catch (DomainException $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage());

            return $e;
        }

        $this->fail('Thao tác lẽ ra phải bị từ chối với mã '.$code.'.');
    }

    /** Số thông báo một loại mà một người đã nhận. */
    protected function notified(User $user, string $kind): int
    {
        return $user->notifications()->get()->filter(fn ($n): bool => ($n->data['kind'] ?? null) === $kind)->count();
    }
}
