<?php

namespace Tests\Feature\Crm;

use App\Models\Receipt;
use App\Services\Crm\TodoService;
use App\Services\ReceiptService;
use App\Services\ShiftService;
use App\Support\MarketSettings;

class TodoServiceTest extends CrmTestCase
{
    private TodoService $todos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->todos = app(TodoService::class);
    }

    /**
     * Mỗi nhóm một phiếu: quá hạn giá cho lái (A1, nhận 05/12), chờ nhận (A1), nhận thiếu (A1), nhận dư mà đã đủ giá (A1),
     * thiếu giá vốn (A2).
     *
     * @return array<string, Receipt>
     */
    private function oneReceiptPerGroup(): array
    {
        $this->at('2026-12-05 21:00');
        $overdue = $this->receivedReceipt($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
        ]);

        $this->at('2026-12-08 13:42');

        return [
            'bao_overdue' => $overdue,
            'waiting' => $this->sendReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt']]),
            'short' => $this->receivedReceipt($this->stall, [
                ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
                ['Bắp cải', 'Ký', 100, 'Đà Lạt', 12000],
            ], ['Cà tím' => 8]),
            'over' => $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 4, 'Đà Lạt', 95000, 80000, 60000]], ['Su su' => 6]),
            'missing_cost' => $this->receivedReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000]]),
        ];
    }

    public function test_owner_sees_one_count_per_group(): void
    {
        $receipts = $this->oneReceiptPerGroup();

        $this->assertSame(
            ['waiting' => 1, 'short' => 1, 'over' => 1, 'bao_overdue' => 1, 'missing_cost' => 1, 'unclosed_shifts' => 0, 'unconfirmed_shifts' => 0],
            $this->todos->counts($this->admin),
        );

        $lists = $this->todos->lists($this->admin);

        foreach (TodoService::GROUPS as $group) {
            $this->assertSame([$receipts[$group]->code], array_column($lists[$group], 'code'), $group);
        }

        $overdue = $lists['bao_overdue'][0];
        $this->assertSame(['id' => $this->stall->id, 'code' => 'A1', 'name' => 'Sạp A1'], $overdue['stall']);
        $this->assertSame(2, $overdue['lines_count']);
        $this->assertSame(3, $overdue['age_days']);
        $this->assertSame('received', $overdue['status']);

        // Phiếu thiếu hàng: đếm số dòng nhận thiếu.
        $this->assertSame(1, $lists['short'][0]['lines_count']);
        $this->assertSame(1, $lists['missing_cost'][0]['lines_count']);
        $this->assertSame('A2', $lists['missing_cost'][0]['stall']['code']);
        $this->assertSame([], $lists['unclosed_shifts']);
    }

    public function test_bao_price_is_overdue_only_after_the_due_day_ends(): void
    {
        // Nhận 13:42 ngày 08/12, hạn giá cho lái là hết ngày 10/12.
        $receipt = $this->receivedReceipt($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
            ['Bắp cải', 'Ký', 100, 'Đà Lạt', 12000],
        ]);

        $this->at('2026-12-10 23:59');
        $this->assertSame(0, $this->todos->receiptQuery('bao_overdue')->count());
        $this->assertSame([$receipt->id], $this->todos->baoDueToday()->pluck('id')->all());

        $this->at('2026-12-11 00:00');
        $this->assertSame([$receipt->id], $this->todos->receiptQuery('bao_overdue')->pluck('id')->all());
        $this->assertSame(0, $this->todos->baoDueToday()->count());

        $this->at('2026-12-09 12:00');
        $this->assertSame(0, $this->todos->baoDueToday()->count());

        // Nhập được một trong hai dòng thì vẫn quá hạn, còn một dòng thiếu.
        $this->at('2026-12-11 08:00');
        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000]]);
        $this->assertSame(1, $this->todos->lists($this->admin)['bao_overdue'][0]['lines_count']);

        // Vựa nhập nốt dòng còn lại thì phiếu ra khỏi nhóm.
        app(ReceiptService::class)->saveBaoPrices($this->stall, $this->staff, $receipt->id, [
            ['line_id' => $this->line($receipt, 'Bắp cải')->id, 'bao_price' => 9500],
        ]);
        $this->assertSame(0, $this->todos->receiptQuery('bao_overdue')->count());
        // Đủ giá cho lái nhưng chưa có giá vốn: chuyển sang nhóm thiếu giá vốn.
        $this->assertSame(1, $this->todos->counts($this->admin)['missing_cost']);
    }

    public function test_lines_that_received_nothing_need_no_price(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
        ], ['Su su' => 0]);

        $this->setPrices($receipt, ['Cà tím' => ['bao' => 300000, 'cost' => 250000]]);

        $this->at('2026-12-12 08:00');

        // Dòng Su su không về hàng nên không có lô, không tính là thiếu giá.
        $this->assertSame(0, $this->todos->receiptQuery('bao_overdue')->count());
        $this->assertSame(0, $this->todos->receiptQuery('missing_cost')->count());
        $this->assertSame(1, $this->todos->receiptQuery('short')->count());
    }

    public function test_missing_cost_group_needs_cost_permission(): void
    {
        $this->oneReceiptPerGroup();
        $warehouse = $this->makeWholesale('warehouse');

        $counts = $this->todos->counts($warehouse);

        $this->assertSame(['waiting' => 1, 'short' => 1, 'over' => 1, 'bao_overdue' => 1, 'unclosed_shifts' => 0, 'unconfirmed_shifts' => 0], $counts);
        $this->assertArrayNotHasKey('missing_cost', $this->todos->lists($warehouse));
        $this->assertSame(0, $this->todos->receiptQuery('missing_cost', $warehouse)->count());

        $this->assertSame(1, $this->todos->counts($this->makeWholesale('accountant'))['missing_cost']);
    }

    public function test_counts_follow_the_stall_scope(): void
    {
        $this->oneReceiptPerGroup();

        $onlyB = $this->makeWholesale('accountant', [$this->stallB]);
        $onlyA = $this->makeWholesale('accountant', [$this->stall]);

        $this->assertSame(
            ['waiting' => 0, 'short' => 0, 'over' => 0, 'bao_overdue' => 0, 'missing_cost' => 1, 'unclosed_shifts' => 0, 'unconfirmed_shifts' => 0],
            $this->todos->counts($onlyB),
        );
        $this->assertSame(
            ['waiting' => 1, 'short' => 1, 'over' => 1, 'bao_overdue' => 1, 'missing_cost' => 0, 'unclosed_shifts' => 0, 'unconfirmed_shifts' => 0],
            $this->todos->counts($onlyA),
        );
    }

    public function test_groups_are_hidden_without_the_feature_permission(): void
    {
        $this->oneReceiptPerGroup();

        $noReceipts = $this->makeWholesale('viewer', levels: ['receipts' => 0]);
        $this->assertSame(['unclosed_shifts' => 0, 'unconfirmed_shifts' => 0], $this->todos->counts($noReceipts));
        $this->assertSame(0, $this->todos->receiptQuery('waiting', $noReceipts)->count());

        $noShifts = $this->makeWholesale('viewer', levels: ['shifts' => 0]);
        $this->assertSame(['waiting' => 1, 'short' => 1, 'over' => 1, 'bao_overdue' => 1], $this->todos->counts($noShifts));
        $this->assertArrayNotHasKey('unclosed_shifts', $this->todos->lists($noShifts));

        $this->assertSame([], $this->todos->counts($this->staff));
        $this->assertSame([], $this->todos->lists($this->staff));
    }

    public function test_unknown_group_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->todos->receiptQuery('khong_co_nhom_nay');
    }

    public function test_unclosed_shift_shows_from_the_alert_time_of_the_next_day(): void
    {
        // Ca 08/12 của Sạp A1 có giao dịch. Ca của Sạp A2 rỗng nên không bao giờ tính.
        app(ShiftService::class)->current($this->stallB);

        $this->assertSame(0, $this->todos->counts($this->admin)['unclosed_shifts']);

        $this->at('2026-12-09 08:59');
        $this->assertSame(0, $this->todos->counts($this->admin)['unclosed_shifts']);

        $this->at('2026-12-09 09:00');
        $this->assertSame(1, $this->todos->counts($this->admin)['unclosed_shifts']);
        $this->assertSame([[
            'id' => app(ShiftService::class)->current($this->stall)->id,
            'stall' => ['id' => $this->stall->id, 'code' => 'A1', 'name' => 'Sạp A1'],
            'work_date' => '2026-12-08',
            'label' => 'Ca 08/12',
            'age_days' => 1,
        ]], $this->todos->lists($this->admin)['unclosed_shifts']);

        // Sang ngày kế mà vẫn chưa chốt: ca cũ hiện suốt, không biến mất trước 9 giờ.
        $this->at('2026-12-10 06:30');
        $this->assertSame(1, $this->todos->counts($this->admin)['unclosed_shifts']);
        $this->assertSame(2, $this->todos->lists($this->admin)['unclosed_shifts'][0]['age_days']);

        // Ngoài phạm vi vựa thì không thấy.
        $this->assertSame(0, $this->todos->counts($this->makeWholesale('warehouse', [$this->stallB]))['unclosed_shifts']);

        // Chốt xong thì hết. Ca mới mở ra còn rỗng.
        $this->closeShift($this->stall);
        $this->at('2026-12-11 10:00');
        $this->assertSame(0, $this->todos->counts($this->admin)['unclosed_shifts']);
    }

    public function test_unclosed_shift_time_follows_the_setting(): void
    {
        MarketSettings::put(['close_alert_time' => '10:30']);

        $this->at('2026-12-09 09:30');
        $this->assertSame(0, $this->todos->dueShifts('close_alert_time')->count());
        // Giờ nhắc vựa là cài đặt riêng, vẫn 07:00.
        $this->assertSame(1, $this->todos->dueShifts('close_remind_time')->count());

        $this->at('2026-12-09 10:30');
        $this->assertSame(1, $this->todos->dueShifts('close_alert_time')->count());
    }
}
