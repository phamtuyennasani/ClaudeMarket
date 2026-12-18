<?php

namespace App\Http\Controllers\Crm;

use App\Models\ExpenseVoucher;
use App\Models\ExpenseVoucherImage;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\ExpenseVoucherService;
use App\Services\ProductImage;
use App\Support\MarketTime;
use App\Support\VietText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phiếu chi (mục Công nợ): danh sách các khoản thương lái đã chi, có bộ lọc; thêm, sửa, xóa phiếu, thêm loại chi và
 * xem ảnh chứng từ. Cả trang cần quyền Phiếu chi, vốn chỉ có khi tài khoản được xem giá vốn (kiểm ở route).
 */
class ExpenseVoucherController extends CrmController
{
    public function __construct(private readonly ExpenseVoucherService $vouchers) {}

    public function index(Request $request): Response
    {
        $q = $request->string('q')->trim()->toString();
        $kind = $request->string('kind')->trim()->toString();

        $filtered = fn (): Builder => $this->betweenDays(ExpenseVoucher::query(), $request, 'created_at')
            ->when($kind !== '', fn (Builder $b) => $b->where('kind', $kind))
            // Tìm theo mã chi, hoặc theo loại chi và ghi chú kiểu gõ không dấu.
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('code', 'like', '%'.$q.'%')
                ->orWhere('search_text', 'like', '%'.VietText::fold($q).'%')));

        $page = $filtered()
            ->with(['creator', 'images'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $today = MarketTime::today();
        $since = fn (CarbonImmutable $from): int => (int) ExpenseVoucher::query()->where('created_at', '>=', $from->utc())->sum('amount');

        return Inertia::render('crm/expenses/Index', [
            'vouchers' => $this->paged($page, fn (ExpenseVoucher $v): array => [
                'id' => $v->id,
                'code' => $v->code,
                'kind' => $v->kind,
                'amount' => $v->amount,
                'note' => $v->note,
                'created_at' => MarketTime::iso($v->created_at),
                'created_by' => $v->creator?->name,
                'images' => $v->images->map(fn (ExpenseVoucherImage $image): array => [
                    'id' => $image->id,
                    'url' => route('crm.expense-images.show', $image),
                    'name' => $image->original_name,
                ])->all(),
            ]),
            'summary' => [
                // Tổng theo bộ lọc đang chọn, tính trên mọi trang chứ không riêng trang đang xem.
                'total' => (int) $filtered()->sum('amount'),
                'count' => $page->total(),
                'today' => $since($today),
                'month' => $since($today->startOfMonth()),
            ],
            'kinds' => $this->vouchers->kinds(),
            'can_act' => CrmAccess::canAct($this->user($request), 'expenses'),
            'image_max_mb' => intdiv((int) config('market.media.expense_image_max_kb'), 1024),
            'max_images' => ExpenseVoucherService::MAX_IMAGES,
            'filters' => $this->filters($request, ['q', 'kind', 'from', 'to']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $voucher = $this->vouchers->create($this->user($request), $this->validated($request), $this->images($request));

        return back()->with('success', 'Đã tạo phiếu chi '.$voucher->code.'.');
    }

    public function update(Request $request, ExpenseVoucher $voucher): RedirectResponse
    {
        $data = $this->validated($request);
        /** @var array{remove_image_ids?: array<int, int|string>|null} $extra */
        $extra = $request->validate([
            'remove_image_ids' => ['nullable', 'array', 'max:'.ExpenseVoucherService::MAX_IMAGES],
            'remove_image_ids.*' => ['integer', 'distinct'],
        ]);

        $this->vouchers->update(
            $this->user($request),
            $voucher,
            $data,
            $this->images($request),
            array_map('intval', $extra['remove_image_ids'] ?? []),
        );

        return back()->with('success', 'Đã lưu phiếu chi '.$voucher->code.'.');
    }

    public function destroy(Request $request, ExpenseVoucher $voucher): RedirectResponse
    {
        $code = $voucher->code;
        $this->vouchers->delete($this->user($request), $voucher);

        return back()->with('success', 'Đã xóa phiếu chi '.$code.'.');
    }

    /** Thêm một loại chi vào ô chọn Loại chi (nút Thêm loại chi trong hộp tạo, sửa phiếu). */
    public function storeKind(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => 'tên loại chi']);
        $kind = $this->vouchers->addKind($this->user($request), (string) $data['name']);

        return back()->with('success', $kind['created']
            ? 'Đã thêm loại chi "'.$kind['name'].'".'
            : 'Loại chi "'.$kind['name'].'" đã có sẵn.');
    }

    /** Ảnh chứng từ của một phiếu chi. */
    public function image(ExpenseVoucherImage $image): StreamedResponse
    {
        abort_unless(Storage::disk($image->disk)->exists($image->path), 404);

        // Mỗi ảnh một đường dẫn riêng, không bao giờ đổi nội dung, nên giữ trong bộ nhớ đệm lâu được.
        return Storage::disk($image->disk)->response($image->path, $image->original_name, ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    /** @return array{kind: string, amount: int, note: string|null} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['kind' => 'loại chi', 'amount' => 'số tiền', 'note' => 'ghi chú']);
        $note = trim((string) ($data['note'] ?? ''));

        return [
            'kind' => trim((string) $data['kind']),
            'amount' => (int) $data['amount'],
            'note' => $note === '' ? null : $note,
        ];
    }

    /**
     * Ảnh chứng từ gửi kèm, không bắt buộc.
     *
     * @return array<int, UploadedFile>
     */
    private function images(Request $request): array
    {
        $maxKb = (int) config('market.media.expense_image_max_kb');
        $request->validate([
            'images' => ['nullable', 'array', 'max:'.ExpenseVoucherService::MAX_IMAGES],
            'images.*' => ['file', 'mimetypes:'.ProductImage::MIMES, 'max:'.$maxKb],
        ], [
            'images.max' => 'Mỗi phiếu chi tối đa '.ExpenseVoucherService::MAX_IMAGES.' ảnh chứng từ.',
            'images.*.max' => 'Ảnh chứng từ tối đa '.intdiv($maxKb, 1024).' MB.',
            'images.*.mimetypes' => 'Ảnh chứng từ phải là JPG, PNG hoặc WebP.',
        ], ['images' => 'ảnh chứng từ', 'images.*' => 'ảnh chứng từ']);

        /** @var array<int, UploadedFile>|UploadedFile|null $files */
        $files = $request->file('images');

        return is_array($files) ? array_values($files) : [];
    }
}
