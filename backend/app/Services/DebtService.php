<?php

namespace App\Services;

use App\Enums\DebtEntryType;
use App\Enums\PaymentMethod;
use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\DebtEntry;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\User;
use App\Support\MarketTime;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sổ nợ khách sỉ. Nợ cộng dồn theo khách tại vựa, không theo từng đơn.
 * Mọi thay đổi số dư đều đi qua đây và luôn kèm một dòng sổ.
 */
class DebtService
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function lockCustomer(Stall $stall, int $customerId): Customer
    {
        $customer = Customer::query()
            ->where('stall_id', $stall->id)
            ->whereKey($customerId)
            ->lockForUpdate()
            ->first();

        if ($customer === null) {
            throw DomainException::invalid('Không tìm thấy khách này ở vựa.', 'CUSTOMER_NOT_FOUND');
        }

        return $customer;
    }

    /**
     * Ghi một dòng sổ nợ cho khách đã khóa và cập nhật số dư.
     *
     * @param  array{sale_id?: int|null, collection_id?: int|null, sale_return_id?: int|null}  $refs
     */
    public function post(
        Customer $customer,
        DebtEntryType $type,
        int $amount,
        ?Shift $shift,
        ?User $user,
        array $refs = [],
        ?string $note = null,
        ?CarbonInterface $at = null,
    ): DebtEntry {
        $balance = $customer->debt_balance + $amount;

        if ($balance < 0) {
            throw DomainException::invalid(
                'Số tiền vượt quá nợ hiện tại của khách.',
                'DEBT_WOULD_BE_NEGATIVE',
                ['debt_balance' => $customer->debt_balance],
            );
        }

        $entry = DebtEntry::create([
            'stall_id' => $customer->stall_id,
            'customer_id' => $customer->id,
            'shift_id' => $shift?->id,
            'type' => $type,
            'amount' => $amount,
            'balance_after' => $balance,
            'user_id' => $user?->id,
            'note' => $note,
            'occurred_at' => $at ?? now(),
            ...$refs,
        ]);

        $customer->debt_balance = $balance;

        if ($type === DebtEntryType::Collection) {
            $customer->last_collected_at = $entry->occurred_at;
        }

        $customer->save();

        return $entry;
    }

    /**
     * Tính lại số dư sau từng dòng khi một dòng trong ca đang mở bị sửa.
     */
    public function resync(Customer $customer): void
    {
        $balance = 0;

        $entries = DebtEntry::query()
            ->where('customer_id', $customer->id)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        foreach ($entries as $entry) {
            $balance += $entry->amount;

            if ($balance < 0) {
                throw DomainException::invalid(
                    'Sửa như vậy thì nợ của khách bị âm. Hãy sửa hoặc đảo lần thu nợ trước.',
                    'DEBT_WOULD_BE_NEGATIVE',
                );
            }

            if ($entry->balance_after !== $balance) {
                $entry->balance_after = $balance;
                $entry->save();
            }
        }

        $customer->debt_balance = $balance;
        $customer->save();
    }

    /**
     * Ghi một lần thu nợ vào ca đang mở. [$offlineAt] là giờ máy ghi lần thu lúc mất mạng
     * (lần thu gửi bù); lần thu vẫn thuộc ca đang mở lúc máy chủ nhận.
     */
    public function collect(Stall $stall, User $user, int $customerId, int $amount, ?string $note = null, PaymentMethod $method = PaymentMethod::Cash, ?CarbonInterface $offlineAt = null): DebtCollection
    {
        return DB::transaction(function () use ($stall, $user, $customerId, $amount, $note, $method, $offlineAt) {
            $shift = $this->shifts->current($stall, lock: true);
            $customer = $this->lockCustomer($stall, $customerId);

            if ($amount > $customer->debt_balance) {
                throw DomainException::invalid(
                    'Không thu quá số nợ hiện tại.',
                    'COLLECTION_EXCEEDS_DEBT',
                    ['debt_balance' => $customer->debt_balance],
                );
            }

            $collection = $this->recordCollection($customer, $amount, $shift, $user, null, $note, $method, $offlineAt);

            Activity::log($stall->id, $user, 'debt.collected', $collection, [
                'customer_id' => $customer->id,
                'amount' => $amount,
                'payment_method' => $method->value,
                'debt_after' => $customer->debt_balance,
                'offline_at' => MarketTime::iso($offlineAt),
            ]);

            return $collection;
        });
    }

    /**
     * Dùng chung cho thu nợ riêng và phần tiền dư lúc thanh toán đơn. Tiền dư của đơn
     * theo hình thức trả của đơn đó.
     */
    public function recordCollection(Customer $customer, int $amount, Shift $shift, User $user, ?Sale $sale = null, ?string $note = null, ?PaymentMethod $method = null, ?CarbonInterface $offlineAt = null): DebtCollection
    {
        $seq = $this->nextCollectionSeq($shift);

        $collection = DebtCollection::create([
            'code' => self::collectionCode($shift, $seq),
            'seq' => $seq,
            'stall_id' => $customer->stall_id,
            'customer_id' => $customer->id,
            'shift_id' => $shift->id,
            'sale_id' => $sale?->id,
            'amount' => $amount,
            'payment_method' => $method ?? ($sale === null ? PaymentMethod::Cash : $sale->payment_method),
            'collected_by' => $user->id,
            'note' => $note,
            'offline_at' => $offlineAt,
        ]);

        $this->post($customer, DebtEntryType::Collection, -$amount, $shift, $user, [
            'collection_id' => $collection->id,
            'sale_id' => $sale?->id,
        ], $note, $collection->created_at);

        return $collection;
    }

    /**
     * Sửa số tiền, và hình thức trả nếu có gửi, của lần thu còn nằm trong ca đang mở.
     */
    public function updateCollection(Stall $stall, User $user, int $collectionId, int $amount, ?string $note = null, ?PaymentMethod $method = null): DebtCollection
    {
        return DB::transaction(function () use ($stall, $user, $collectionId, $amount, $note, $method) {
            $shift = $this->shifts->current($stall, lock: true);
            $collection = $this->lockCollection($stall, $collectionId);

            if ($collection->isReversed()) {
                throw DomainException::conflict('Lần thu này đã đảo nên không sửa được.', 'COLLECTION_REVERSED');
            }

            if ($collection->shift_id !== $shift->id) {
                throw DomainException::conflict(
                    'Lần thu này thuộc ca đã chốt nên không sửa được, chỉ đảo.',
                    'COLLECTION_SHIFT_CLOSED',
                );
            }

            if ($collection->sale_id !== null) {
                throw DomainException::conflict(
                    'Lần thu này sinh ra từ tiền dư lúc thanh toán đơn. Muốn bỏ thì đảo thu nợ.',
                    'COLLECTION_FROM_SALE',
                );
            }

            $customer = $this->lockCustomer($stall, $collection->customer_id);
            $before = $collection->amount;

            if ($amount > $customer->debt_balance + $before) {
                throw DomainException::invalid(
                    'Không thu quá số nợ hiện tại.',
                    'COLLECTION_EXCEEDS_DEBT',
                    ['max_amount' => $customer->debt_balance + $before],
                );
            }

            $collection->amount = $amount;
            if ($note !== null) {
                $collection->note = $note;
            }
            if ($method !== null) {
                $collection->payment_method = $method;
            }
            $collection->save();

            DebtEntry::query()
                ->where('collection_id', $collection->id)
                ->where('type', DebtEntryType::Collection)
                ->update(['amount' => -$amount]);

            $this->resync($customer);

            Activity::log($stall->id, $user, 'debt.collection_updated', $collection, [
                'before' => $before,
                'after' => $amount,
                'payment_method' => $collection->payment_method->value,
                'debt_after' => $customer->debt_balance,
            ]);

            return $collection;
        });
    }

    /**
     * Đảo một lần thu nợ: ghi bút toán ngược vào ca đang mở, giữ nguyên lịch sử.
     */
    public function reverseCollection(Stall $stall, User $user, int $collectionId, string $reason): DebtCollection
    {
        return DB::transaction(function () use ($stall, $user, $collectionId, $reason) {
            $shift = $this->shifts->current($stall, lock: true);
            $collection = $this->lockCollection($stall, $collectionId);

            if ($collection->isReversed()) {
                throw DomainException::conflict('Lần thu này đã được đảo rồi.', 'COLLECTION_REVERSED');
            }

            $customer = $this->lockCustomer($stall, $collection->customer_id);

            $collection->forceFill([
                'reversed_at' => now(),
                'reversed_by' => $user->id,
                'reversal_shift_id' => $shift->id,
                'reversal_reason' => $reason,
            ])->save();

            $this->post($customer, DebtEntryType::CollectionReversal, $collection->amount, $shift, $user, [
                'collection_id' => $collection->id,
            ], $reason);

            // "Thu gần nhất" chỉ tính các lần thu còn hiệu lực.
            $customer->last_collected_at = DebtEntry::query()
                ->where('customer_id', $customer->id)
                ->where('type', DebtEntryType::Collection)
                ->whereHas('collection', fn ($q) => $q->whereNull('reversed_at'))
                ->max('occurred_at');
            $customer->save();

            Activity::log($stall->id, $user, 'debt.collection_reversed', $collection, [
                'amount' => $collection->amount,
                'reason' => $reason,
                'debt_after' => $customer->debt_balance,
            ]);

            return $collection;
        });
    }

    /**
     * Mã lần thu nợ theo ca, như mã đơn: TN-A1-111226-001 (vựa, ngày của ca, số thứ tự trong ngày).
     * App ghi mã này làm nội dung chuyển khoản trên mã QR.
     */
    public static function collectionCode(Shift $shift, int $seq): string
    {
        return sprintf('TN-%s-%s-%03d', $shift->stall->code, $shift->work_date->format('dmy'), $shift->codeNumber($seq, 'collection_seq'));
    }

    /**
     * Cấp số thứ tự lần thu kế tiếp của ca. Tăng thẳng trong cơ sở dữ liệu (giữ khóa dòng ca tới hết
     * giao dịch) nên hai lần thu cùng lúc không trùng số, kể cả khi [$shift] là bản đọc từ trước.
     */
    private function nextCollectionSeq(Shift $shift): int
    {
        Shift::query()->whereKey($shift->id)->increment('collection_seq');
        $seq = (int) Shift::query()->whereKey($shift->id)->value('collection_seq');
        $shift->forceFill(['collection_seq' => $seq])->syncOriginalAttribute('collection_seq');

        return $seq;
    }

    private function lockCollection(Stall $stall, int $collectionId): DebtCollection
    {
        $collection = DebtCollection::query()
            ->where('stall_id', $stall->id)
            ->whereKey($collectionId)
            ->lockForUpdate()
            ->first();

        if ($collection === null) {
            throw new DomainException('Không tìm thấy lần thu nợ này.', 'COLLECTION_NOT_FOUND', 404);
        }

        return $collection;
    }
}
