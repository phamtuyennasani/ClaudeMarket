<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ReceiptLine;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Crm\ReceiptAdminService;
use App\Services\ReceiptService;
use App\Support\MarketTime;
use Illuminate\Database\Seeder;

/**
 * Phiếu nhập mẫu cho 20 sản phẩm của {@see DemoMoreProductsSeeder}: thương lái gửi hai phiếu cho Sạp A1,
 * vựa nhận đủ và về giá cho lái, thương lái nhập giá vốn (85% giá cho lái) rồi hoàn tất. Xong thì mỗi sản phẩm
 * có một lô còn hàng, nên hiện ở màn Bán hàng của app vựa.
 *
 * Dựng bằng chính các service nghiệp vụ nên sổ kho, khoản phải trả nhà cung cấp và nhật ký phiếu đều khớp.
 * Hàng vào ca đang mở của Sạp A1 (chưa có ca thì mở ca mới), theo giờ lúc chạy.
 *
 * {@see MarketDemoSeeder} gọi seeder này trong kịch bản. Máy đã có dữ liệu thì chạy riêng, sau khi đã có
 * 20 sản phẩm:
 *
 *     php artisan db:seed --class=DemoMoreReceiptsSeeder
 *
 * Sản phẩm đã có lô ở Sạp A1 thì bỏ qua, nên chạy lại không nhập trùng.
 */
class DemoMoreReceiptsSeeder extends Seeder
{
    /**
     * Ghi chú phiếu => [tên sản phẩm => [quy cách, số lượng, giá bán mặc định, giá cho lái]], giá tính theo quy cách.
     *
     * @var array<string, array<string, array{0: string, 1: int, 2: int, 3: int}>>
     */
    public const RECEIPTS = [
        'Củ quả, gia vị về sớm' => [
            'Dưa leo' => ['Bao 20 kg', 15, 260000, 225000],
            'Bí xanh' => ['Bao 25 kg', 8, 300000, 255000],
            'Mướp' => ['Bịch 10 kg', 12, 150000, 128000],
            'Đậu cô ve' => ['Bịch 5 kg', 20, 125000, 106000],
            'Đậu bắp' => ['Bịch 5 kg', 16, 100000, 85000],
            'Ớt' => ['Bịch 5 kg', 10, 250000, 215000],
            'Chanh' => ['Bao 20 kg', 5, 400000, 340000],
            'Hành tây' => ['Bao 25 kg', 10, 450000, 385000],
            'Tỏi' => ['Bao 10 kg', 8, 450000, 390000],
            'Gừng' => ['Bao 10 kg', 6, 350000, 300000],
        ],
        'Củ, rau lá về sớm' => [
            'Khoai tây' => ['Bao 25 kg', 12, 500000, 430000],
            'Khoai lang' => ['Bao 25 kg', 10, 400000, 340000],
            'Củ cải trắng' => ['Bao 20 kg', 8, 200000, 168000],
            'Su hào' => ['Bao 20 kg', 6, 280000, 238000],
            'Cải thìa' => ['Bịch 10 kg', 12, 180000, 152000],
            'Rau muống' => ['Bó', 250, 5000, 4000],
            'Cải ngọt' => ['Bịch 10 kg', 12, 170000, 144000],
            'Bông cải xanh' => ['Thùng 10 kg', 8, 450000, 385000],
            'Súp lơ trắng' => ['Thùng 10 kg', 6, 400000, 340000],
            'Ngò rí' => ['Ký', 30, 40000, 33000],
        ],
    ];

    public function run(ReceiptAdminService $adminReceipts, ReceiptService $receipts): void
    {
        $stall = Stall::query()->where('code', 'A1')->first();
        $admin = User::query()->where('role', UserRole::Admin)->where('is_active', true)->orderBy('id')->first();
        $staff = $stall === null ? null : User::query()
            ->where('stall_id', $stall->id)
            ->where('role', UserRole::StallStaff)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
        $suppliers = Supplier::query()->where('is_active', true)->orderBy('id')->limit(2)->get();

        if ($stall === null || $admin === null || $staff === null || $suppliers->isEmpty()) {
            $this->command?->warn('Chưa có Sạp A1, thương lái, nhân viên vựa hoặc nhà cung cấp: chạy MarketDemoSeeder trước.');

            return;
        }

        $done = [];

        foreach (self::RECEIPTS as $note => $items) {
            $products = Product::query()->whereIn('name', array_keys($items))->with('packagings')->get()->keyBy('name');
            $rows = [];

            foreach ($items as $name => [$label, $qty, $price]) {
                $product = $products->get($name);
                $packaging = $product?->packagings->firstWhere('label', $label);
                // Chưa có sản phẩm (chưa chạy DemoMoreProductsSeeder) hoặc vựa đã có lô: không nhập lại.
                if ($product === null || $packaging === null
                    || Lot::query()->where('stall_id', $stall->id)->where('product_id', $product->id)->exists()) {
                    continue;
                }

                $rows[] = [
                    'product_id' => $product->id,
                    // Các dòng lần lượt thuộc hai nhà cung cấp, như các phiếu mẫu khác.
                    'supplier_id' => $suppliers[count($rows) % $suppliers->count()]->id,
                    'packaging_id' => $packaging->id,
                    'expected_qty' => $qty,
                    'default_sale_price' => $price,
                ];
            }

            if ($rows === []) {
                continue;
            }

            $receipt = $adminReceipts->save($admin, null, [
                'stall_id' => $stall->id,
                'receipt_date' => MarketTime::today()->toDateString(),
                'note' => $note,
                'lines' => $rows,
            ], true);

            $lines = $receipt->lines()->with('product')->get();
            $receipts->receive($stall, $staff, $receipt->id, $lines->map(fn (ReceiptLine $line): array => [
                'line_id' => $line->id,
                'received_qty' => $line->expected_qty / 1000,
                'default_sale_price' => $line->default_sale_price,
            ])->all());

            $bao = $lines->map(fn (ReceiptLine $line): array => [
                'line_id' => $line->id,
                'bao_price' => $items[$line->product->name][3],
            ])->all();
            $receipts->saveBaoPrices($stall, $staff, $receipt->id, $bao);
            $adminReceipts->setPrices($admin, $receipt, array_map(fn (array $line): array => [
                'line_id' => $line['line_id'],
                'cost_price' => (int) round($line['bao_price'] * 0.85, -2),
            ], $bao));
            $adminReceipts->complete($admin, $receipt);

            $done[] = $receipt->refresh()->code.' ('.count($rows).' sản phẩm)';
        }

        $this->command?->info($done === []
            ? 'Các sản phẩm mẫu thêm đã có hàng ở Sạp A1 (hoặc chưa có sản phẩm), không tạo phiếu mới.'
            : 'Đã nhập và hoàn tất phiếu cho Sạp A1: '.implode(', ', $done).'.');
    }
}
