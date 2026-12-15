<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Crm\AdjustmentService;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\PayableService;
use App\Services\Crm\ReceiptAdminService;
use App\Services\DebtService;
use App\Services\ReceiptService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\MarketTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * Dữ liệu mẫu cho môi trường phát triển, bám theo số liệu minh họa trong mẫu giao diện:
 * Sạp A1 có ba ngày nhập hàng và bán hàng, ca hôm nay đang mở; Sạp A2 có một phiếu quá hạn giá cho lái
 * và một ca chưa chốt. Phiếu nhập có đủ sáu trạng thái, kèm một lần điều chỉnh tồn và một khoản
 * nhà cung cấp đã trả.
 *
 * Dữ liệu được dựng bằng chính các service nghiệp vụ nên sổ kho, sổ nợ và nhật ký luôn khớp.
 * Mọi số bắt đầu từ 0: khách không có nợ đầu kỳ, nợ chỉ sinh ra từ đơn bán.
 */
class MarketDemoSeeder extends Seeder
{
    /** @var array<string, Product> */
    private array $products = [];

    /** @var array<string, ProductPackaging> */
    private array $packagings = [];

    /** @var array<int, Supplier> */
    private array $suppliers = [];

    private CarbonImmutable $day;

    private User $admin;

    private ReceiptAdminService $adminReceipts;

    private ReceiptService $receipts;

