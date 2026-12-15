<?php

namespace App\Http\Controllers\Crm\Catalog;

use App\Enums\ShiftMode;
use App\Enums\ShiftStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Crm\CrmController;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\Shift;
use App\Models\Stall;
use App\Services\Activity;
use App\Services\Crm\CrmAccess;
use App\Services\ShiftService;
use App\Support\Banks;
use App\Support\MarketTime;
use App\Support\VietText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** T19 Vựa: H01 thêm và sửa, H15 ngừng, mở lại. */
class StallController extends CrmController
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $q = VietText::fold($request->string('q')->toString());

        $stalls = CrmAccess::scope(Stall::query(), $user, 'id')
            ->withCount(['users as staff_count' => fn ($b) => $b->where('is_active', true)])
            ->orderBy('code')
            ->get()
            ->filter(fn (Stall $s): bool => $q === '' || str_contains(VietText::fold($s->code.' '.$s->name), $q))
            ->values();
        $ids = $stalls->modelKeys();

        $open = Shift::query()->whereIn('stall_id', $ids)->where('status', ShiftStatus::Open)->orderBy('id')->get()->keyBy('stall_id');
        $busy = ShiftService::withTransactionsQuery()->whereIn('id', $open->pluck('id'))->pluck('id')->flip();
        $lots = Lot::query()->toBase()->whereIn('stall_id', $ids)->where('remaining_qty', '>', 0)
            ->groupBy('stall_id')->selectRaw('stall_id, COUNT(*) as c')->pluck('c', 'stall_id');
        // Công nợ khách chỉ đưa ra cho người xem được Khách của vựa; người khác nhận null.
        $seesDebt = CrmAccess::canView($user, 'customers');
        $debts = $seesDebt
            ? Customer::query()->toBase()->whereIn('stall_id', $ids)->where('debt_balance', '>', 0)
                ->groupBy('stall_id')->selectRaw('stall_id, COUNT(*) as c, SUM(debt_balance) as d')->get()->keyBy('stall_id')
            : collect();

        return Inertia::render('crm/catalog/Stalls', [
            'stalls' => $stalls->map(function (Stall $stall) use ($open, $busy, $lots, $debts, $seesDebt): array {
                /** @var Shift|null $shift */
                $shift = $open->get($stall->id);

                return [
                    'id' => $stall->id,
                    'code' => $stall->code,
                    'name' => $stall->name,
                    'note' => $stall->note,
                    'bank_bin' => $stall->bank_bin,
                    'bank_account_no' => $stall->bank_account_no,
                    'bank_account_name' => $stall->bank_account_name,
                    // Số ca mỗi ngày đang chọn; pending_from khác null khi lần đổi chưa tới ngày áp dụng.
                    'shift_mode' => $stall->shift_mode->value,
                    'shift_mode_pending_from' => $this->shifts->modePending($stall, $shift) ? $stall->shift_mode_from?->toDateString() : null,
                    // Đổi lúc này thì áp dụng từ ngày này.
                    'shift_mode_change_from' => $this->shifts->sellingDay($stall, $shift)->addDay()->toDateString(),
                    'created_at' => MarketTime::iso($stall->created_at),
                    'is_active' => $stall->is_active,
                    'staff_count' => (int) $stall->getAttribute('staff_count'),
                    'open_shift' => $shift === null ? null : [
                        'id' => $shift->id,
                        'work_date' => $shift->work_date->format('Y-m-d'),
                        'label' => $shift->shortLabel(),
                        'is_due' => $shift->isDue(),
                        'has_transactions' => $busy->has($shift->id),
                    ],
                    // Ba số nêu trong hộp Ngừng vựa để người bấm biết vựa còn gì dang dở.
                    'lots_count' => (int) ($lots[$stall->id] ?? 0),
                    'owing_customers_count' => $seesDebt ? (int) ($debts->get($stall->id)->c ?? 0) : null,
                    'customer_debt' => $seesDebt ? (int) ($debts->get($stall->id)->d ?? 0) : null,
                ];
            })->all(),
            // Người chỉ phụ trách một số vựa không thêm vựa mới: vựa mới sẽ nằm ngoài phạm vi của chính họ.
            'can_create' => CrmAccess::canAct($user, 'cat_stalls') && CrmAccess::stallIds($user) === null,
            // Ngân hàng nhận chuyển khoản để chọn trong hộp Thêm, Sửa vựa.
            'banks' => array_map(fn (array $b): array => ['bin' => $b['bin'], 'short_name' => $b['short_name'], 'name' => $b['name']], Banks::all()),
            'filters' => $this->filters($request, ['q']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        if (CrmAccess::stallIds($user) !== null) {
            throw DomainException::forbidden('Tài khoản của bạn chỉ phụ trách một số vựa nên không thêm vựa mới được.', 'STALL_SCOPE_LIMITED');
        }

        $data = $this->validated($request);

        $stall = DB::transaction(function () use ($data, $user, $request): Stall {
            // Vựa mới chưa có ca nào nên số ca mỗi ngày áp dụng ngay.
            $stall = Stall::create($data + ['shift_mode' => $this->shiftMode($request) ?? ShiftMode::One]);
            // Vựa mới có ngay ca đầu tiên để nhận hàng và bán được trong ngày.
            $this->shifts->current($stall);
            Activity::log($stall->id, $user, 'stall.created', $stall, [], $stall->code.', '.$stall->name);

            return $stall;
        });

        return back()->with('success', 'Đã thêm '.$stall->name.'.');
    }

    public function update(Request $request, Stall $stall): RedirectResponse
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $stall->id);

        $data = $this->validated($request, $stall);
        $mode = $this->shiftMode($request);

        DB::transaction(function () use ($stall, $user, $data, $mode): void {
            $before = $stall->code.', '.$stall->name;
            $stall->fill($data)->save();
            Activity::log($stall->id, $user, 'stall.updated', $stall, [], $stall->code.', '.$stall->name, $before, $stall->code.', '.$stall->name);

            if ($mode !== null) {
                $this->shifts->changeMode($stall, $user, $mode);
            }
        });

        return back()->with('success', 'Đã lưu '.$stall->name.'.');
    }

    /** H15 Ngừng vựa: nhân viên vựa không đăng nhập app được nữa, dữ liệu cũ vẫn xem được trên CRM. */
    public function stop(Request $request, Stall $stall): RedirectResponse
    {
        return $this->setActive($request, $stall, false);
    }

    public function reopen(Request $request, Stall $stall): RedirectResponse
    {
        return $this->setActive($request, $stall, true);
    }

    private function setActive(Request $request, Stall $stall, bool $active): RedirectResponse
    {
        $user = $this->user($request);
        CrmAccess::assertStall($user, $stall->id);

        if ($stall->is_active !== $active) {
            $stall->forceFill(['is_active' => $active])->save();
            Activity::log($stall->id, $user, $active ? 'stall.reopened' : 'stall.stopped', $stall, [], $stall->code.', '.$stall->name,
                $active ? 'Đã ngừng' : 'Đang hoạt động', $active ? 'Đang hoạt động' : 'Đã ngừng');
        }

        return back()->with('success', ($active ? 'Đã mở lại ' : 'Đã ngừng ').$stall->name.'.');
    }

    /** Số ca mỗi ngày gửi lên; không gửi thì null, tức giữ nguyên. */
    private function shiftMode(Request $request): ?ShiftMode
    {
        $request->validate(['shift_mode' => ['nullable', Rule::enum(ShiftMode::class)]]);

        return ShiftMode::tryFrom($request->string('shift_mode')->toString());
    }

    /**
     * Tài khoản nhận tiền (ngân hàng, số tài khoản, tên chủ tài khoản) không bắt buộc, nhưng ngân hàng
     * và số tài khoản phải đi cùng nhau: app chỉ tạo được mã QR khi có đủ hai thứ.
     *
     * @return array{code: string, name: string, note: string|null, bank_bin: string|null, bank_account_no: string|null, bank_account_name: string|null}
     */
    private function validated(Request $request, ?Stall $stall = null): array
    {
        $blank = fn (string $key): ?string => ($v = trim((string) preg_replace('/\s+/u', ' ', (string) $request->input($key)))) === '' ? null : $v;
        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
            'name' => trim((string) preg_replace('/\s+/u', ' ', (string) $request->input('name'))),
            'bank_bin' => $blank('bank_bin'),
            // Số tài khoản gõ có dấu cách hay gạch ngang cho dễ đọc thì bỏ đi.
            'bank_account_no' => ($no = preg_replace('/[\s.-]+/', '', (string) $request->input('bank_account_no'))) === '' ? null : mb_strtoupper((string) $no),
            'bank_account_name' => ($holder = $blank('bank_account_name')) === null ? null : mb_strtoupper($holder),
        ]);

        /** @var array{code: string, name: string, note?: string|null, bank_bin?: string|null, bank_account_no?: string|null, bank_account_name?: string|null} $data */
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('stalls', 'code')->ignore($stall?->id)],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'bank_bin' => ['nullable', 'required_with:bank_account_no', Rule::in(Banks::bins())],
            'bank_account_no' => ['nullable', 'required_with:bank_bin', 'regex:/^[A-Z0-9]{4,30}$/'],
            'bank_account_name' => ['nullable', 'string', 'max:100'],
        ], [
            'bank_bin.required_with' => 'Chọn ngân hàng của số tài khoản này.',
            'bank_bin.in' => 'Ngân hàng này không có trong danh sách.',
            'bank_account_no.required_with' => 'Nhập số tài khoản nhận tiền.',
            'bank_account_no.regex' => 'Số tài khoản chỉ gồm chữ số (hoặc chữ cái với tài khoản ảo), từ 4 tới 30 ký tự.',
        ]);

        return [
            'code' => $data['code'],
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'bank_bin' => $data['bank_bin'] ?? null,
            'bank_account_no' => $data['bank_account_no'] ?? null,
            'bank_account_name' => $data['bank_account_name'] ?? null,
        ];
    }
}
