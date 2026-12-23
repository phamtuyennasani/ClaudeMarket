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
     * Thương lái thu nợ trực tiếp trên CRM. Tiền về thẳng thương lái nên lần thu không thuộc ca nào:
     * không cộng vào tiền đã thu và tiền phải nộp của vựa. Vựa được báo để không thu lại lần nữa.
     */
    public function collectByWholesaler(User $actor, Customer $customer, int $amount, PaymentMethod $method, ?string $note = null): DebtCollection
    {
        return DB::transaction(function () use ($actor, $customer, $amount, $method, $note) {
            // Khóa vựa trước để hai lần thu cùng lúc ở một vựa không trùng số thứ tự.
            $stall = Stall::query()->whereKey($customer->stall_id)->lockForUpdate()->firstOrFail();
            $customer = $this->lockCustomer($stall, $customer->id);
            $before = $customer->debt_balance;

            if ($amount > $before) {
                throw DomainException::invalid(
                    'Không thu quá số nợ hiện tại là '.self::money($before).'.',
                    'COLLECTION_EXCEEDS_DEBT',
                    ['debt_balance' => $before],
                );
            }

            $collection = $this->recordCollection($customer, $amount, null, $actor, null, $note, $method);

            Activity::log($stall->id, $actor, 'debt.collected_by_wholesaler', $collection, [
                'customer_id' => $customer->id,
                'amount' => $amount,
                'payment_method' => $method->value,
                'debt_after' => $customer->debt_balance,
            ], $customer->name.', '.$collection->code, 'Nợ '.self::money($before), 'Thu '.self::money($amount).' '.mb_strtolower($method->label()).', còn nợ '.self::money($customer->debt_balance));

            Notifier::stall($stall->id, 'debt.collected', 'Thương lái đã thu nợ khách', sprintf(
                '%s trả thương lái %s, còn nợ %s. Tiền này thương lái giữ, vựa không thu lại và không nộp.',
                $customer->name, self::money($amount), self::money($customer->debt_balance),
            ), ['customer_id' => $customer->id, 'collection_id' => $collection->id]);

            return $collection;
        });
    }

    /**
     * Thương lái điều chỉnh sổ nợ trên CRM: [$change] dương là tăng nợ, âm là giảm nợ. Chỉ thêm một dòng sổ
     * kèm lý do, các dòng cũ giữ nguyên; không phải tiền thu nên không vào ca và không vào tiền đã thu.
     */
    public function adjust(User $actor, Customer $customer, int $change, string $reason): DebtEntry
    {
        return DB::transaction(function () use ($actor, $customer, $change, $reason) {
            $customer = $this->lockCustomer($customer->stall()->firstOrFail(), $customer->id);
            $before = $customer->debt_balance;

            if ($before + $change < 0) {
                throw DomainException::invalid(
                    'Không giảm quá số nợ hiện tại là '.self::money($before).'.',
                    'DEBT_WOULD_BE_NEGATIVE',
                    ['debt_balance' => $before],
                );
            }

            $entry = $this->post($customer, DebtEntryType::Adjustment, $change, null, $actor, note: $reason);

            Activity::log($customer->stall_id, $actor, 'debt.adjusted', $customer, [
                'customer_id' => $customer->id,
                'change' => $change,
                'reason' => $reason,
                'debt_after' => $customer->debt_balance,
            ], $customer->name.', '.$reason, 'Nợ '.self::money($before), 'Nợ '.self::money($customer->debt_balance));

            Notifier::stall($customer->stall_id, 'debt.adjusted', 'Thương lái điều chỉnh sổ nợ', sprintf(
                '%s: %s nợ %s, còn nợ %s. Lý do: %s.',
                $customer->name, $change > 0 ? 'tăng' : 'giảm', self::money(abs($change)), self::money($customer->debt_balance), rtrim($reason, '.'),
            ), ['customer_id' => $customer->id]);

            return $entry;
        });
    }

    /**
     * Dùng chung cho thu nợ riêng và phần tiền dư lúc thanh toán đơn. Tiền dư của đơn
     * theo hình thức trả của đơn đó. Không có [$shift] là thương lái thu trực tiếp trên CRM.
     */
    public function recordCollection(Customer $customer, int $amount, ?Shift $shift, User $user, ?Sale $sale = null, ?string $note = null, ?PaymentMethod $method = null, ?CarbonInterface $offlineAt = null): DebtCollection
    {
        if ($shift === null) {
            [$seq, $code] = $this->nextWholesalerCode($customer);
        } else {
            $seq = $this->nextCollectionSeq($shift);
            $code = self::collectionCode($shift, $seq);
        }

        $collection = DebtCollection::create([
            'code' => $code,
            'seq' => $seq,
            'stall_id' => $customer->stall_id,
            'customer_id' => $customer->id,
            'shift_id' => $shift?->id,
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
     * Sửa số tiền, và ghi chú, hình thức trả nếu có gửi, của lần thu còn nằm trong ca đang mở.
     * [$note] là null thì giữ ghi chú cũ, chuỗi rỗng thì bỏ ghi chú.
     */
    public function updateCollection(Stall $stall, User $user, int $collectionId, int $amount, ?string $note = null, ?PaymentMethod $method = null): DebtCollection
    {
        return DB::transaction(function () use ($stall, $user, $collectionId, $amount, $note, $method) {
            $shift = $this->shifts->current($stall, lock: true);
            $collection = $this->lockCollection($stall, $collectionId);

            if ($collection->isReversed()) {
                throw DomainException::conflict('Lần thu này đã đảo nên không sửa được.', 'COLLECTION_REVERSED');
            }

            if ($collection->isByWholesaler()) {
                throw DomainException::conflict(
                    'Lần thu này do thương lái thu trên CRM nên không sửa được. Nhập sai thì thương lái đảo rồi thu lại.',
                    'COLLECTION_BY_WHOLESALER',
                );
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
                $collection->note = $note === '' ? null : $note;
            }
            if ($method !== null) {
                $collection->payment_method = $method;
            }
            $collection->save();

            DebtEntry::query()
                ->where('collection_id', $collection->id)
                ->where('type', DebtEntryType::Collection)
                ->update(['amount' => -$amount, 'note' => $collection->note]);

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
     * Lần thương lái thu trên CRM không thuộc ca nào nên đảo cũng không vào ca, và chỉ người dùng CRM đảo được.
     */
    public function reverseCollection(Stall $stall, User $user, int $collectionId, string $reason): DebtCollection
    {
        return DB::transaction(function () use ($stall, $user, $collectionId, $reason) {
            // Có thuộc ca hay không là cố định từ lúc thu nên đọc trước được; ca phải khóa trước lần thu.
            $byWholesaler = DebtCollection::query()->where('stall_id', $stall->id)->whereKey($collectionId)->whereNull('shift_id')->exists();
            $shift = $byWholesaler ? null : $this->shifts->current($stall, lock: true);
            $collection = $this->lockCollection($stall, $collectionId);

            if ($byWholesaler && ! $user->usesCrm()) {
                throw DomainException::conflict(
                    'Lần thu này do thương lái thu trên CRM nên vựa không đảo được.',
                    'COLLECTION_BY_WHOLESALER',
                );
            }

            if ($collection->isReversed()) {
                throw DomainException::conflict('Lần thu này đã được đảo rồi.', 'COLLECTION_REVERSED');
            }

            $customer = $this->lockCustomer($stall, $collection->customer_id);
            $before = $customer->debt_balance;

            $collection->forceFill([
                'reversed_at' => now(),
                'reversed_by' => $user->id,
                'reversal_shift_id' => $shift?->id,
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
            ], $customer->name.', '.$collection->code, 'Nợ '.self::money($before), 'Nợ '.self::money($customer->debt_balance).', '.$reason);

            // Vựa tự đảo thì đã biết; thương lái đảo trên CRM thì báo vựa.
            if ($user->usesCrm()) {
                Notifier::stall($stall->id, 'debt.collection_reversed', 'Thương lái đảo một lần thu nợ', sprintf(
                    '%s: đảo lần thu %s số tiền %s, còn nợ %s.%s Lý do: %s.',
                    $customer->name, $collection->code, self::money($collection->amount), self::money($customer->debt_balance),
                    $shift === null ? '' : ' Số này trừ vào tiền của ca đang mở.', rtrim($reason, '.'),
                ), ['customer_id' => $customer->id, 'collection_id' => $collection->id]);
            }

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

    /**
     * Số thứ tự và mã lần thu của thương lái, đánh theo vựa và ngày: TL-A1-231226-001. Không bắt đầu bằng TN để
     * webhook ngân hàng không nhầm với mã thu nợ của vựa. Nơi gọi đã khóa dòng vựa.
     *
     * @return array{0: int, 1: string}
     */
    private function nextWholesalerCode(Customer $customer): array
    {
        $prefix = sprintf('TL-%s-%s-', $customer->stall()->firstOrFail()->code, MarketTime::today()->format('dmy'));
        $seq = 1 + (int) DebtCollection::query()
            ->where('stall_id', $customer->stall_id)
            ->whereNull('shift_id')
            ->where('code', 'like', $prefix.'%')
            ->max('seq');

        return [$seq, $prefix.sprintf('%03d', $seq)];
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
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
