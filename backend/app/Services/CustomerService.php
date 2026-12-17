<?php

namespace App\Services;

use App\Enums\DebtEntryType;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\DebtEntry;
use App\Models\Stall;
use App\Models\User;
use App\Support\VietText;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Thêm và sửa khách sỉ của vựa. App của vựa và CRM (tạo thay vựa) dùng chung để luật không lệch nhau.
 */
class CustomerService
{
    /** Nợ ban đầu nhập tay tối đa 12 chữ số, như ô nhập tiền của CRM. */
    public const OPENING_DEBT_MAX = 999_999_999_999;

    public function __construct(private readonly DebtService $debts) {}

    /**
     * Kiểm dữ liệu gửi lên. $partial bật khi sửa: chỉ ô nào gửi lên mới được ghi.
     * Nợ ban đầu bỏ trống thì tính là 0.
     *
     * @return array{name?: string, phone?: string|null, note?: string|null, is_active?: bool, opening_debt?: int<0, max>}
     */
    public function validate(Request $request, bool $partial = false): array
    {
        /** @var array{name?: string, phone?: string|null, note?: string|null, is_active?: bool, opening_debt?: int|null} $data */
        $data = $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{8,30}$/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'opening_debt' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.self::OPENING_DEBT_MAX],
        ]);

        if (array_key_exists('opening_debt', $data)) {
            $data['opening_debt'] = max(0, (int) ($data['opening_debt'] ?? 0));
        }

        if (array_key_exists('name', $data)) {
            $data['name'] = (string) preg_replace('/\s+/u', ' ', trim($data['name']));
        }
        if (array_key_exists('phone', $data)) {
            $data['phone'] = VietText::phone($data['phone']);
        }

        return $data;
    }

    /**
     * Khách mới bắt đầu với nợ bằng nợ ban đầu (số khách đã nợ trước khi có CRM, bỏ trống là 0).
     * Nợ ban đầu lớn hơn 0 thành dòng sổ đầu tiên của khách, không thuộc ca nào nên không tính
     * vào số liệu bán, thu của ca.
     *
     * @param  array{name?: string, phone?: string|null, note?: string|null, opening_debt?: int|null}  $data
     */
    public function create(Stall $stall, User $actor, array $data): Customer
    {
        $this->assertPhoneFree($stall->id, $data['phone'] ?? null);
        $opening = max(0, (int) ($data['opening_debt'] ?? 0));

        $customer = DB::transaction(function () use ($stall, $actor, $data, $opening): Customer {
            $customer = Customer::create([
                'stall_id' => $stall->id,
                'name' => $data['name'] ?? '',
                'phone' => $data['phone'] ?? null,
                'note' => $data['note'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->setOpeningDebt($customer, $actor, $opening);

            Activity::log($stall->id, $actor, 'customer.created', $customer, ['name' => $customer->name, 'opening_debt' => $opening], $customer->name);

            return $customer;
        });

        return $customer->refresh();
    }

    /**
     * Sửa tên, điện thoại, ghi chú, nợ ban đầu hoặc ngừng khách. Khách đã có giao dịch thì chỉ ngừng,
     * không xóa, và nợ ban đầu không sửa được nữa.
     *
     * @param  array{name?: string, phone?: string|null, note?: string|null, is_active?: bool, opening_debt?: int<0, max>}  $data
     */
    public function update(Customer $customer, User $actor, array $data): Customer
    {
        if (array_key_exists('phone', $data)) {
            $this->assertPhoneFree($customer->stall_id, $data['phone'], $customer->id);
        }

        DB::transaction(function () use ($customer, $actor, $data): void {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $meta = ['changes' => array_keys($data)];

            if (array_key_exists('opening_debt', $data) && $data['opening_debt'] !== $locked->opening_debt) {
                if (self::hasTransactions($locked)) {
                    throw DomainException::conflict(
                        'Khách đã có đơn hoặc lần thu nên không sửa nợ ban đầu được nữa.',
                        'CUSTOMER_HAS_TRANSACTIONS',
                        ['opening_debt' => $locked->opening_debt],
                    );
                }

                $meta['opening_debt'] = ['from' => $locked->opening_debt, 'to' => $data['opening_debt']];
                $this->setOpeningDebt($locked, $actor, $data['opening_debt']);
            }

            if (($data['is_active'] ?? true) === false && $locked->debt_balance > 0) {
                throw DomainException::conflict('Khách còn nợ nên chưa ngừng được.', 'CUSTOMER_HAS_DEBT', ['debt_balance' => $locked->debt_balance]);
            }

            $locked->fill(array_intersect_key($data, array_flip(['name', 'phone', 'note', 'is_active'])))->save();

            Activity::log($locked->stall_id, $actor, 'customer.updated', $locked, $meta, $locked->name);
        });

        return $customer->refresh();
    }

    /**
     * Khách đã có dòng sổ khác dòng nợ ban đầu (đơn ghi nợ, lần thu, trả hàng). Từ lúc đó nợ ban đầu
     * bị khóa: sửa nữa là đổi số nợ mà không có giao dịch nào giải thích.
     */
    public static function hasTransactions(Customer $customer): bool
    {
        return DebtEntry::query()
            ->where('customer_id', $customer->id)
            ->where('type', '!=', DebtEntryType::Opening->value)
            ->exists();
    }

    /**
     * Đặt nợ ban đầu cho khách đã khóa, chưa có giao dịch nào: bỏ dòng nợ ban đầu cũ (nếu có) rồi ghi
     * dòng mới khi số lớn hơn 0. Gọi trong transaction.
     *
     * @param  int<0, max>  $amount
     */
    private function setOpeningDebt(Customer $customer, User $actor, int $amount): void
    {
        DebtEntry::query()
            ->where('customer_id', $customer->id)
            ->where('type', DebtEntryType::Opening->value)
            ->delete();

        $customer->debt_balance = 0;
        $customer->opening_debt = $amount;
        $customer->save();

        if ($amount > 0) {
            $this->debts->post($customer, DebtEntryType::Opening, $amount, null, $actor);
        }
    }

    /**
     * Ảnh tải lên cho khách: kiểm loại và cỡ tệp rồi thu nhỏ. Gọi trước khi ghi để ảnh hỏng bị báo lỗi
     * mà chưa ghi gì.
     *
     * @return array{bytes: string, ext: string, name: string, width: int|null, height: int|null}
     */
    public function prepareImage(Request $request): array
    {
        $maxKb = (int) config('market.media.customer_image_max_kb');
        $request->validate(
            ['image' => ['required', 'file', 'mimetypes:'.ProductImage::MIMES, 'max:'.$maxKb]],
            ['image.max' => 'Ảnh khách tối đa '.intdiv($maxKb, 1024).' MB.'],
            ['image' => 'ảnh khách'],
        );

        /** @var UploadedFile $file */
        $file = $request->file('image');

        return ProductImage::prepare($file);
    }

    /**
     * Đặt ảnh mới cho khách ($prepared từ {@see self::prepareImage()}), hoặc bỏ ảnh khi $prepared là null.
     * Tệp ảnh cũ chỉ xóa sau khi đã lưu xong; lưu lỗi thì xóa tệp vừa ghi.
     *
     * @param  array{bytes: string, ext: string, name: string, width: int|null, height: int|null}|null  $prepared
     */
    public function setImage(Customer $customer, User $actor, ?array $prepared): Customer
    {
        $written = null;

        try {
            $old = DB::transaction(function () use ($customer, $actor, $prepared, &$written): array {
                if ($prepared === null) {
                    $old = CustomerImage::clear($customer);
                } else {
                    $old = CustomerImage::put($customer, $prepared);
                    $written = CustomerImage::file($customer);
                }

                Activity::log($customer->stall_id, $actor, 'customer.updated', $customer, ['changes' => ['image']], $customer->name);

                return $old;
            });
        } catch (Throwable $e) {
            if ($written !== null) {
                ProductImage::delete($written);
            }

            throw $e;
        }

        ProductImage::delete($old);

        return $customer->refresh();
    }

    /** Trong một vựa, mỗi số điện thoại chỉ gắn với một khách. */
    private function assertPhoneFree(int $stallId, ?string $phone, ?int $exceptId = null): void
    {
        if ($phone === null) {
            return;
        }

        $taken = Customer::query()
            ->where('stall_id', $stallId)
            ->where('phone', $phone)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->first();

        if ($taken !== null) {
            throw DomainException::invalid(
                'Số điện thoại này đã có ở khách '.$taken->name.'.',
                'CUSTOMER_PHONE_TAKEN',
                ['customer_id' => $taken->id],
            );
        }
    }
}
