<?php

namespace App\Http\Controllers\Crm;

use App\Models\Receipt;
use App\Models\ReceiptExpense;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\ReceiptExpenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Chi phí phát sinh trên chi tiết phiếu nhập: loại chi gõ tự do, số tiền, ghi chú. */
class ReceiptExpenseController extends CrmController
{
    public function __construct(private readonly ReceiptExpenseService $expenses) {}

    public function store(Request $request, Receipt $receipt): RedirectResponse
    {
        CrmAccess::assertStall($this->user($request), $receipt->stall_id);
        $this->expenses->add($this->user($request), $receipt, $this->validated($request));

        return back()->with('success', 'Đã thêm chi phí phát sinh.');
    }

    public function update(Request $request, Receipt $receipt, ReceiptExpense $expense): RedirectResponse
    {
        CrmAccess::assertStall($this->user($request), $receipt->stall_id);
        abort_unless($expense->receipt_id === $receipt->id, 404);
        $this->expenses->update($this->user($request), $receipt, $expense, $this->validated($request));

        return back()->with('success', 'Đã lưu chi phí phát sinh.');
    }

    public function destroy(Request $request, Receipt $receipt, ReceiptExpense $expense): RedirectResponse
    {
        CrmAccess::assertStall($this->user($request), $receipt->stall_id);
        abort_unless($expense->receipt_id === $receipt->id, 404);
        $this->expenses->delete($this->user($request), $receipt, $expense);

        return back()->with('success', 'Đã xóa chi phí phát sinh.');
    }

    /** @return array{kind: string, amount: int, note: string|null} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['kind' => 'loại chi', 'amount' => 'số tiền', 'note' => 'ghi chú']);
        $note = trim((string) ($data['note'] ?? ''));

        return [
            'kind' => trim((string) $data['kind']),
            'amount' => (int) $data['amount'],
            'note' => $note === '' ? null : $note,
        ];
    }
}
