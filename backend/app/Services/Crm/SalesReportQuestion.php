<?php

namespace App\Services\Crm;

use App\Enums\ShiftSlot;
use App\Models\Product;
use App\Models\User;
use App\Support\MarketTime;
use App\Support\NameMatch;
use App\Support\VietText;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Bộ lọc đã được CRM xác minh. Không diễn giải câu chữ của người dùng ở đây. */
final readonly class SalesReportQuestion
{
    public const METRICS = [
        'base_qty' => 'Lượng bán',
        'revenue' => 'Doanh thu',
        'orders_count' => 'Số đơn',
        'profit' => 'Lợi nhuận vựa',
        'net_profit' => 'Lãi sau chi phí',
        'sales_paid' => 'Khách trả lúc mua',
        'collected' => 'Tiền đã thu',
        'net_collected' => 'Tiền thực tế',
        'debt_collected' => 'Thu nợ cũ',
        'new_debt' => 'Nợ phát sinh',
        'expenses_total' => 'Chi phí phát sinh',
        'cash_collected' => 'Thu tiền mặt',
        'transfer_collected' => 'Thu chuyển khoản',
        'cash_refunded' => 'Tiền trả lại khách',
    ];

    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?int $stallId,
        public string $scope,
        public ?ShiftSlot $slot,
        public string $group,
        public string $metric,
        public bool $ascending,
        public bool $ranked,
        public ?int $limit,
        public ?string $product,
        public ?string $unit,
        public ?string $customer,
        public ?int $productId,
    ) {}

    /**
     * @param  array<string, mixed>  $args
     * @param  array<string, mixed>  $previous
     */
    public static function fromTool(User $user, string $tool, array $args, array $previous): self
    {
        $group = ReportTools::GROUPS[$tool];
        if ($args['mode'] === 'new') {
            $previous = [];
        } elseif ($previous === []) {
            self::ask('Mình chưa có báo cáo trước để lọc tiếp. Bạn muốn xem số liệu gì?');
        }

        $productId = isset($args['product']) ? null : ($previous['product_id'] ?? null);
        if (isset($args['previous_position'])) {
            if (($previous['group'] ?? null) !== 'product' || isset($args['product']) || ! in_array($group, ['stock', 'product'], true)) {
                ReportTools::invalid();
            }
            $ids = $previous['positions'][$args['previous_position']] ?? [];
            $unit = self::filter($args['unit'] ?? null);
            $products = Product::query()->whereKey($ids)->get(['id', 'name', 'base_unit'])
                ->filter(fn (Product $product) => ! $unit || VietText::fold($product->base_unit) === $unit);
            if ($products->count() !== 1) {
                $message = $products->isEmpty()
                    ? 'Mình chưa xác định được mặt hàng ở vị trí này. Bạn cho mình tên hàng nhé?'
                    : 'Bảng vừa rồi xếp riêng từng đơn vị. Bạn muốn xem mặt hàng ở nhóm đơn vị nào?';
                throw ValidationException::withMessages(['question' => $message, 'previous_position' => $message]);
            }
            $product = $products->firstOrFail();
            $productId = $product->id;
            $args['product'] = $product->name;
            if ($group === 'stock') {
                $previous = ['group' => 'stock', 'stall_id' => $previous['stall_id']];
            }
        }

        $snapshot = in_array($group, ['stock', 'debt'], true);
        if ($previous && $group !== $previous['group']) {
            if ($snapshot || in_array($previous['group'], ['stock', 'debt'], true) || $previous['product'] || $previous['unit']) {
                self::ask('Mình chưa áp dụng được bộ lọc cũ cho báo cáo này. Bạn nhắn lại các điều kiện muốn giữ nhé.');
            }
        }
        [$from, $to] = $snapshot ? [MarketTime::today(), MarketTime::today()] : ReportPeriod::resolve($args, $previous);
        $stalls = CrmAccess::stalls($user);
        $stallId = $previous['stall_id'] ?? null;
        if ($group === 'debt' && isset($args['customer'])) {
            [$args['customer'], $place] = AssistantNames::labelled($user, $args['customer']);
            $stallId = $place ?? $stallId;
        }
        if (isset($args['stall'])) {
            $name = VietText::fold($args['stall']);
            $stallId = null;
            if ($name !== 'all') {
                $matches = NameMatch::places($name, array_map(static fn (array $stall): array => [$stall['code'], $stall['name']], array_column($stalls, null, 'id')));
                if (count($matches) !== 1) {
                    self::ask('Mình chưa tìm được đúng vựa trong phạm vi bạn được xem. Bạn kiểm tra giúp mình mã vựa nhé.', 'stall');
                }
                $stallId = $matches[0];
            }
        }
        $scope = 'Tất cả vựa được xem';
        if ($stallId !== null) {
            $code = array_column($stalls, 'code', 'id')[$stallId] ?? null;
            if ($code === null) {
                self::ask('Vựa này nằm ngoài phạm vi bạn được xem.');
            }
            $scope = 'Vựa '.$code;
        }
        $metric = match ($group) {
            'stock' => 'stock_qty',
            'debt' => 'debt_balance',
            default => $args['metric'] ?? $previous['metric'] ?? ReportTools::clarify('metric'),
        };
        $spec = ReportTools::available($user)[$tool]['function']['parameters']['properties'] ?? null;
        abort_if(! $spec, 403);
        if (! $snapshot && ! in_array($metric, $spec['metric']['enum'], true)) {
            ReportTools::clarify('metric');
        }
        $slot = $args['slot'] ?? $previous['slot'] ?? 'all';
        $limit = $group === 'summary' ? null : ($args['limit'] ?? $previous['limit'] ?? null);
        $ascending = isset($args['order']) ? $args['order'] === 'asc' : ($previous['ascending'] ?? false);
        $ranked = isset($args['order']) || $limit !== null || ($previous['ranked'] ?? false);

        return new self($from, $to, $stallId, $scope, $slot === 'all' ? null : ShiftSlot::from($slot),
            $group, $metric, $ascending, $ranked, $limit,
            self::filter($args['product'] ?? $previous['product'] ?? null),
            ($args['unit'] ?? null) === 'all' ? null : ($args['unit'] ?? $previous['unit'] ?? null),
            self::filter($args['customer'] ?? $previous['customer'] ?? null),
            $productId);
    }

    private static function filter(?string $value): ?string
    {
        if ($value === null || $value === 'all') {
            return null;
        }
        $folded = VietText::fold($value);
        if ($folded === '') {
            ReportTools::invalid();
        }

        return $folded;
    }

    /** @param  string|null  $unmatched  Loại tên chưa khớp (product, customer, stall). Lượt đọc kết quả cho AI xem tên gần giống rồi tra lại. */
    public static function ask(string $message, ?string $unmatched = null): never
    {
        throw ValidationException::withMessages(['question' => $message] + ($unmatched === null ? [] : ['unmatched' => $unmatched]));
    }
}
