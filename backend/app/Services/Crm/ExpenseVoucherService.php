<?php

namespace App\Services\Crm;

use App\Models\ExpenseKind;
use App\Models\ExpenseVoucher;
use App\Models\ExpenseVoucherImage;
use App\Models\User;
use App\Services\Activity;
use App\Services\ProductImage;
use App\Support\MarketTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Phiếu chi: các khoản thương lái đã chi, ghi trên CRM (mục Công nợ). Mỗi phiếu có mã tự sinh theo ngày làm phiếu,
 * loại chi, số tiền, ghi chú và một ảnh chứng từ (không bắt buộc). Thêm, sửa, xóa đều ghi Nhật ký.
 *
 * Loại chi là danh sách thương lái tự thêm (`expense_kinds`), cộng các loại đã có trên phiếu; phiếu lưu chữ của loại.
 *
 * Là chi phí của thương lái nên quyền Phiếu chi cần quyền giá vốn ({@see CrmAccess::FEATURES}); route đã chặn, ở đây
 * không kiểm lại. Phiếu chi không thuộc vựa nào nên không theo phạm vi vựa.
 */
class ExpenseVoucherService
{
    /** Số ảnh chứng từ tối đa của một phiếu: một ảnh là đủ (chốt 18/12/2026). */
    public const MAX_IMAGES = 1;

    /** Cạnh dài của ảnh chứng từ sau khi thu nhỏ: đủ để đọc chữ trên hóa đơn, biên nhận. */
    public const IMAGE_SIDE = 1600;

