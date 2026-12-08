<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\Stall;
use App\Models\User;
use App\Support\VietText;
use Illuminate\Http\Request;

/**
 * Thêm và sửa khách sỉ của sạp. App của sạp và CRM (tạo thay sạp) dùng chung để luật không lệch nhau.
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

    /** Trong một sạp, mỗi số điện thoại chỉ gắn với một khách. */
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
