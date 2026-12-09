<?php

namespace App\Support;

use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\Stall;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Lọc theo khách của danh sách đơn và báo cáo: `retail` (khách lẻ), `wholesale` (mọi khách sỉ)
 * hoặc id khách sỉ của sạp. Nhiều giá trị thì hợp lại bằng OR.
 */
final class CustomerFilter
{
    /**
     * @param  array<int, Customer>  $customers  khách sỉ được chọn, theo id
     * @param  array<int, string>  $keys  các giá trị theo thứ tự gửi lên
     */
    private function __construct(
        public readonly bool $retail,
        public readonly bool $wholesale,
        public readonly array $customers,
        private readonly array $keys,
    ) {}

    /**
     * Khách của sạp khác (hoặc id không có) thì 404 CUSTOMER_NOT_FOUND như các lệnh khách sỉ.
     * Không có giá trị nào thì trả null (không lọc).
     *
     * @param  array<int, mixed>  $values
     */
    public static function parse(Stall $stall, array $values, string $field): ?self
    {
        $keys = [];
        $ids = [];

        foreach ($values as $value) {
            $key = is_scalar($value) ? trim((string) $value) : '';

            if ($key === '') {
                continue;
            }

            if ($key !== 'retail' && $key !== 'wholesale' && ! ctype_digit($key)) {
                throw ValidationException::withMessages([$field => 'Khách chỉ nhận retail, wholesale hoặc mã khách sỉ.']);
            }

            if (ctype_digit($key)) {
                $ids[] = (int) $key;
                $key = (string) (int) $key;
            }

            if (! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        if ($keys === []) {
            return null;
        }

        $customers = $ids === []
            ? []
            : Customer::query()->where('stall_id', $stall->id)->whereIn('id', $ids)->get()->keyBy('id')->all();

        if (count($customers) < count(array_unique($ids))) {
            throw new DomainException('Không tìm thấy khách này ở sạp.', 'CUSTOMER_NOT_FOUND', 404);
        }

        return new self(in_array('retail', $keys, true), in_array('wholesale', $keys, true), $customers, $keys);
    }

    /** Đơn của khách $customerId (null là khách lẻ) có khớp bộ lọc không. */
    public function matches(?int $customerId): bool
    {
        return $customerId === null
            ? $this->retail
            : $this->wholesale || isset($this->customers[$customerId]);
    }

    /**
     * Thêm điều kiện lọc lên cột khách của câu truy vấn đơn.
     *
     * @param  Builder<Sale>  $query
     */
    public function apply(Builder $query, string $column = 'customer_id'): void
    {
        $query->where(function (Builder $q) use ($column) {
            if ($this->retail) {
                $q->orWhereNull($column);
            }

            if ($this->wholesale) {
                $q->orWhereNotNull($column);
            }

            if ($this->customers !== []) {
                $q->orWhereIn($column, array_keys($this->customers));
            }
        });
    }

    /** @return array<int, array{key: string, label: string}> */
    public function labels(): array
    {
        return array_map(fn (string $key): array => [
            'key' => $key,
            'label' => match ($key) {
                'retail' => 'Khách lẻ',
                'wholesale' => 'Khách sỉ',
                default => $this->customers[(int) $key]->name,
            },
        ], $this->keys);
    }
}