    /**
     * @param  array{kind: string, amount: int, note: string|null}  $data
     * @param  array<int, UploadedFile>  $images
     */
    public function create(User $actor, array $data, array $images = []): ExpenseVoucher
    {
        $prepared = $this->prepare($images, 0);
        $kind = $this->kindSpelling($data['kind']);

        return $this->writing(function (callable $wrote) use ($actor, $data, $kind, $prepared): ExpenseVoucher {
            $voucher = ExpenseVoucher::create([
                'code' => self::nextCode(MarketTime::today()),
                'kind' => $kind,
                'amount' => $data['amount'],
                'note' => $data['note'],
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $this->putImages($voucher, $prepared, $wrote);

            $this->log($actor, $voucher, 'expense.created', null, self::text($voucher),
                'Tạo phiếu chi '.$voucher->code.', "'.$voucher->kind.'" '.self::money($voucher->amount));

            return $voucher;
        });
    }

    /**
     * Sửa loại chi, số tiền, ghi chú; thêm ảnh mới và bỏ các ảnh có id trong $removeImageIds. Mã chi và ngày tạo
     * giữ nguyên.
     *
     * @param  array{kind: string, amount: int, note: string|null}  $data
     * @param  array<int, UploadedFile>  $images
     * @param  array<int, int>  $removeImageIds
     */
    public function update(User $actor, ExpenseVoucher $voucher, array $data, array $images = [], array $removeImageIds = []): ExpenseVoucher
    {
        $removed = $voucher->images()->whereIn('id', $removeImageIds)->get();
        $prepared = $this->prepare($images, $voucher->images()->count() - $removed->count());
        $before = self::text($voucher);

        $voucher->fill([
            'kind' => $this->kindSpelling($data['kind'], $voucher->kind),
            'amount' => $data['amount'],
            'note' => $data['note'],
        ]);

        if (! $voucher->isDirty() && $prepared === [] && $removed->isEmpty()) {
            return $voucher;
        }

        $voucher = $this->writing(function (callable $wrote) use ($actor, $voucher, $prepared, $removed, $before): ExpenseVoucher {
            $voucher->fill(['updated_by' => $actor->id])->save();
            ExpenseVoucherImage::query()->whereKey($removed->modelKeys())->delete();
            $this->putImages($voucher, $prepared, $wrote);

            $changes = array_filter([
                $before === self::text($voucher) ? null : 'thành "'.$voucher->kind.'" '.self::money($voucher->amount),
                $prepared === [] ? null : 'thêm '.count($prepared).' ảnh chứng từ',
                $removed->isEmpty() ? null : 'bỏ '.$removed->count().' ảnh chứng từ',
            ]);
            $this->log($actor, $voucher, 'expense.updated', $before, self::text($voucher),
                'Sửa phiếu chi '.$voucher->code.': '.implode(', ', $changes));

            return $voucher;
        });

        // Tệp của ảnh đã bỏ chỉ xóa sau khi giao dịch xong, để lỗi giữa chừng không làm mất ảnh.
        $this->deleteFiles($removed->all());

        return $voucher;
    }

    public function delete(User $actor, ExpenseVoucher $voucher): void
    {
        $images = $voucher->images()->get()->all();

        DB::transaction(function () use ($actor, $voucher): void {
            $this->log($actor, $voucher, 'expense.deleted', self::text($voucher), null,
                'Xóa phiếu chi '.$voucher->code.', "'.$voucher->kind.'" '.self::money($voucher->amount));
            $voucher->delete();
        });

        $this->deleteFiles($images);
    }

    /**
     * Thêm một loại chi vào danh sách chọn. Trùng loại đã có (không phân biệt hoa thường) thì không thêm nữa.
     *
     * @return array{name: string, created: bool} Cách viết của loại chi trong danh sách, và có vừa thêm mới không.
     */
    public function addKind(User $actor, string $name): array
    {
        $name = self::squish($name);
        $key = mb_strtolower($name);

        foreach ($this->kinds() as $known) {
            if (mb_strtolower($known) === $key) {
                return ['name' => $known, 'created' => false];
            }
        }

        DB::transaction(function () use ($actor, $name): void {
            $kind = ExpenseKind::create(['name' => $name, 'created_by' => $actor->id]);
            Activity::log(null, $actor, 'expense.kind_added', $kind, ['kind' => 'expense', 'text' => 'Thêm loại chi "'.$name.'"'], $name, null, $name);
        });

        return ['name' => $name, 'created' => true];
    }

    /**
     * Các loại chi cho ô chọn Loại chi và ô lọc: loại đã có trên phiếu đứng trước (dùng nhiều lên đầu), rồi tới các
     * loại đã thêm mà chưa phiếu nào dùng.
     *
     * @return array<int, string>
     */
    public function kinds(): array
    {
        $used = ExpenseVoucher::query()
            ->toBase()
            ->select('kind')
            ->groupBy('kind')
            ->orderByRaw('COUNT(*) DESC')
            ->orderBy('kind')
            ->limit(200)
            ->pluck('kind');
        $added = ExpenseKind::query()->orderBy('name')->limit(200)->pluck('name');

        $kinds = [];
        foreach ($used->concat($added) as $kind) {
            $kinds[mb_strtolower((string) $kind)] ??= (string) $kind;
        }

        return array_values($kinds);
    }

    /** Mã chi kế tiếp của một ngày: "PC-181226-01", "PC-181226-02"... */
    public static function nextCode(CarbonImmutable $day): string
    {
        $prefix = 'PC-'.$day->format('dmy').'-';
        $max = 0;
        foreach (ExpenseVoucher::query()->where('code', 'like', $prefix.'%')->lockForUpdate()->pluck('code') as $code) {
            if (preg_match('/^(\d+)/', substr((string) $code, strlen($prefix)), $m) === 1) {
                $max = max($max, (int) $m[1]);
            }
        }

        return sprintf('%s%02d', $prefix, $max + 1);
    }

    /**
     * Chữ của loại chi sẽ lưu: bỏ khoảng trắng thừa; trùng một loại đã có (không phân biệt hoa thường) thì lấy
     * đúng cách viết của loại đó, để ô chọn không có hai dòng "Tiền xe" và "tiền xe".
     */
    private function kindSpelling(string $kind, ?string $current = null): string
    {
        $kind = self::squish($kind);
        $key = mb_strtolower($kind);

        // Đang sửa mà chỉ đổi hoa thường của chính loại này: lấy cách viết mới.
        if ($current !== null && mb_strtolower($current) === $key) {
            return $kind;
        }

        foreach ($this->kinds() as $known) {
            if (mb_strtolower($known) === $key) {
                return $known;
            }
        }

        return $kind;
    }

    /**
     * Đọc và thu nhỏ các ảnh tải lên trước khi mở giao dịch: ảnh hỏng hay quá số lượng bị báo lỗi mà chưa ghi gì.
     *
     * @param  array<int, UploadedFile>  $images
     * @param  int  $kept  Số ảnh phiếu đang giữ lại.
     * @return array<int, array{bytes: string, ext: string, name: string, width: int|null, height: int|null}>
     */
    private function prepare(array $images, int $kept): array
    {
        // Chỉ chặn khi có ảnh mới: phiếu cũ đang giữ nhiều ảnh hơn mức hiện tại vẫn sửa được các ô khác.
        if ($images !== [] && $kept + count($images) > self::MAX_IMAGES) {
            throw ValidationException::withMessages(['images' => 'Mỗi phiếu chi tối đa '.self::MAX_IMAGES.' ảnh chứng từ.']);
        }

        $prepared = [];
        foreach (array_values($images) as $i => $file) {
            $prepared[] = ProductImage::prepare($file, self::IMAGE_SIDE, 'images.'.$i);
        }

        return $prepared;
    }

    /**
     * @param  array<int, array{bytes: string, ext: string, name: string, width: int|null, height: int|null}>  $prepared
     * @param  callable(string, string): void  $wrote  Ghi nhận tệp vừa ghi, để bỏ đi nếu giao dịch lỗi.
     */
    private function putImages(ExpenseVoucher $voucher, array $prepared, callable $wrote): void
    {
        $disk = (string) config('market.media.disk', 'local');

        foreach ($prepared as $image) {
            $path = 'expenses/'.$voucher->id.'/'.Str::random(24).'.'.$image['ext'];
            Storage::disk($disk)->put($path, $image['bytes']);
            $wrote($disk, $path);

            $voucher->images()->create([
                'disk' => $disk,
                'path' => $path,
                'original_name' => $image['name'] === '' ? null : $image['name'],
                'size' => strlen($image['bytes']),
                'width' => $image['width'],
                'height' => $image['height'],
            ]);
        }
    }

    /**
     * Chạy phần ghi trong một giao dịch; lỗi thì bỏ các tệp ảnh vừa ghi rồi ném lại lỗi.
     *
     * @template T
     *
     * @param  callable(callable(string, string): void): T  $work
     * @return T
     */
    private function writing(callable $work)
    {
        $written = [];
        $wrote = function (string $disk, string $path) use (&$written): void {
            $written[] = [$disk, $path];
        };

        try {
            return DB::transaction(fn () => $work($wrote));
        } catch (Throwable $e) {
            foreach ($written as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }

            throw $e;
        }
    }

    /** @param  array<int, ExpenseVoucherImage>  $images */
    private function deleteFiles(array $images): void
    {
        foreach ($images as $image) {
            Storage::disk($image->disk)->delete($image->path);
        }
    }

    private function log(User $actor, ExpenseVoucher $voucher, string $action, ?string $before, ?string $after, string $text): void
    {
        // Dòng "expense" chỉ hiện với người có quyền giá vốn, xem CrmPresent::activityNeedsCost().
        Activity::log(null, $actor, $action, $voucher, ['kind' => 'expense', 'text' => $text], $voucher->code.', '.$voucher->kind, $before, $after);
    }

    private static function squish(string $value): string
    {
        return (string) preg_replace('/\s+/u', ' ', trim($value));
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }

    private static function text(ExpenseVoucher $voucher): string
    {
        $text = $voucher->kind.', '.self::money($voucher->amount);

        return $voucher->note === null ? $text : $text.' ('.$voucher->note.')';
    }
}
