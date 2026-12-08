<?php

namespace App\Http\Controllers\Crm\Catalog;

use App\Http\Controllers\Crm\CrmController;
use App\Models\Supplier;
use App\Services\Activity;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\PayableService;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * T22 Nhà cung cấp và H04 thêm, sửa. Danh mục dùng chung cho mọi sạp.
 * Số tiền chưa trả chỉ hiện với người xem được Công nợ nhà cung cấp, và chỉ tính phiếu của sạp trong phạm vi.
 */
class SupplierController extends CrmController
{
    public function __construct(private readonly PayableService $payables) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $raw = $request->string('q')->toString();
        $q = VietText::fold($raw);
        $digits = VietText::phone($raw);
        $status = $request->string('status')->toString();

        $suppliers = Supplier::query()
            ->when($q !== '', fn ($b) => $b->where(function ($w) use ($q, $digits) {
                $w->where('search_name', 'like', '%'.$q.'%')->orWhere('code', 'like', '%'.$q.'%');
                if ($digits !== null) {
                    $w->orWhere('phone', 'like', '%'.$digits.'%');
                }
            }))
            ->when($status === 'active', fn ($b) => $b->where('is_active', true))
            ->when($status === 'stopped', fn ($b) => $b->where('is_active', false))
            ->orderBy('name')
            ->get();

        $unpaid = null;
        if (CrmAccess::canView($user, 'payables')) {
            $unpaid = CrmAccess::scope($this->payables->query(), $user, 'receipts.stall_id')->whereNull('sp.id')->get()->groupBy('supplier_id');
        }

        return Inertia::render('crm/catalog/Suppliers', [
            'suppliers' => $suppliers->map(function (Supplier $s) use ($unpaid): array {
                $row = [
                    'id' => $s->id,
                    'code' => $s->code,
                    'name' => $s->name,
                    'phone' => $s->phone,
                    'address' => $s->address,
                    'note' => $s->note,
                    'is_active' => $s->is_active,
                ];

                if ($unpaid !== null) {
                    $items = $unpaid->get($s->id, collect());
                    $ready = $items->filter(fn (\stdClass $r): bool => (int) $r->missing_cost === 0);
                    $row['unpaid_count'] = $items->count();
                    $row['unpaid_amount'] = (int) round((float) $ready->sum('amount'));
                    // Khoản còn dòng thiếu giá vốn chưa tính được tiền, đếm riêng để không hiểu nhầm là 0 đồng.
                    $row['waiting_count'] = $items->count() - $ready->count();
                }

                return $row;
            })->all(),
            // Mã sẽ cấp cho nhà cung cấp kế tiếp, hiện ở đầu hộp thêm mới.
            'next_code' => Supplier::nextCode(),
            'filters' => $this->filters($request, ['q', 'status']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $supplier = DB::transaction(function () use ($data, $request): Supplier {
            $supplier = Supplier::create(['code' => Supplier::nextCode()] + $data);
            Activity::log(null, $this->user($request), 'supplier.created', $supplier, [], $supplier->code.', '.$supplier->name);

            return $supplier;
        });

        return back()->with('success', 'Đã thêm nhà cung cấp '.$supplier->name.'.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $before = $supplier->name;
        $supplier->fill($this->validated($request, $supplier))->save();
        Activity::log(null, $this->user($request), 'supplier.updated', $supplier, [], $supplier->code.', '.$supplier->name, $before, $supplier->name);

        return back()->with('success', 'Đã lưu nhà cung cấp '.$supplier->name.'.');
    }

    /** Ngừng nhà cung cấp: không chọn được trên phiếu mới, công nợ cũ vẫn theo dõi bình thường. */
    public function stop(Request $request, Supplier $supplier): RedirectResponse
    {
        return $this->setActive($request, $supplier, false);
    }

    public function reopen(Request $request, Supplier $supplier): RedirectResponse
    {
        return $this->setActive($request, $supplier, true);
    }

    private function setActive(Request $request, Supplier $supplier, bool $active): RedirectResponse
    {
        if ($supplier->is_active !== $active) {
            $supplier->forceFill(['is_active' => $active])->save();
            Activity::log(null, $this->user($request), $active ? 'supplier.reopened' : 'supplier.stopped', $supplier, [], $supplier->code.', '.$supplier->name,
                $active ? 'Đã ngừng' : 'Đang dùng', $active ? 'Đang dùng' : 'Đã ngừng');
        }

        return back()->with('success', ($active ? 'Đã mở lại nhà cung cấp ' : 'Đã ngừng nhà cung cấp ').$supplier->name.'.');
    }

    /** @return array{name: string, phone: string|null, address: string|null, note: string|null} */
    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        /** @var array{name: string, phone?: string|null, address?: string|null, note?: string|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{8,30}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $name = trim((string) preg_replace('/\s+/u', ' ', $data['name']));
        $twin = Supplier::query()->where('search_name', VietText::fold($name))
            ->when($supplier !== null, fn ($b) => $b->whereKeyNot($supplier->id))->first();
        if ($twin !== null) {
            throw ValidationException::withMessages(['name' => 'Đã có nhà cung cấp '.$twin->name.' ('.$twin->code.').']);
        }

        return [
            'name' => $name,
            'phone' => VietText::phone($data['phone'] ?? null),
            'address' => $data['address'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }
}
