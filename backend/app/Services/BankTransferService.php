<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\BankTransfer;
use App\Models\DebtCollection;
use App\Models\Sale;
use App\Models\Stall;
use App\Support\MarketTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tiền chuyển khoản SePay báo về (webhook): ghi lại, tìm mã đơn (DB-…) hoặc mã thu nợ (TN-…)
 * trong nội dung để gắn vào đúng chứng từ, rồi báo cho vựa.
 *
 * App hiện mã QR với nội dung là mã chứng từ, nhưng nhiều ngân hàng bỏ dấu gạch hay chèn thêm chữ
 * ("MBVCB.123.DBA1111226007.CT tu…"), nên mã được dò theo từng mã vựa, bỏ qua mọi ký tự không
 * phải chữ hoặc số giữa các phần.
 *
 * Trạng thái tiền về của một chứng từ ({@see self::status()}) tính từ các giao dịch đã gắn, không
 * đổi số tiền đã ghi của đơn hay lần thu.
 */
final class BankTransferService
{
    private const PROVIDER = 'sepay';

    /** Giao dịch từ nút gửi thử và chế độ thử của SePay, không phải tiền thật. */
    public const TEST_PROVIDER = 'sepay_test';

    /**
     * Ghi một giao dịch SePay báo về. SePay gửi lại giao dịch đã ghi (retry, gửi lại tay) thì trả
     * bản cũ và không báo lần nữa.
     *
     * Giao dịch thử ($test) chỉ ghi để hiện ở CRM: không gắn vào đơn hay lần thu dù nội dung có mã,
     * vì không có tiền thật về. SePay gửi thử luôn với `id` bằng 0 nên chống trùng theo cả nội dung.
     *
     * @param  array<string, mixed>  $payload
     * @return array{0: BankTransfer, 1: bool} giao dịch và có phải lần ghi đầu tiên không
     */
    public function record(array $payload, bool $test = false): array
    {
        $provider = $test ? self::TEST_PROVIDER : self::PROVIDER;
        // 15 chữ số hex là 60 bit, vừa cột số nguyên.
        $providerId = $test ? (int) hexdec(substr(hash('sha256', (string) json_encode($payload)), 0, 15)) : (int) $payload['id'];
        $existing = $this->find($provider, $providerId);
        if ($existing !== null) {
            return [$existing, false];
        }

        $incoming = strtolower((string) ($payload['transferType'] ?? 'in')) !== 'out';
        $content = self::text($payload['content'] ?? null);
        $description = self::text($payload['description'] ?? null);
        $code = self::text($payload['code'] ?? null);
        $match = $incoming && ! $test ? $this->findDocument(implode(' ', array_filter([$content, $code, $description]))) : null;

        try {
            $transfer = BankTransfer::query()->create([
                'provider' => $provider,
                'provider_id' => $providerId,
                'gateway' => Str::limit(self::text($payload['gateway'] ?? null) ?? '', 60, '') ?: null,
                'account_number' => Str::limit(self::text($payload['accountNumber'] ?? null) ?? '', 40, '') ?: null,
                'sub_account' => Str::limit(self::text($payload['subAccount'] ?? null) ?? '', 60, '') ?: null,
                'transfer_type' => $incoming ? 'in' : 'out',
                'amount' => max(0, (int) ($payload['transferAmount'] ?? 0)),
                'content' => $content,
                'description' => $description,
                'reference_code' => Str::limit(self::text($payload['referenceCode'] ?? null) ?? '', 100, '') ?: null,
                'transacted_at' => self::transactedAt($payload['transactionDate'] ?? null),
                'stall_id' => $match['stall_id'] ?? null,
                'sale_id' => isset($match['sale']) ? $match['sale']->id : null,
                'debt_collection_id' => isset($match['collection']) ? $match['collection']->id : null,
                'matched_code' => $match['code'] ?? null,
                'status' => ! $incoming ? BankTransfer::OUTGOING : ($match === null ? BankTransfer::UNMATCHED : BankTransfer::MATCHED),
                'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Hai lần gửi cùng một giao dịch tới cùng lúc: lần kia đã ghi.
            return [$this->find($provider, $providerId) ?? throw new \RuntimeException('Giao dịch vừa ghi không đọc lại được.'), false];
        }

        if ($match !== null) {
            $this->notify($transfer, $match);
        }

        return [$transfer, true];
    }

    /**
     * Tiền về của một đơn: chỉ có khi đơn trả bằng chuyển khoản, hoặc đã có tiền chuyển khoản mang
     * mã đơn. Số cần nhận là tiền khách đưa (`cash_given`).
     *
     * @return array<string, mixed>|null
     */
    public static function forSale(Sale $sale): ?array
    {
        $transfers = $sale->bankTransfers()->orderBy('id')->get();
        if ($transfers->isEmpty() && ($sale->payment_method !== PaymentMethod::Transfer || $sale->cash_given <= 0)) {
            return null;
        }

        return ['code' => $sale->code] + self::status($sale->cash_given, $transfers);
    }

    /**
     * Tiền về của một lần thu nợ trả bằng chuyển khoản (không tính phần tiền dư của đơn: khách
     * chuyển theo mã đơn).
     *
     * @return array<string, mixed>|null
     */
    public static function forCollection(DebtCollection $collection): ?array
    {
        $transfers = $collection->bankTransfers()->orderBy('id')->get();
        if ($transfers->isEmpty() && ($collection->payment_method !== PaymentMethod::Transfer || $collection->sale_id !== null)) {
            return null;
        }

        return ['code' => $collection->code] + self::status($collection->amount, $transfers);
    }

    /**
     * waiting: chưa thấy tiền; partial: nhận chưa đủ; received: nhận đúng số; over: nhận nhiều hơn.
     *
     * @param  Collection<int, BankTransfer>  $transfers
     * @return array<string, mixed>
     */
    public static function status(int $expected, Collection $transfers): array
    {
        $received = (int) $transfers->sum('amount');
        $last = $transfers->last();

        return [
            'status' => match (true) {
                $received === 0 => 'waiting',
                $received < $expected => 'partial',
                $received === $expected => 'received',
                default => 'over',
            },
            'expected_amount' => $expected,
            'received_amount' => $received,
            'remaining_amount' => max(0, $expected - $received),
            'received_at' => $last === null ? null : MarketTime::iso($last->transacted_at ?? $last->created_at),
            'gateway' => $last?->gateway,
            'transfers_count' => $transfers->count(),
        ];
    }

    /**
     * Tìm mã đơn hoặc mã thu nợ trong nội dung chuyển khoản: "DB-A1-111226-007", "DBA1111226007",
     * "DB A1 111226 007" đều ra đơn DB-A1-111226-007 của vựa A1.
     *
     * @return array{code: string, stall_id: int, sale?: Sale, collection?: DebtCollection}|null
     */
    public function findDocument(string $text): ?array
    {
        $upper = Str::upper(Str::ascii($text));
        if ($upper === '' || ! preg_match('/DB|TN/', $upper)) {
            return null;
        }

        foreach (Stall::query()->orderBy('id')->get(['id', 'code']) as $stall) {
            $letters = (string) preg_replace('/[^A-Z0-9]/', '', Str::upper($stall->code));
            if ($letters === '') {
                continue;
            }

            $stallPattern = implode('[^A-Z0-9]*', array_map(fn (string $c): string => preg_quote($c, '/'), str_split($letters)));
            $pattern = '/(DB|TN)[^A-Z0-9]*'.$stallPattern.'[^A-Z0-9]*(\d{6})[^A-Z0-9]*(\d{3,4})/';
            if (! preg_match_all($pattern, $upper, $found, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($found as [, $prefix, $date, $digits]) {
                // Số thứ tự có 3 chữ số (007), từ đơn thứ 1000 thì 4 chữ số; chữ số thứ tư có thể
                // là chữ ngân hàng ghi nối liền phía sau.
                $seqs = strlen($digits) === 4 && $digits[0] !== '0' ? [$digits, substr($digits, 0, 3)] : [substr($digits, 0, 3)];
                foreach ($seqs as $seq) {
                    $code = sprintf('%s-%s-%s-%s', $prefix, $stall->code, $date, $seq);
                    $document = $prefix === 'DB'
                        ? Sale::query()->where('stall_id', $stall->id)->where('code', $code)->first()
                        : DebtCollection::query()->where('stall_id', $stall->id)->where('code', $code)->first();
                    if ($document instanceof Sale) {
                        return ['code' => $code, 'stall_id' => $stall->id, 'sale' => $document];
                    }
                    if ($document instanceof DebtCollection) {
                        return ['code' => $code, 'stall_id' => $stall->id, 'collection' => $document];
                    }
                }
            }
        }

        return null;
    }

    private function find(string $provider, int $providerId): ?BankTransfer
    {
        return BankTransfer::query()->where('provider', $provider)->where('provider_id', $providerId)->first();
    }

    /**
     * Báo nhân viên vựa (hộp thư và thông báo đẩy trên app): app đang hiện mã QR thì tự chuyển
     * sang màn đã nhận tiền, xem `GET /sales/{id}/transfer`.
     *
     * @param  array{code: string, stall_id: int, sale?: Sale, collection?: DebtCollection}  $match
     */
    private function notify(BankTransfer $transfer, array $match): void
    {
        $sale = $match['sale'] ?? null;
        $collection = $match['collection'] ?? null;
        $status = $sale !== null
            ? self::forSale($sale)
            : ($collection !== null ? self::forCollection($collection) : null);
        if ($status === null) {
            return;
        }

        $what = $sale !== null ? 'đơn '.$match['code'] : 'lần thu nợ '.$match['code'];
        $who = $sale !== null
            ? ($sale->customer?->name ?? 'Khách lẻ')
            : ($collection?->customer?->name ?? '');
        $via = trim(($transfer->gateway ?? '').' lúc '.MarketTime::local($transfer->transacted_at ?? $transfer->created_at)->format('H:i'));

        [$kind, $title, $body] = match ($status['status']) {
            'partial' => [
                'transfer.mismatch',
                'Mới nhận '.self::money($status['received_amount']).' / '.self::money($status['expected_amount']),
                Str::ucfirst($what).($who === '' ? '' : ', '.$who).' còn thiếu '.self::money($status['remaining_amount']).'. '.$via.'.',
            ],
            'over' => [
                'transfer.mismatch',
                'Nhận chuyển khoản dư '.self::money($status['received_amount'] - $status['expected_amount']),
                Str::ucfirst($what).($who === '' ? '' : ', '.$who).' ghi '.self::money($status['expected_amount']).', đã nhận '.self::money($status['received_amount']).'. '.$via.'.',
            ],
            // Chuyển nhiều lần (thiếu rồi chuyển thêm) thì báo tổng đã đủ, kèm số của lần cuối.
            default => $status['transfers_count'] > 1 ? [
                'transfer.received',
                'Đã nhận đủ chuyển khoản '.self::money($status['received_amount']),
                Str::ucfirst($what).($who === '' ? '' : ', '.$who).'. Lần cuối '.self::money($transfer->amount).', '.$via.'.',
            ] : [
                'transfer.received',
                'Đã nhận chuyển khoản '.self::money($transfer->amount),
                Str::ucfirst($what).($who === '' ? '' : ', '.$who).'. '.$via.'.',
            ],
        };

        $data = $sale !== null
            ? ['sale_id' => $sale->id, 'bank_transfer_id' => $transfer->id]
            : ['collection_id' => $collection?->id, 'customer_id' => $collection?->customer_id, 'bank_transfer_id' => $transfer->id];

        try {
            Notifier::stall($match['stall_id'], $kind, $title, $body, $data);
        } catch (Throwable $e) {
            // Thông báo lỗi (máy chủ đẩy tin trục trặc) không được làm SePay gửi lại giao dịch đã ghi.
            report($e);
        }
    }

    private static function text(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /** Giờ giao dịch SePay gửi ("2024-07-02 11:08:33", giờ Việt Nam); sai dạng thì lấy giờ nhận. */
    private static function transactedAt(mixed $value): CarbonImmutable
    {
        if (is_string($value) && $value !== '') {
            try {
                $at = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $value, MarketTime::tz());
                if ($at instanceof CarbonImmutable) {
                    return $at->setTimezone((string) config('app.timezone'));
                }
            } catch (Throwable) {
                // Rơi xuống giờ nhận.
            }
        }

        return CarbonImmutable::now();
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }
}
