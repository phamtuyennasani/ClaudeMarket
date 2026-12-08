<?php

namespace Database\Seeders;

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
use App\Notifications\MarketNotification;
use App\Services\DebtService;
use App\Services\ReceiptService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\MarketTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * Dữ liệu mẫu cho môi trường phát triển, bám theo số liệu minh họa trong mẫu giao diện
 * app sạp: Sạp A1, ba ngày nhập hàng và bán hàng, ca hôm nay đang mở, một phiếu chờ nhận.
 *
 * Dữ liệu được dựng bằng chính các service nghiệp vụ nên sổ kho và sổ nợ luôn khớp.
 */
class MarketDemoSeeder extends Seeder
{
    /** @var array<string, Product> */
    private array $products = [];

    /** @var array<string, ProductPackaging> */
    private array $packagings = [];

    private CarbonImmutable $day;

    public function run(
        ShiftService $shifts,
        SaleService $sales,
        ReceiptService $receipts,
        DebtService $debts,
    ): void {
        if (Stall::query()->exists()) {
            $this->command?->warn('Đã có sạp trong cơ sở dữ liệu, bỏ qua dữ liệu mẫu.');

            return;
        }

        // "Hôm nay" của kịch bản: nếu chạy trước 14 giờ thì lùi một ngày để mọi mốc đều ở quá khứ.
        $now = MarketTime::now();
        $this->day = $now->hour >= 14 ? $now->startOfDay() : $now->subDay()->startOfDay();

        $password = (string) config('market.demo_password');
        if ($password === '') {
            // Không ghi sẵn mật khẩu trong mã nguồn: chưa đặt MARKET_DEMO_PASSWORD thì tạo ngẫu nhiên và in ra một lần.
            $password = Str::password(12, symbols: false);
            $this->command?->warn('Mật khẩu của các tài khoản mẫu: '.$password.' (đặt MARKET_DEMO_PASSWORD trong .env để cố định).');
        }

        $a1 = Stall::create(['code' => 'A1', 'name' => 'Sạp A1']);
        $a2 = Stall::create(['code' => 'A2', 'name' => 'Sạp A2']);

        $admin = User::factory()->create([
            'name' => 'Chủ đầu mối',
            'email' => 'admin@example.com',
            'password' => $password,
        ]);
        $admin->forceFill(['role' => UserRole::Admin, 'phone' => '0901555001'])->save();

        $mai = $this->staff('Trần Thị Mai', '0935555447', $a1, $password);
        $hung = $this->staff('Nguyễn Văn Hùng', '0935555448', $a1, $password);
        $this->staff('Lê Văn Tâm', '0935555449', $a2, $password);

        $this->catalog();
        $customers = $this->customers($a1, $mai, $debts, $shifts);

        // Ba ngày trước: phiếu đầu tiên, sạp nhận đủ.
        $this->at(-3, '21:15');
        $r1 = $this->receipt($a1, $admin, 1, [
            ['Cà tím', 'Thùng 20 kg', 25, 340000],
            ['Cà chua', 'Thùng 20 kg', 9, 410000],
            ['Bí đỏ', 'Ký', 100, 14000],
            ['Khổ qua', 'Bịch 10 kg', 10, 150000],
        ]);
        $this->receiveAll($receipts, $a1, $mai, $r1);
        $this->bao($receipts, $a1, $mai, $r1, ['Cà tím' => 295000, 'Cà chua' => 365000, 'Bí đỏ' => 11500, 'Khổ qua' => 128000], lock: true);
        $r1->forceFill(['status' => ReceiptStatus::Completed, 'completed_at' => now()])->save();

        $this->at(-2, '08:30');
        $this->sell($sales, $a1, $mai, null, [['Cà tím', 'Thùng 20 kg', 9, 340000], ['Bí đỏ', 'Ký', 15, 14000]], 'full');
        $this->at(-2, '09:30');
        $debts->collect($a1, $hung, $customers['Quán cơm Út Mười']->id, 5000000);
        $this->at(-2, '11:20');
        $this->sell($sales, $a1, $hung, $customers['Bếp cơm Bảy Thu'], [['Cà chua', 'Thùng 20 kg', 2, 410000]], 'full');

        // Hai ngày trước: phiếu thứ hai.
        $this->at(-2, '20:50');
        $r2 = $this->receipt($a1, $admin, 4, [
            ['Bắp cải', 'Ký', 150, 12000],
            ['Xà lách', 'Thùng 15 kg', 6, 280000],
        ]);
        $this->receiveAll($receipts, $a1, $hung, $r2);

        $this->at(-1, '06:05');
        $this->closeShift($shifts, $a1, $hung, []);
        $this->at(-1, '08:15');
        $this->bao($receipts, $a1, $mai, $r2, ['Bắp cải' => 9500, 'Xà lách' => 240000], lock: true);
        $r2->forceFill(['status' => ReceiptStatus::Completed, 'completed_at' => now()])->save();

        $this->at(-1, '10:10');
        $this->sell($sales, $a1, $mai, null, [['Cà tím', 'Thùng 20 kg', 8, 335000], ['Xà lách', 'Thùng 15 kg', 4, 280000]], 'full');
        $this->at(-1, '11:05');
        $wrong = $debts->collect($a1, $mai, $customers['Quán cơm Út Mười']->id, 2000000);
        $this->at(-1, '16:40');
        $debts->reverseCollection($a1, $mai, $wrong->id, 'Ghi nhầm khách');
        $this->at(-1, '20:35');
        $this->sell($sales, $a1, $hung, $customers['Quán cơm Út Mười'], [
            ['Cà tím', 'Thùng 20 kg', 4, 340000],
            ['Bắp cải', 'Ký', 100, 12000],
            ['Cà chua', 'Thùng 20 kg', 3, 410000],
        ], 'partial:1000000');

        // Hôm qua: phiếu thứ ba, Bắp cải về thiếu 20 kg.
        $this->at(-1, '21:40');
        $r3 = $this->receipt($a1, $admin, 3, [
            ['Su su', 'Bịch 10 kg', 50, 95000],
            ['Cà tím', 'Thùng 20 kg', 30, 340000],
            ['Bắp cải', 'Ký', 400, 12000],
            ['Cà rốt', 'Bịch 10 kg', 40, 160000],
            ['Xà lách', 'Thùng 15 kg', 20, 280000],
            ['Hành lá', 'Bó', 300, 6000],
        ]);
        $this->receiveAll($receipts, $a1, $mai, $r3, ['Bắp cải' => 380]);

        // Sáng nay: chốt ca hôm qua, có hao hụt, ca hôm nay tự mở.
        $this->at(0, '06:12');
        $this->closeShift($shifts, $a1, $hung, ['Bắp cải' => [4, 'Bóc lá ngoài'], 'Xà lách' => [2, 'Dập, bỏ']]);

        $this->at(0, '07:30');
        $this->bao($receipts, $a1, $mai, $r3, ['Su su' => 80000, 'Cà tím' => 300000], lock: true);
        $this->bao($receipts, $a1, $mai, $r3, ['Bắp cải' => 9500, 'Cà rốt' => 138000], lock: false);

        $this->at(0, '08:20');
        $debts->collect($a1, $hung, $customers['Quán cơm Út Mười']->id, 2500000);
        $this->at(0, '09:10');
        $this->sell($sales, $a1, $mai, null, [['Su su', 'Bịch 10 kg', 20, 93000], ['Cà rốt', 'Bịch 10 kg', 12, 152000]], 'full');
        $this->at(0, '10:02');
        $this->sell($sales, $a1, $mai, $customers['Bếp cơm Bảy Thu'], [['Cà rốt', 'Bịch 10 kg', 6, 160000], ['Hành lá', 'Bó', 46, 6000]], 'full');
        $this->at(0, '10:36');
        $this->sell($sales, $a1, $hung, null, [['Cà tím', 'Thùng 20 kg', 13, 331000], ['Xà lách', 'Thùng 15 kg', 2, 262000], ['Hành lá', 'Bó', 74, 5700]], 'full');
        $this->at(0, '11:20');
        $this->sell($sales, $a1, $mai, null, [['Su su', 'Bịch 10 kg', 2, 95000]], 'full');
        $this->at(0, '11:55');
        $this->sell($sales, $a1, $mai, $customers['Quán phở Hồng'], [
            ['Bắp cải', 'Ký', 120, 11300],
            ['Su su', 'Bịch 10 kg', 6, 92000],
            ['Cà rốt', 'Bịch 10 kg', 2, 152000],
            ['Hành lá', 'Bó', 14, 6000],
        ], 'debt');
        $this->at(0, '12:48');
        $this->sell($sales, $a1, $hung, null, [['Cà rốt', 'Bịch 10 kg', 2, 160000], ['Su su', 'Bịch 10 kg', 1, 95000]], 'full');

        // Phiếu mới đầu mối gửi trưa nay, sạp chưa nhận.
        $this->at(0, '13:05');
        $r4 = $this->receipt($a1, $admin, 3, [
            ['Su su', 'Bịch 10 kg', 50, 95000],
            ['Cà tím', 'Thùng 20 kg', 30, 340000],
            ['Bắp cải', 'Ký', 400, 12000],
            ['Cà rốt', 'Bịch 10 kg', 40, 160000],
            ['Xà lách', 'Thùng 15 kg', 20, 280000],
            ['Hành lá', 'Bó', 300, 6000],
        ], 'Hàng về khoảng 21 giờ');

        $this->notifications([$mai, $hung], $r4, $r3);

        // Sạp A2 có hàng riêng để thấy rõ hai sạp không nhìn thấy tồn của nhau.
        $this->at(-1, '21:00');
        $r5 = $this->receipt($a2, $admin, 5, [['Cà tím', 'Thùng 20 kg', 10, 345000]]);
        $this->receiveAll($receipts, $a2, User::query()->where('stall_id', $a2->id)->firstOrFail(), $r5);

        Date::setTestNow();
    }

