<?php

namespace App\Services\Crm;

use App\Enums\ReceiptStatus;
use App\Exceptions\DomainException;
use App\Models\Receipt;
use App\Models\ReceiptExpense;
use App\Models\User;
use App\Services\Activity;
use Illuminate\Support\Facades\DB;

/**
 * Chi phí phát sinh của phiếu nhập: thêm, sửa, xóa, mỗi lần ghi Nhật ký và Lịch sử phiếu.
 * Là chi phí của thương lái nên chỉ người có quyền giá vốn được xem và ghi; phiếu đã hủy thì thôi.
 */
class ReceiptExpenseService
{
    /** @param  array{kind: string, amount: int, note?: string|null}  $data */
    public function add(User $actor, Receipt $receipt, array $data): ReceiptExpense
    {
        $this->assertOpen($actor, $receipt);

        return DB::transaction(function () use ($actor, $receipt, $data): ReceiptExpense {
            $expense = $receipt->expenses()->create([
                'kind' => $data['kind'],
                'amount' => $data['amount'],
                'note' => $data['note'] ?? null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            $this->log($actor, $receipt, 'receipt.expense_added', $expense->kind, null, self::text($expense),
                'Thêm chi phí phát sinh "'.$expense->kind.'" '.self::money($expense->amount));

            return $expense;
        });
    }

    /** @param  array{kind: string, amount: int, note?: string|null}  $data */
    public function update(User $actor, Receipt $receipt, ReceiptExpense $expense, array $data): ReceiptExpense
    {
        $this->assertOpen($actor, $receipt);
        $before = self::text($expense);

        $expense->fill([
            'kind' => $data['kind'],
            'amount' => $data['amount'],
            'note' => $data['note'] ?? null,
        ]);

        if (! $expense->isDirty()) {
            return $expense;
        }

        return DB::transaction(function () use ($actor, $receipt, $expense, $before): ReceiptExpense {
            $expense->fill(['updated_by' => $actor->id])->save();
            $this->log($actor, $receipt, 'receipt.expense_updated', $expense->kind, $before, self::text($expense),
                'Sửa chi phí phát sinh "'.$expense->kind.'" thành '.self::money($expense->amount));

            return $expense;
        });
    }

    public function delete(User $actor, Receipt $receipt, ReceiptExpense $expense): void
    {
        $this->assertOpen($actor, $receipt);

        DB::transaction(function () use ($actor, $receipt, $expense): void {
            $expense->delete();
            $this->log($actor, $receipt, 'receipt.expense_deleted', $expense->kind, self::text($expense), null,
                'Xóa chi phí phát sinh "'.$expense->kind.'" '.self::money($expense->amount));
        });
    }

    private function assertOpen(User $actor, Receipt $receipt): void
    {
        if (! CrmAccess::seesCost($actor)) {
            throw DomainException::forbidden('Cần quyền xem giá vốn để ghi chi phí phát sinh của phiếu.', 'COST_FORBIDDEN');
        }

        if ($receipt->status === ReceiptStatus::Cancelled) {
            throw DomainException::conflict('Phiếu đã hủy nên không ghi chi phí được nữa.', 'RECEIPT_CANCELLED');
        }
    }

    private function log(User $actor, Receipt $receipt, string $action, string $kind, ?string $before, ?string $after, string $text): void
    {
        // Dòng "expense" chỉ hiện với người có quyền giá vốn, xem CrmPresent::activityNeedsCost().
        Activity::log($receipt->stall_id, $actor, $action, $receipt, ['kind' => 'expense', 'text' => $text], $receipt->code.', '.$kind, $before, $after);
    }

    private static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }

    private static function text(ReceiptExpense $expense): string
    {
        $text = self::money($expense->amount);

        return $expense->note === null ? $text : $text.' ('.$expense->note.')';
    }
}
