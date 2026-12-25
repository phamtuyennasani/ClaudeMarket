<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Lot;
use App\Models\LotRepack;
use App\Models\ProductPackaging;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Phân lại hàng của một lô: hàng để vài ngày có trái hư thì bỏ phần hư, phần còn lại đóng sang quy cách khác
 * (thùng 20 kg thành bịch 5 kg) với giá bán riêng.
 *
 * Vẫn là lô cũ: tồn tính theo đơn vị gốc, tiền nhà cung cấp và giá cho lái tính theo quy cách nhập nên không đổi.
 * Quy cách mới chỉ thuộc lô này. Phần hư ghi hao hụt ngay vào ca đang mở và trừ vào lợi nhuận của vựa.
 */
class RepackService
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly StockService $stock,
    ) {}

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            // Phần hư theo đơn vị gốc, 0 là không có hàng hư.
            'spoiled_qty' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn (): bool => (float) request()->input('spoiled_qty', 0) > 0)],
            // Không gửi là chỉ ghi hàng hư, cách bán giữ nguyên.
            'packaging' => ['nullable', 'array'],
            'packaging.unit_name' => ['required_with:packaging', 'string', 'max:20'],
            'packaging.base_qty' => ['required_with:packaging', 'numeric', 'gt:0', 'max:100000'],
            'packaging.sale_price' => ['required_with:packaging', 'integer', 'min:1', 'max:1000000000'],
            // true: cả phần còn lại đã sang quy cách mới. false: lô vẫn còn hàng theo quy cách cũ.
            'whole' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Tên trường trong câu báo lỗi.
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'spoiled_qty' => 'số lượng hư', 'note' => 'lý do hư',
            'packaging.unit_name' => 'tên quy cách', 'packaging.base_qty' => 'khối lượng một quy cách', 'packaging.sale_price' => 'giá bán',
        ];
    }

    /**
     * @param  array{spoiled_qty?: int|float|string|null, note?: string|null, packaging?: array{unit_name: string, base_qty: int|float|string, sale_price: int|string}|null, whole?: bool|int|string|null}  $data
     */
    public function create(User $actor, int $stallId, int $lotId, array $data): LotRepack
    {
        return DB::transaction(function () use ($actor, $stallId, $lotId, $data) {
            // Khóa ca của vựa trước rồi mới khóa lô, cùng thứ tự với bán hàng và chốt ca.
            $lot = Lot::query()->where('stall_id', $stallId)->with('stall')->find($lotId);
            if ($lot === null) {
                throw new DomainException('Không tìm thấy lô này.', 'LOT_NOT_FOUND', 404);
            }
            $shift = $this->shifts->current($lot->stall, lock: true);
            $lot = Lot::query()->whereKey($lotId)->lockForUpdate()->with(['product', 'supplier', 'receipt', 'packagings'])->firstOrFail();

            $before = $lot->remaining_qty;
            if ($before <= 0) {
                throw DomainException::conflict('Lô đã hết hàng nên không phân lại được nữa.', 'LOT_EMPTY');
            }

            $spoiled = max(Qty::milli($data['spoiled_qty'] ?? 0), 0);
            $note = trim((string) ($data['note'] ?? ''));
            $input = $data['packaging'] ?? null;
            $base = $lot->product->base_unit;

            if ($spoiled === 0 && $input === null) {
                throw DomainException::invalid('Nhập số hàng hư hoặc quy cách mới.', 'REPACK_EMPTY');
            }
            if ($spoiled > $before) {
                throw DomainException::conflict(
                    sprintf('%s chỉ còn %s %s trên sổ, số hư không được nhiều hơn.', $lot->productLabel(), self::fmt($before), $base),
                    'LOT_INSUFFICIENT',
                    ['lot_id' => $lot->id, 'remaining_qty' => Qty::num($before)],
                );
            }
            if ($spoiled > 0 && $note === '') {
                throw DomainException::invalid('Có hàng hư thì phải ghi lý do.', 'SHRINK_NOTE_REQUIRED', ['lot_id' => $lot->id]);
            }

            $after = $before - $spoiled;
            $saleBefore = $lot->saleUnit();
            $packaging = $input === null ? null : $this->packaging($lot, $input, $after, (bool) ($data['whole'] ?? true));

            $repack = LotRepack::create([
                'stall_id' => $lot->stall_id,
                'lot_id' => $lot->id,
                'shift_id' => $shift->id,
                'user_id' => $actor->id,
                'before_qty' => $before,
                'spoiled_qty' => $spoiled,
                'after_qty' => $after,
                'is_whole' => $packaging !== null && (bool) ($data['whole'] ?? true),
                'note' => $note === '' ? null : $note,
            ] + ($packaging ?? []));

            $this->stock->adjust($lot, -$spoiled, StockMovementType::Shrinkage, $shift, $actor, $repack, $repack->note);
            $lot->load('packagings');

            $this->record($actor, $lot, $repack, $saleBefore);

            return $repack;
        });
    }

    /**
     * Giá bán của quy cách riêng của lô, hoặc giá mặc định của lô khi $packagingId trống hay là quy cách nhập.
     * Lô phải đã khóa. Trả về giá trước khi đổi.
     */
    public static function setPrice(Lot $lot, ?int $packagingId, int $price): ?int
    {
        if ($packagingId === null || $packagingId === $lot->packaging_id) {
            $before = $lot->default_sale_price;
            $lot->default_sale_price = $price;
            $lot->save();

            return $before;
        }

        $packaging = $lot->packagings->firstWhere('id', $packagingId);
        if ($packaging === null) {
            throw DomainException::invalid('Lô này không có quy cách đó.', 'PACKAGING_INVALID', ['lot_id' => $lot->id]);
        }

        $before = $packaging->sale_price;
        $packaging->sale_price = $price;
        $packaging->save();

        return $before;
    }

    /**
     * Ghi quy cách mới của lô và trả về phần chụp lại cho lần phân hàng. Trùng quy cách nhập của lô thì chỉ đổi giá
     * bán mặc định: lô quay về bán như lúc nhập. Trùng quy cách riêng đã có thì cập nhật giá.
     *
     * @param  array{unit_name: string, base_qty: int|float|string, sale_price: int|string}  $input
     * @return array{packaging_id: int|null, packaging_label: string, unit_name: string, unit_base_qty: int, sale_price: int}
     */
    private function packaging(Lot $lot, array $input, int $after, bool $whole): array
    {
        $unit = trim($input['unit_name']);
        $factor = Qty::milli($input['base_qty']);
        $price = (int) $input['sale_price'];

        if ($unit === '' || $factor <= 0) {
            throw DomainException::invalid('Nhập tên quy cách và khối lượng một quy cách.', 'PACKAGING_INVALID');
        }
        if ($factor > $after) {
            throw DomainException::invalid(
                sprintf('Lô chỉ còn %s %s sau khi bỏ hàng hư, không đủ một %s.', self::fmt($after), $lot->product->base_unit, mb_strtolower($unit)),
                'PACKAGING_TOO_BIG',
                ['after_qty' => Qty::num($after)],
            );
        }

        $same = fn (string $name, int $base): bool => mb_strtolower($name) === mb_strtolower($unit) && $base === $factor;
        $snapshot = ['unit_name' => $unit, 'unit_base_qty' => $factor, 'sale_price' => $price];

        $current = $lot->packagings->first(fn (ProductPackaging $p): bool => $same($p->unit_name, $p->base_qty));

        // Phân hết thì quy cách mới thay chỗ quy cách đang bày bán; phân một phần thì giữ nguyên.
        if ($whole) {
            $lot->packagings()->update(['is_lot_default' => false]);
        }

        if ($same($lot->unit_name, $lot->unit_base_qty)) {
            self::setPrice($lot, null, $price);

            return ['packaging_id' => $lot->packaging_id, 'packaging_label' => $lot->packaging_label] + $snapshot;
        }

        $label = Str::ucfirst($unit).($factor === Qty::SCALE ? '' : ' '.self::fmt($factor).' '.$lot->product->base_unit);
        $packaging = $current?->refresh() ?? new ProductPackaging(['product_id' => $lot->product_id, 'lot_id' => $lot->id]);
        $packaging->fill(['label' => $label, 'unit_name' => $unit, 'base_qty' => $factor, 'sale_price' => $price]);
        if ($whole) {
            $packaging->is_lot_default = true;
        }
        $packaging->save();

        return ['packaging_id' => $packaging->id, 'packaging_label' => $packaging->label] + $snapshot;
    }

    /** @param  array{unit_name: string, unit_base_qty: int, price: int|null}  $saleBefore */
    private function record(User $actor, Lot $lot, LotRepack $repack, array $saleBefore): void
    {
        $base = $lot->product->base_unit;
        $spoiled = $repack->spoiled_qty > 0 ? 'bỏ hư '.self::fmt($repack->spoiled_qty).' '.$base : null;
        $packed = $repack->packaging_label === null ? null
            : ($repack->is_whole ? 'phân hết sang ' : 'phân thêm ').$repack->packaging_label
                .', giá '.number_format((int) $repack->sale_price, 0, ',', '.').'đ một '.mb_strtolower((string) $repack->unit_name);
        $what = implode(', ', array_filter([$spoiled, $packed]));

        Activity::log($lot->stall_id, $actor, 'lot.repacked', $repack, [
            'lot_id' => $lot->id,
            'spoiled_qty' => Qty::num($repack->spoiled_qty),
            'after_qty' => Qty::num($repack->after_qty),
            'packaging_label' => $repack->packaging_label,
            'sale_price' => $repack->sale_price,
            'whole' => $repack->is_whole,
            'note' => $repack->note,
        ], ($lot->code ?? 'Lô '.$lot->id).', '.$lot->product->name,
            self::fmt($repack->before_qty).' '.$base.', bán theo '.mb_strtolower($saleBefore['unit_name']),
            self::fmt($repack->after_qty).' '.$base.', '.$what.($repack->note === null ? '' : '. Lý do: '.$repack->note));

        // Thương lái làm thay thì báo cho vựa; vựa tự làm thì đã có nhật ký và báo cáo hao hụt trên CRM.
        if (! $actor->isStallStaff()) {
            Notifier::stall($lot->stall_id, 'lot.repacked', 'Thương lái phân lại hàng',
                sprintf('%s%s: %s. Còn %s %s.', $lot->productLabel(), $lot->receipt === null ? '' : ', '.$lot->receipt->code,
                    $what, self::fmt($repack->after_qty), $base),
                ['lot_id' => $lot->id, 'receipt_id' => $lot->receipt_id]);
        }
    }

    private static function fmt(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / Qty::SCALE, 3, ',', '.'), '0'), ',');
    }
}