    public function run(
        ShiftService $shifts,
        SaleService $sales,
        ReceiptService $receipts,
        DebtService $debts,
        ReceiptAdminService $adminReceipts,
        AdjustmentService $adjustments,
        PayableService $payables,
    ): void {
        if (Stall::query()->exists()) {
            $this->command?->warn('Đã có vựa trong cơ sở dữ liệu, bỏ qua dữ liệu mẫu.');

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

        $previousNow = Date::getTestNow();
        $this->adminReceipts = $adminReceipts;
        $this->receipts = $receipts;

        try {
            $a1 = Stall::create(['code' => 'A1', 'name' => 'Sạp A1']);
            $a2 = Stall::create(['code' => 'A2', 'name' => 'Sạp A2']);

            $this->admin = User::factory()->create([
                'name' => 'Thương lái',
                'email' => 'admin@example.com',
                'password' => $password,
            ]);
            $this->admin->forceFill(['role' => UserRole::Admin, 'phone' => '0901555001'])->save();
            $admin = $this->admin;

            $mai = $this->staff('Trần Thị Mai', '0935555447', $a1, $password);
            $hung = $this->staff('Nguyễn Văn Hùng', '0935555448', $a1, $password);
            $tam = $this->staff('Lê Văn Tâm', '0935555449', $a2, $password);

            $this->wholesaleStaff($password, $a1, $a2);

            $this->suppliers = [
                Supplier::create(['code' => 'NCC-001', 'name' => 'Vườn rau Đà Lạt', 'phone' => '0901555011']),
                Supplier::create(['code' => 'NCC-002', 'name' => 'Hợp tác xã Lâm Đồng', 'phone' => '0901555012']),
            ];

            $this->catalog();
            // Hai mươi sản phẩm thêm (lô hàng có sau, ở ca hôm nay), rồi ảnh của cả danh mục, cùng bộ ảnh với Figma.
            $this->call(DemoMoreProductsSeeder::class);
            $this->call(DemoProductImagesSeeder::class);
            $customers = $this->customers($a1, $mai);

            // Ba ngày trước: phiếu đầu tiên của Sạp A1, vựa nhận đủ.
            $this->at(-3, '21:15');
            $r1 = $this->receipt($a1, [
                ['Cà tím', 'Thùng 20 kg', 25, 340000],
                ['Cà chua', 'Thùng 20 kg', 9, 410000],
                ['Bí đỏ', 'Ký', 100, 14000],
                ['Khổ qua', 'Bịch 10 kg', 10, 150000],
            ]);
            $this->receiveAll($a1, $mai, $r1);

            // Sạp A2 nhận hàng cùng đêm rồi bỏ đó: phiếu quá hạn giá cho lái và ca chưa chốt.
            $this->at(-3, '21:30');
            $r5 = $this->receipt($a2, [['Cà tím', 'Thùng 20 kg', 10, 345000]]);
            $this->receiveAll($a2, $tam, $r5);

            // Hai ngày trước: vựa về giá cho lái, thương lái nhập giá vốn rồi hoàn tất phiếu đầu tiên.
            $this->at(-2, '07:40');
            $this->bao($a1, $mai, $r1, ['Cà tím' => 295000, 'Cà chua' => 365000, 'Bí đỏ' => 11500, 'Khổ qua' => 128000], cost: true);
            $adminReceipts->complete($admin, $r1);

            $this->at(-2, '08:30');
            $this->sell($sales, $a1, $mai, $customers['Quán cơm Út Mười'], [['Cà tím', 'Thùng 20 kg', 9, 340000], ['Bí đỏ', 'Ký', 15, 14000]], 'partial:1000000');
            $this->at(-2, '09:30');
            $debts->collect($a1, $hung, $customers['Quán cơm Út Mười']->id, 500000);
            $this->at(-2, '11:20');
            $this->sell($sales, $a1, $hung, $customers['Bếp cơm Bảy Thu'], [['Cà chua', 'Thùng 20 kg', 2, 410000]], 'full');

            // Phiếu thứ hai.
            $this->at(-2, '20:50');
            $r2 = $this->receipt($a1, [
                ['Bắp cải', 'Ký', 150, 12000],
                ['Xà lách', 'Thùng 15 kg', 6, 280000],
            ]);
            $this->receiveAll($a1, $hung, $r2);

            // Hôm qua.
            $this->at(-1, '06:05');
            $firstShift = $this->closeShift($shifts, $a1, $hung, [], [
                ['kind' => 'loading', 'amount' => 180000],
                ['kind' => 'freight', 'amount' => 250000],
                ['kind' => 'wage', 'amount' => 300000],
            ]);
            $this->at(-1, '08:15');
            $this->bao($a1, $mai, $r2, ['Bắp cải' => 9500, 'Xà lách' => 240000], cost: true);
            $adminReceipts->complete($admin, $r2);

            // Thương lái nhận đủ tiền ca đầu tiên và xác nhận. Ca chốt sáng nay còn chờ xác nhận.
            $this->at(-1, '09:40');
            $shifts->confirm($firstShift, $admin, $firstShift->dueAmount(), null);

            // Thương lái trả tiền một nhà cung cấp của phiếu đầu tiên; nhà cung cấp còn lại chưa trả.
            $this->at(-1, '09:00');
            $payables->markPaid($admin, [['receipt_id' => $r1->id, 'supplier_id' => $this->suppliers[0]->id]],
                MarketTime::today()->toDateString(), 'Chuyển khoản');

            $this->at(-1, '10:10');
            $this->sell($sales, $a1, $mai, null, [['Cà tím', 'Thùng 20 kg', 8, 335000], ['Xà lách', 'Thùng 15 kg', 4, 280000]], 'full');
            $this->at(-1, '11:05');
            $wrong = $debts->collect($a1, $mai, $customers['Quán cơm Út Mười']->id, 200000);

            // Một phiếu đã gửi cho vựa rồi bị hủy.
            $this->at(-1, '15:00');
            $cancelled = $this->receipt($a1, [['Khổ qua', 'Bịch 10 kg', 12, 150000]], 'Giao kèm chuyến tối');
            $this->at(-1, '16:00');
            $adminReceipts->cancel($admin, $cancelled, 'Nhà cung cấp hết hàng');

            $this->at(-1, '16:40');
            $debts->reverseCollection($a1, $mai, $wrong->id, 'Ghi nhầm khách');
            $this->at(-1, '20:35');
            $this->sell($sales, $a1, $hung, $customers['Quán cơm Út Mười'], [
                ['Cà tím', 'Thùng 20 kg', 4, 340000],
                ['Bắp cải', 'Ký', 100, 12000],
                ['Cà chua', 'Thùng 20 kg', 3, 410000],
            ], 'partial:1000000');

            // Phiếu thứ ba, Bắp cải về thiếu 20 kg: phiếu dừng ở Nhận thiếu hàng, chờ thương lái xác nhận.
            $this->at(-1, '21:40');
            $r3 = $this->receipt($a1, [
                ['Su su', 'Bịch 10 kg', 50, 95000],
                ['Cà tím', 'Thùng 20 kg', 30, 340000],
                ['Bắp cải', 'Ký', 400, 12000],
                ['Cà rốt', 'Bịch 10 kg', 40, 160000],
                ['Xà lách', 'Thùng 15 kg', 20, 280000],
                ['Hành lá', 'Bó', 300, 6000],
            ]);
            $this->receiveAll($a1, $mai, $r3, ['Bắp cải' => 380]);

            // Sáng nay: chốt ca hôm qua, có hao hụt, ca hôm nay tự mở.
            $this->at(0, '06:12');
            $this->closeShift($shifts, $a1, $hung, ['Bắp cải' => [4, 'Bóc lá ngoài'], 'Xà lách' => [2, 'Dập, bỏ']], [
                ['kind' => 'loading', 'amount' => 745000, 'note' => '2 lượt: 380 + 365'],
                ['kind' => 'freight', 'amount' => 490000],
                ['kind' => 'wage', 'amount' => 500000],
                ['kind' => 'other', 'name' => 'Đá lạnh', 'amount' => 40000, 'note' => '2 bao giữ rau'],
            ]);

            // Hai phiếu cho 20 sản phẩm thêm về sớm vào ca hôm nay: vựa nhận đủ, có giá cho lái và giá vốn, phiếu hoàn tất.
            $this->at(0, '06:30');
            $this->call(DemoMoreReceiptsSeeder::class);

            // Vựa về giá cho lái bốn dòng, thương lái mới nhập giá vốn hai dòng: còn dòng thiếu giá cho lái và dòng thiếu giá vốn.
            $this->at(0, '07:30');
            $this->bao($a1, $mai, $r3, ['Su su' => 80000, 'Cà tím' => 300000], cost: true);
            $this->bao($a1, $mai, $r3, ['Bắp cải' => 9000, 'Cà rốt' => 138000], cost: false);

            // Thương lái sửa giá cho lái vựa đã nhập: vựa nhận thông báo.
            $this->at(0, '08:02');
            $adminReceipts->setPrices($admin, $r3, [['line_id' => $this->lot($r3, 'Bắp cải')->receipt_line_id, 'bao_price' => 9500]]);

            $this->at(0, '08:20');
            $debts->collect($a1, $hung, $customers['Quán cơm Út Mười']->id, 500000);
            $adjustments->create($admin, $this->lot($r3, 'Cà tím')->id, 1, 'Kiểm lại: vựa đã nhận thêm một thùng');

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

            // Phiếu mới thương lái gửi trưa nay, vựa chưa nhận.
            $this->at(0, '13:05');
            $this->receipt($a1, [
                ['Su su', 'Bịch 10 kg', 50, 95000],
                ['Cà tím', 'Thùng 20 kg', 30, 340000],
                ['Bắp cải', 'Ký', 400, 12000],
                ['Cà rốt', 'Bịch 10 kg', 40, 160000],
                ['Xà lách', 'Thùng 15 kg', 20, 280000],
                ['Hành lá', 'Bó', 300, 6000],
            ], 'Hàng về khoảng 21 giờ');

            // Phiếu thương lái còn đang soạn, vựa chưa thấy.
            $this->at(0, '13:20');
            $this->receipt($a2, [['Su su', 'Bịch 10 kg', 10, 95000]], 'Đang soạn', send: false);

            // Thông báo trước 07:45 sáng nay coi như đã đọc, để hộp thư mẫu có cả tin đã đọc lẫn chưa đọc.
            $readBefore = $this->day->setTimeFromTimeString('07:45')->utc();
            DatabaseNotification::query()->where('created_at', '<', $readBefore)->update(['read_at' => $readBefore]);
        } finally {
            Date::setTestNow($previousNow);
        }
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

    /** Mỗi mẫu quyền một nhân viên thương lái: kế toán thấy mọi vựa, thủ kho chỉ Sạp A2, người chỉ xem chỉ Sạp A1. */
    private function wholesaleStaff(string $password, Stall $a1, Stall $a2): void
    {
        $people = [
            'warehouse' => ['Phạm Văn Kho', '0901555002', [$a2->id]],
            'accountant' => ['Đỗ Thị Thu', '0901555003', null],
            'viewer' => ['Võ Minh Quân', '0901555004', [$a1->id]],
        ];

        foreach ($people as $key => [$name, $phone, $stallIds]) {
            $template = CrmAccess::TEMPLATES[$key];
            $member = User::factory()->create(['name' => $name, 'email' => $key.'@example.com', 'password' => $password]);
            $member->forceFill([
                'role' => UserRole::WholesaleStaff,
                'phone' => $phone,
                'permission_template' => $key,
                'crm_permissions' => CrmAccess::normalize($template['levels'], $template['cost']),
                'can_view_cost' => $template['cost'],
                'stall_scope' => $stallIds === null ? 'all' : 'selected',
            ])->save();

            if ($stallIds !== null) {
                $member->scopedStalls()->sync($stallIds);
            }
        }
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
     * Khách sỉ của vựa, chưa ai có nợ.
     *
     * @return array<string, Customer>
     */
    private function customers(Stall $stall, User $user): array
    {
        $this->at(-3, '20:00');

        $rows = [
            'Quán cơm Út Mười' => '0908555214',
            'Quán phở Hồng' => '0902555761',
            'Bếp cơm Bảy Thu' => '0914555038',
            'Căn tin Nguyễn Du' => '0913555120',
            'Anh Sáu' => '0977555306',
            'Cô Lan bún bò' => '0986555417',
            'Quán Tư Lùn' => '0918555529',
            'Chị Hạnh' => '0939555472',
        ];

        $customers = [];

        foreach ($rows as $name => $phone) {
            $customers[$name] = Customer::create([
                'stall_id' => $stall->id,
                'name' => $name,
                'phone' => $phone,
                'created_by' => $user->id,
            ]);
        }

        return $customers;
    }

    private function at(int $dayOffset, string $time): void
    {
        Date::setTestNow($this->day->addDays($dayOffset)->setTimeFromTimeString($time));
    }

    /**
     * Thương lái lập phiếu, mặc định gửi luôn cho vựa. Các dòng lần lượt thuộc hai nhà cung cấp
     * nên mỗi phiếu nhiều dòng có hai khoản phải trả.
     *
     * @param  array<int, array{0: string, 1: string, 2: int, 3: int}>  $lines  [sản phẩm, quy cách, số lượng, giá bán mặc định]
     */
    private function receipt(Stall $stall, array $lines, ?string $note = null, bool $send = true): Receipt
    {
        $rows = [];

        foreach ($lines as $i => [$product, $label, $qty, $price]) {
            $rows[] = [
                'product_id' => $this->products[$product]->id,
                'supplier_id' => $this->suppliers[$i % count($this->suppliers)]->id,
                'packaging_id' => $this->packagings[$product.'|'.$label]->id,
                'expected_qty' => $qty,
                'default_sale_price' => $price,
            ];
        }

        return $this->adminReceipts->save($this->admin, null, [
            'stall_id' => $stall->id,
            'receipt_date' => MarketTime::today()->toDateString(),
            'note' => $note,
            'lines' => $rows,
        ], $send);
    }

    /**
     * @param  array<string, int>  $overrides  Tên sản phẩm => số thực nhận khi khác số trên phiếu.
     */
    private function receiveAll(Stall $stall, User $user, Receipt $receipt, array $overrides = []): void
    {
        $lines = $receipt->lines()->with('product')->get()->map(fn (ReceiptLine $line): array => [
            'line_id' => $line->id,
            'received_qty' => $overrides[$line->product->name] ?? $line->expected_qty / 1000,
            'default_sale_price' => $line->default_sale_price,
        ])->all();

        $this->receipts->receive($stall, $user, $receipt->id, $lines);
    }

    /**
     * Vựa về giá cho lái cho các sản phẩm nêu tên. Khi $cost bật, thương lái nhập luôn giá vốn bằng 85% giá cho lái.
     *
     * @param  array<string, int>  $prices  Tên sản phẩm => giá cho lái.
     */
    private function bao(Stall $stall, User $user, Receipt $receipt, array $prices, bool $cost): void
    {
        $lines = [];

        foreach ($prices as $product => $price) {
            $lines[] = ['line_id' => (int) $this->lot($receipt, $product)->receipt_line_id, 'bao_price' => $price];
        }

        $this->receipts->saveBaoPrices($stall, $user, $receipt->id, $lines);

        if ($cost) {
            $this->adminReceipts->setPrices($this->admin, $receipt, array_map(fn (array $line): array => [
                'line_id' => $line['line_id'],
                'cost_price' => (int) round($line['bao_price'] * 0.85, -2),
            ], $lines));
        }
    }

    /** Lô của một sản phẩm trên phiếu. */
    private function lot(Receipt $receipt, string $product): Lot
    {
        return Lot::query()->where('receipt_id', $receipt->id)->where('product_id', $this->products[$product]->id)->firstOrFail();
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
     * @param  array<int, array{kind: string, name?: string, amount: int, note?: string}>  $expenses  Các khoản vựa chi trong ca.
     */
    private function closeShift(ShiftService $shifts, Stall $stall, User $user, array $shrink, array $expenses = []): Shift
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

        return $shifts->close($stall, $user, $lines, $expenses)['closed'];
    }
}
