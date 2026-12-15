<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Customer;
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
    /**
     * Kiểm dữ liệu gửi lên. $partial bật khi sửa: chỉ ô nào gửi lên mới được ghi.
     *
     * @return array{name?: string, phone?: string|null, note?: string|null, is_active?: bool}
     */
    public function validate(Request $request, bool $partial = false): array
    {
        /** @var array{name?: string, phone?: string|null, note?: string|null, is_active?: bool} $data */
        $data = $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'min:2', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9+().\s-]{8,30}$/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('name', $data)) {
            $data['name'] = (string) preg_replace('/\s+/u', ' ', trim($data['name']));
        }
        if (array_key_exists('phone', $data)) {
            $data['phone'] = VietText::phone($data['phone']);
        }

        return $data;
    }

    /**
     * Khách mới bắt đầu với nợ bằng 0.
     *
     * @param  array{name?: string, phone?: string|null, note?: string|null}  $data
     */
    public function create(Stall $stall, User $actor, array $data): Customer
    {
        $this->assertPhoneFree($stall->id, $data['phone'] ?? null);

        $customer = Customer::create([
            'stall_id' => $stall->id,
            'name' => $data['name'] ?? '',
            'phone' => $data['phone'] ?? null,
            'note' => $data['note'] ?? null,
            'created_by' => $actor->id,
        ]);

        Activity::log($stall->id, $actor, 'customer.created', $customer, ['name' => $customer->name], $customer->name);

        return $customer->refresh();
    }

    /**
     * Sửa tên, điện thoại, ghi chú hoặc ngừng khách. Khách đã có giao dịch thì chỉ ngừng, không xóa.
     *
     * @param  array{name?: string, phone?: string|null, note?: string|null, is_active?: bool}  $data
     */
    public function update(Customer $customer, User $actor, array $data): Customer
    {
        if (array_key_exists('phone', $data)) {
            $this->assertPhoneFree($customer->stall_id, $data['phone'], $customer->id);
        }

        if (($data['is_active'] ?? true) === false && $customer->debt_balance > 0) {
            throw DomainException::conflict('Khách còn nợ nên chưa ngừng được.', 'CUSTOMER_HAS_DEBT', ['debt_balance' => $customer->debt_balance]);
        }

        $customer->fill(array_intersect_key($data, array_flip(['name', 'phone', 'note', 'is_active'])))->save();

        Activity::log($customer->stall_id, $actor, 'customer.updated', $customer, ['changes' => array_keys($data)], $customer->name);

        return $customer->refresh();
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
