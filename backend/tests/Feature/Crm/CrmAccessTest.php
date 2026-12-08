<?php

namespace Tests\Feature\Crm;

use App\Models\Receipt;
use App\Models\Stall;
use App\Services\Crm\CrmAccess;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CrmAccessTest extends CrmTestCase
{
    public function test_owner_gets_the_top_level_of_every_feature_and_sees_all_stalls(): void
    {
        foreach (CrmAccess::FEATURES as $feature => $def) {
            $this->assertSame($def['max'], CrmAccess::level($this->admin, $feature), $feature);
        }

        $this->assertTrue(CrmAccess::seesCost($this->admin));
        $this->assertNull(CrmAccess::stallIds($this->admin));
        $this->assertTrue(CrmAccess::inScope($this->admin, $this->stallB->id));
        // Mục chỉ xem thì chủ đầu mối cũng không có nút thao tác.
        $this->assertFalse(CrmAccess::canAct($this->admin, 'sales'));
        $this->assertTrue(CrmAccess::canAct($this->admin, 'receipts'));
    }

    public function test_levels_follow_the_three_templates(): void
    {
        $warehouse = $this->makeWholesale('warehouse');
        $accountant = $this->makeWholesale('accountant');
        $viewer = $this->makeWholesale('viewer');

        $this->assertTrue(CrmAccess::canAct($warehouse, 'receipts'));
        $this->assertTrue(CrmAccess::canAct($warehouse, 'stock'));
        $this->assertTrue(CrmAccess::canView($warehouse, 'sales'));
        $this->assertFalse(CrmAccess::canAct($warehouse, 'sales'));
        $this->assertSame(CrmAccess::NONE, CrmAccess::level($warehouse, 'payables'));
        $this->assertSame(CrmAccess::NONE, CrmAccess::level($warehouse, 'reports_hub'));
        $this->assertSame(CrmAccess::NONE, CrmAccess::level($warehouse, 'cat_staff'));
        $this->assertFalse(CrmAccess::seesCost($warehouse));

        $this->assertTrue(CrmAccess::canAct($accountant, 'payables'));
        $this->assertTrue(CrmAccess::canAct($accountant, 'customers'));
        $this->assertSame(CrmAccess::VIEW, CrmAccess::level($accountant, 'reports_hub'));
        $this->assertSame(CrmAccess::VIEW, CrmAccess::level($accountant, 'stock'));
        $this->assertTrue(CrmAccess::seesCost($accountant));

        $this->assertSame(CrmAccess::VIEW, CrmAccess::level($viewer, 'receipts'));
        $this->assertFalse(CrmAccess::canAct($viewer, 'receipts'));
        $this->assertSame(CrmAccess::NONE, CrmAccess::level($viewer, 'notifications'));
        $this->assertFalse(CrmAccess::seesCost($viewer));
    }

    public function test_cost_features_are_locked_without_cost_permission(): void
    {
        $noCost = $this->makeWholesale('accountant', cost: false);

        $this->assertSame(CrmAccess::NONE, CrmAccess::level($noCost, 'payables'));
        $this->assertSame(CrmAccess::NONE, CrmAccess::level($noCost, 'reports_hub'));
        // Mục không dính giá vốn thì giữ nguyên.
        $this->assertTrue(CrmAccess::canAct($noCost, 'receipts'));
    }

    public function test_levels_are_capped_and_unknown_features_give_nothing(): void
    {
        $user = $this->makeWholesale('viewer', levels: ['sales' => 2, 'activity' => 2, 'receipts' => 2]);

        $this->assertSame(CrmAccess::VIEW, CrmAccess::level($user, 'sales'));
        $this->assertSame(CrmAccess::VIEW, CrmAccess::level($user, 'activity'));
        $this->assertSame(CrmAccess::ACT, CrmAccess::level($user, 'receipts'));
        $this->assertSame(CrmAccess::NONE, CrmAccess::level($user, 'khong_co_muc_nay'));
    }

    public function test_inactive_accounts_and_stall_staff_have_no_crm_access(): void
    {
        $stopped = $this->makeWholesale('accountant');
        $stopped->forceFill(['is_active' => false])->save();

        $this->assertSame(CrmAccess::NONE, CrmAccess::level($stopped, 'receipts'));
        $this->assertFalse(CrmAccess::canView($stopped, 'payables'));

        $this->assertSame(CrmAccess::NONE, CrmAccess::level($this->staff, 'receipts'));
        $this->assertFalse(CrmAccess::seesCost($this->staff));
        $this->assertSame(['act' => 0, 'view' => 0, 'none' => count(CrmAccess::FEATURES)], CrmAccess::summary($this->staff));
    }

    public function test_selected_stall_scope(): void
    {
        $user = $this->makeWholesale('warehouse', [$this->stallB]);

        $this->assertSame([$this->stallB->id], CrmAccess::stallIds($user));
        $this->assertTrue(CrmAccess::inScope($user, $this->stallB->id));
        $this->assertFalse(CrmAccess::inScope($user, $this->stall->id));
        $this->assertSame(['A2'], array_column(CrmAccess::stalls($user), 'code'));

        CrmAccess::assertStall($user, $this->stallB->id);

        $this->expectException(NotFoundHttpException::class);
        CrmAccess::assertStall($user, $this->stall->id);
    }

    public function test_all_stalls_scope_includes_stalls_created_later(): void
    {
        $user = $this->makeWholesale('viewer');
        $late = Stall::create(['code' => 'A3', 'name' => 'Sạp A3']);

        $this->assertNull(CrmAccess::stallIds($user));
        $this->assertTrue(CrmAccess::inScope($user, $late->id));
        $this->assertSame(['A1', 'A2', 'A3'], array_column(CrmAccess::stalls($user), 'code'));
    }

    public function test_scope_filters_a_query_by_stall(): void
    {
        $this->makeReceipt($this->stall, 'PN-081226-01', [['Cà tím', 'Thùng 20 kg', 5]]);
        $this->makeReceipt($this->stallB, 'PN-081226-02', [['Su su', 'Bịch 10 kg', 5]]);

        $selected = $this->makeWholesale('warehouse', [$this->stallB]);

        $this->assertSame(['PN-081226-02'], CrmAccess::scope(Receipt::query(), $selected)->pluck('code')->all());
        $this->assertSame(2, CrmAccess::scope(Receipt::query(), $this->admin)->count());
        $this->assertSame(2, CrmAccess::scope(Receipt::query(), $this->makeWholesale('viewer'))->count());
    }

    public function test_normalize_cleans_a_submitted_permission_table(): void
    {
        $levels = CrmAccess::normalize(['receipts' => 5, 'sales' => 2, 'payables' => 2, 'stock' => -1, 'muc_la' => 2], false);

        $this->assertSame(array_keys(CrmAccess::FEATURES), array_keys($levels));
        $this->assertSame(2, $levels['receipts']);
        $this->assertSame(1, $levels['sales']);
        $this->assertSame(0, $levels['payables']);
        $this->assertSame(0, $levels['stock']);
        $this->assertArrayNotHasKey('muc_la', $levels);

        $this->assertSame(2, CrmAccess::normalize(['payables' => 2], true)['payables']);
    }

    public function test_template_detection_and_summary_counts(): void
    {
        foreach (CrmAccess::TEMPLATES as $key => $tpl) {
            $this->assertSame($key, CrmAccess::templateOf($tpl['levels'], $tpl['cost']));
        }

        $custom = ['shifts' => 2] + CrmAccess::TEMPLATES['warehouse']['levels'];
        $this->assertSame('custom', CrmAccess::templateOf($custom, false));
        // Cùng bảng quyền nhưng khác quyền giá vốn thì không còn là mẫu đó.
        $this->assertSame('custom', CrmAccess::templateOf(CrmAccess::TEMPLATES['accountant']['levels'], false));

        $summary = CrmAccess::summary($this->makeWholesale('warehouse'));
        $this->assertSame(['act' => 2, 'view' => 7, 'none' => count(CrmAccess::FEATURES) - 9], $summary);
    }
}