    private function staff(string $name, string $phone, Stall $stall, string $password): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'email' => null,
            'phone' => $phone,
            'password' => $password,
        ]);
        $user->forceFill(['role' => UserRole::StallStaff, 'stall_id' => $stall->id])->save();

        return $user;
    }

    private function catalog(): void
    {
        $catalog = [
            'Cà tím' => ['kg', ['Thùng 20 kg' => ['thùng', 20], 'Bịch 10 kg' => ['bịch', 10], 'Ký' => ['kg', 1]]],
            'Su su' => ['kg', ['Bịch 10 kg' => ['bịch', 10], 'Ký' => ['kg', 1]]],
            'Bắp cải' => ['kg', ['Ký' => ['kg', 1]]],
            'Cà rốt' => ['kg', ['Bịch 10 kg' => ['bịch', 10], 'Ký' => ['kg', 1]]],
            'Xà lách' => ['kg', ['Thùng 15 kg' => ['thùng', 15], 'Ký' => ['kg', 1]]],
            'Hành lá' => ['bó', ['Bó' => ['bó', 1]]],
            'Cà chua' => ['kg', ['Thùng 20 kg' => ['thùng', 20], 'Ký' => ['kg', 1]]],
            'Khổ qua' => ['kg', ['Bịch 10 kg' => ['bịch', 10], 'Ký' => ['kg', 1]]],
            'Bí đỏ' => ['kg', ['Ký' => ['kg', 1]]],
        ];

        foreach ($catalog as $name => [$baseUnit, $packagings]) {
            $product = Product::create(['name' => $name, 'base_unit' => $baseUnit]);
            $this->products[$name] = $product;
            $order = 0;

            foreach ($packagings as $label => [$unit, $base]) {
                $this->packagings[$name.'|'.$label] = ProductPackaging::create([
                    'product_id' => $product->id,
                    'label' => $label,
                    'unit_name' => $unit,
                    'base_qty' => $base * 1000,
                    'sort_order' => $order++,
                ]);
            }
        }
    }

    /**
     * @return array<string, Customer>
     */
    private function customers(Stall $stall, User $user, DebtService $debts, ShiftService $shifts): array
    {
        $this->at(-3, '20:00');
        $shift = $shifts->current($stall);

        $rows = [
            'Quán cơm Út Mười' => ['0908555214', 18850000],
            'Quán phở Hồng' => ['0902555761', 9750000],
            'Bếp cơm Bảy Thu' => ['0914555038', 6200000],
            'Căn tin Nguyễn Du' => ['0913555120', 4900000],
            'Anh Sáu' => ['0977555306', 3150000],
            'Cô Lan bún bò' => ['0986555417', 2400000],
            'Quán Tư Lùn' => ['0918555529', 1980000],
            'Chị Hạnh' => ['0939555472', 0],
        ];

        $customers = [];

        foreach ($rows as $name => [$phone, $debt]) {
            $customer = Customer::create([
                'stall_id' => $stall->id,
                'name' => $name,
                'phone' => $phone,
                'created_by' => $user->id,
            ]);

            if ($debt > 0) {
                $debts->post($customer, DebtEntryType::Opening, $debt, $shift, $user, [], 'Nợ đầu kỳ khi bắt đầu dùng app');
            }

            $customers[$name] = $customer;
        }

        return $customers;
    }

    private function at(int $dayOffset, string $time): void
    {
        Date::setTestNow($this->day->addDays($dayOffset)->setTimeFromTimeString($time));
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: int, 3: int}>  $lines
     */
    private function receipt(Stall $stall, User $admin, int $number, array $lines, ?string $note = null): Receipt
    {
        $receipt = Receipt::create([
            'code' => sprintf('PN-%s-%02d', MarketTime::now()->format('dmy'), $number).($stall->code === 'A1' ? '' : '-'.$stall->code),
            'stall_id' => $stall->id,
            'status' => ReceiptStatus::Waiting,
            'note' => $note,
            'sent_at' => now(),
            'created_by' => $admin->id,
        ]);

        foreach ($lines as $index => [$product, $label, $qty, $price]) {
            $packaging = $this->packagings[$product.'|'.$label];

            ReceiptLine::create([
                'receipt_id' => $receipt->id,
                'product_id' => $this->products[$product]->id,
                'packaging_id' => $packaging->id,
                'packaging_label' => $packaging->label,
                'unit_name' => $packaging->unit_name,
                'unit_base_qty' => $packaging->base_qty,
                'expected_qty' => $qty * 1000,
                'default_sale_price' => $price,
                'sort_order' => $index,
            ]);
        }

        return $receipt;
    }

    /**
     * @param  array<string, int>  $overrides  Tên sản phẩm => số thực nhận khi khác số trên phiếu.
     */
    private function receiveAll(ReceiptService $receipts, Stall $stall, User $user, Receipt $receipt, array $overrides = []): void
    {
        $lines = $receipt->lines()->with('product')->get()->map(fn (ReceiptLine $line): array => [
            'line_id' => $line->id,
            'received_qty' => $overrides[$line->product->name] ?? $line->expected_qty / 1000,
            'default_sale_price' => $line->default_sale_price,
        ])->all();

        $receipts->receive($stall, $user, $receipt->id, $lines);
    }

    /**
     * @param  array<string, int>  $prices
     */
    private function bao(ReceiptService $receipts, Stall $stall, User $user, Receipt $receipt, array $prices, bool $lock): void
    {
        $lots = Lot::query()->where('receipt_id', $receipt->id)->with('product')->get();
        $lines = [];

        foreach ($lots as $lot) {
            if (isset($prices[$lot->product->name])) {
                $lines[] = ['line_id' => (int) $lot->receipt_line_id, 'bao_price' => $prices[$lot->product->name]];
            }
        }

        $receipts->saveBaoPrices($stall, $user, $receipt->id, $lines);

        if ($lock) {
            Lot::query()->whereIn('receipt_line_id', array_column($lines, 'line_id'))->update(['cost_price' => 1]);
        }
    }

    /**
     * Bán theo lô cũ nhất còn đủ hàng của từng sản phẩm.
     *
     * @param  array<int, array{0: string, 1: string, 2: int|float, 3: int}>  $items
     * @param  string  $payment  "full", "debt" hoặc "partial:<số tiền>".
     */
    private function sell(SaleService $sales, Stall $stall, User $user, ?Customer $customer, array $items, string $payment): void
    {
        $lines = [];
        $total = 0;

        foreach ($items as [$product, $label, $qty, $price]) {
            $packaging = $this->packagings[$product.'|'.$label];
            $need = (int) round($qty * $packaging->base_qty);

            $lot = Lot::query()
                ->where('stall_id', $stall->id)
                ->where('product_id', $this->products[$product]->id)
                ->where('remaining_qty', '>=', $need / 1000)
                ->orderBy('received_at')
                ->orderBy('id')
                ->firstOrFail();

            $lines[] = ['lot_id' => $lot->id, 'packaging_id' => $packaging->id, 'quantity' => $qty, 'unit_price' => $price];
            $total += (int) round($qty * $price);
        }

        $cash = match (true) {
            $payment === 'full' => $total,
            $payment === 'debt' => 0,
            default => (int) substr($payment, strlen('partial:')),
        };

        $sales->create($stall, $user, ['customer_id' => $customer?->id, 'cash_given' => $cash, 'lines' => $lines]);
    }

    /**
     * @param  array<string, array{0: int, 1: string}>  $shrink  Tên sản phẩm => [kg hao hụt, ghi chú] của lô cũ nhất.
     */
    private function closeShift(ShiftService $shifts, Stall $stall, User $user, array $shrink): void
    {
        $lots = Lot::query()
            ->where('stall_id', $stall->id)
            ->where('remaining_qty', '>', 0)
            ->with('product')
            ->orderBy('received_at')
            ->get();

        $lines = [];

        foreach ($lots as $lot) {
            $book = $lot->remaining_qty;
            $loss = 0;
            $note = null;

            if (isset($shrink[$lot->product->name])) {
                [$kg, $note] = $shrink[$lot->product->name];
                $loss = min($kg * 1000, $book);
                unset($shrink[$lot->product->name]);
            }

            $lines[] = [
                'lot_id' => $lot->id,
                'book_qty' => $book / 1000,
                'counted_qty' => ($book - $loss) / 1000,
                'note' => $loss > 0 ? $note : null,
            ];
        }

        $shifts->close($stall, $user, $lines);
    }

    /**
     * @param  array<int, User>  $staff
     */
    private function notifications(array $staff, Receipt $waiting, Receipt $pricing): void
    {
        $items = [
            [-2, '15:20', 'announcement', 'Đổi giờ giao hàng', 'Thông báo chung: từ tuần sau hàng về sớm hơn một tiếng, khoảng 20 giờ.', [], true],
            [-1, '07:00', 'receipt.bao_price_reminder', 'Nhắc nhập giá báo', 'Còn phiếu chưa đủ giá báo, hạn là hết ngày thứ hai sau khi nhận hàng.', [], true],
            [-1, '16:20', 'lot.default_price_changed', 'Đổi giá bán mặc định Cà tím', 'Đầu mối đổi lô nhận hôm qua: 350.000đ thành 340.000đ một thùng.', [], true],
            [0, '07:00', 'shift.close_reminder', 'Nhắc chốt ca', 'Sạp đã chốt ca hôm qua lúc 06:12.', [], true],
            [0, '08:02', 'receipt.bao_price_changed', 'Đầu mối sửa giá báo Bắp cải', $pricing->code.': 9.000đ thành 9.500đ một ký.', ['receipt_id' => $pricing->id], false],
            [0, '13:05', 'receipt.sent', 'Phiếu nhập hàng mới', $waiting->code.', 6 dòng hàng, hàng về khoảng 21 giờ. Bấm để nhận hàng.', ['receipt_id' => $waiting->id], false],
        ];

        foreach ($items as [$offset, $time, $kind, $title, $body, $data, $read]) {
            $this->at($offset, $time);

            foreach ($staff as $user) {
                $user->notify(new MarketNotification($kind, $title, $body, $data));

                if ($read) {
                    $user->unreadNotifications()->update(['read_at' => now()]);
                }
            }
        }
    }
}
