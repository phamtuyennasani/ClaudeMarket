<?php

namespace App\Services\Crm;

use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Phiếu chỉ có một dòng cho mỗi cặp sản phẩm và nhà cung cấp. Giữ từng phần cho tới khi người dùng chọn cách xử lý. */
final class AssistantReceiptPlan
{
    /** @return array{array<string,mixed>,list<string>,array<mixed>} */
    public static function prepare(User $user, Request $r, string $target, bool $lock): array
    {
        $price = ['nullable', 'integer', 'min:0', 'max:1000000000'];
        $data = $r->validate([
            'receipt_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
            'stall_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:500'],
            'duplicate_handling' => ['sometimes', 'string', 'in:combine_equal,separate'],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'lines.*' => ['array:product_id,supplier_id,packaging_id,expected_qty,default_sale_price,bao_price,cost_price,note,learn'],
            'lines.*.learn' => ['sometimes', 'array:ticket,fields', 'required_array_keys:ticket,fields'],
            'lines.*.learn.ticket' => ['sometimes', 'required', 'string', 'max:5000'],
            'lines.*.learn.fields' => ['sometimes', 'required', 'array', 'list', 'min:1', 'max:3'],
            'lines.*.learn.fields.*' => ['required', 'string', 'in:product,supplier,packaging'],
            'lines.*.product_id' => ['required', 'integer'], 'lines.*.supplier_id' => ['required', 'integer'],
            'lines.*.packaging_id' => ['required', 'integer'], 'lines.*.expected_qty' => ['required', 'numeric', 'min:0.001', 'max:1000000', 'decimal:0,3'],
            'lines.*.default_sale_price' => $price, 'lines.*.bao_price' => $price,
            'lines.*.cost_price' => CrmAccess::seesCost($user) ? $price : ['prohibited'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
        ], [], ['lines.*.product_id' => 'sản phẩm', 'lines.*.supplier_id' => 'nhà cung cấp', 'lines.*.packaging_id' => 'quy cách', 'lines.*.expected_qty' => 'số lượng']);
        $lines = $data['lines'];
        $products = Product::query()->whereKey(array_column($lines, 'product_id'))->where('is_active', true)->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $suppliers = Supplier::query()->whereKey(array_column($lines, 'supplier_id'))->where('is_active', true)->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $packs = ProductPackaging::query()->whereKey(array_column($lines, 'packaging_id'))->where('is_active', true)->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $mode = $data['duplicate_handling'] ?? null;
        $batches = $slots = $choices = [];
        foreach ($lines as $i => $line) {
            $p = $products->get((int) $line['product_id']);
            $s = $suppliers->get((int) $line['supplier_id']);
            $k = $packs->get((int) $line['packaging_id']);
            if (! $p || ! $s || ! $k || $k->product_id !== $p->id || $k->base_qty <= 0) {
                self::invalid('Dòng '.($i + 1).' cần sản phẩm, nhà cung cấp và quy cách hợp lệ.');
            }
            if (isset($line['learn'])) {
                array_push($choices, ...AssistantReceiptMemory::choices($user, $line['learn'], $p, $s, $k));
                unset($line['learn']);
            }
            $pair = $p->id.'-'.$s->id;
            if (isset($slots[$pair]) && $mode === null) {
                self::invalid('Dòng '.($i + 1).' trùng sản phẩm và nhà cung cấp. Bạn chọn gộp các phần cùng quy cách và giá hoặc tách thành nhiều phiếu nhé.');
            }
            $signature = $mode === 'combine_equal'
                ? implode('/', [$k->id, $line['default_sale_price'] ?? '', $line['bao_price'] ?? '', $line['cost_price'] ?? ''])
                : (string) $i;
            $slots[$pair][$signature] ??= count($slots[$pair] ?? []);
            $index = $slots[$pair][$signature];
            $batches[$index][$pair]['product'] = $p;
            $batches[$index][$pair]['supplier'] = $s;
            $batches[$index][$pair]['pack'] = $k;
            $batches[$index][$pair]['parts'][] = $line;
        }

        $count = count($batches);
        $date = implode('/', array_reverse(explode('-', $data['receipt_date'])));
        $summary = [];
        $drafts = [];
        foreach ($batches as $index => $pairs) {
            $heading = $count === 1 ? 'Lưu nháp' : 'Phiếu nháp '.($index + 1).'/'.$count;
            $summary[] = $heading.' · '.$target.' · '.$date;
            $items = [];
            foreach ($pairs as ['product' => $p, 'supplier' => $s, 'pack' => $k, 'parts' => $parts]) {
                $line = count($parts) > 1 ? self::combine($parts, $k->unit_name, $p->name.' · '.$s->name) : $parts[0];
                $items[] = $line;
                $amount = Qty::milli($line['expected_qty']);
                $detail = count($items).'. '.$p->name.' · '.$s->code.' '.$s->name."\n".self::quantity($amount).' × '.$k->label.' ('.self::quantity($k->base_qty).' '.$p->base_unit.'/'.$k->unit_name.') = '.self::quantity(Qty::toBase($amount, $k->base_qty)).' '.$p->base_unit;
                foreach (['default_sale_price' => 'Giá bán', 'bao_price' => 'Giá báo', 'cost_price' => 'Giá vốn'] as $field => $label) {
                    if (isset($line[$field])) {
                        $detail .= "\n".$label.' '.number_format($line[$field], 0, ',', '.').'đ';
                    }
                }
                if (isset($line['note'])) {
                    $detail .= "\n".$line['note'];
                }
                $summary[] = $detail;
            }
            if (isset($data['note'])) {
                $summary[] = $data['note'];
            }
            $drafts[] = $items;
        }
        unset($data['lines']);
        $data['drafts'] = $drafts;
        if ($choices) {
            $data['learning'] = AssistantReceiptMemory::plan($user, $choices, $lock);
        }

        return [$data, $summary, []];
    }

    /**
     * @param  non-empty-list<array<string,mixed>>  $parts
     * @return array<string,mixed>
     */
    private static function combine(array $parts, string $unit, string $name): array
    {
        $line = $parts[0];
        $sum = 0;
        $detail = [];
        foreach ($parts as $part) {
            $amount = Qty::milli($part['expected_qty']);
            $sum += $amount;
            $detail[] = trim(self::quantity($amount).' '.$unit.' '.($part['note'] ?? ''));
        }
        $line['expected_qty'] = Qty::dec($sum);
        $line['note'] = implode(' + ', $detail);
        if ($sum > 1000000 * Qty::SCALE || mb_strlen($line['note']) > 500) {
            self::invalid('Số lượng hoặc ghi chú của '.$name.' vượt giới hạn một dòng. Bạn chọn tách phiếu để giữ đủ chi tiết nhé.');
        }

        return $line;
    }

    private static function quantity(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / Qty::SCALE, 3, ',', '.'), '0'), ',');
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['draft' => $message]);
    }
}
