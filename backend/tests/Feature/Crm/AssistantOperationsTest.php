<?php

namespace Tests\Feature\Crm;

use App\Models\IdempotencyKey;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Crm\AssistantOperations;
use App\Services\Crm\ReceiptAdminService;
use App\Services\Crm\ReportAiSettings;
use App\Services\PushInstallations;
use App\Services\ShiftService;
use App\Support\MarketSettings;
use App\Support\SepayWebhook;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class AssistantOperationsTest extends CrmWebTestCase
{
    private const SAMPLE = [['Cà tím', 'Thùng 20 kg', 2, 'Đà Lạt', 350000, 320000, 290000]];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['market.report_assistant' => true, 'market.wholesale_staff' => true, 'services.report_ai.base_url' => 'https://1.1.1.1/v1', 'services.report_ai.model' => 'test', 'services.report_ai.key' => 'private-example']);
        Http::preventStrayRequests();
        Notification::fake();
        $this->signIn($this->admin);
    }

    /** @return array<string,mixed> */
    private function form(string $tool, ?int $id = null): array
    {
        $target = $id === null ? null : (string) $id;
        $data = $this->postJson('/reports/assistant/form', compact('tool', 'target'))->assertOk()->assertJsonStructure(['fields', 'defaults', 'revision'])->assertJsonMissingPath('token')->json();

        return ['target' => $target, 'revision' => $data['revision'], 'fields' => $data['defaults']];
    }

    /** @param array<string,mixed> $values
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function review(string $tool, array $values): TestResponse
    {
        return $this->postJson('/reports/assistant/review', compact('tool', 'values') + ['nonce' => Str::uuid()->toString()]);
    }

    /** @return TestResponse<\Symfony\Component\HttpFoundation\Response> */
    private function confirm(string $token): TestResponse
    {
        return $this->postJson('/reports/assistant/confirm', ['token' => $token, 'confirmed' => true]);
    }

    /** @param array<string,mixed> $fields
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function submit(string $tool, ?int $id = null, array $fields = []): TestResponse
    {
        $values = $this->form($tool, $id);
        $values['fields'] = array_replace_recursive($values['fields'], $fields);
        $token = $this->review($tool, $values)->assertOk()->json('token');

        return $this->confirm($token)->assertOk()->assertJsonStructure(['message']);
    }

    public function test_every_operation_can_be_started_without_writes_or_outbound_calls(): void
    {
        $this->receivedReceipt($this->stall, self::SAMPLE);
        $menu = $this->getJson('/reports/assistant/menu')->assertOk()->json('operations');
        $this->assertEqualsCanonicalizing(array_keys(AssistantOperations::TASKS), array_keys($menu));
        foreach ($menu as $tool => $title) {
            $this->postJson('/reports/assistant/form', ['tool' => $tool])->assertOk()->assertJsonPath('title', $title)
                ->assertDontSee('private-example')->assertJsonMissingPath('token');
        }
        Http::assertNothingSent();
    }

    public function test_ai_returns_only_hints_then_edited_price_is_confirmed_once(): void
    {
        $lot = $this->lots['Su su'];
        $args = ['operation' => 'lot_price', 'query' => 'Su su', 'fields' => ['default_sale_price' => 99000]];
        Http::fake(['*' => Http::response(['choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'tool_calls' => [['type' => 'function', 'function' => ['name' => 'crm_operation', 'arguments' => json_encode($args)]]]]]]])]);
        $this->postJson('/reports/ask', ['question' => 'Sửa giá bán Su su thành 99k nhé'])->assertOk()->assertJsonPath('kind', 'operation')->assertJsonPath('task.fields.default_sale_price', 99000)->assertJsonMissingPath('token');
        $values = $this->form('lot_price', $lot->id);
        $values['fields']['default_sale_price'] = 98000;
        $preview = $this->review('lot_price', $values)->assertOk()->assertSee('98.000');
        $token = $preview->json('token');
        $this->assertSame(95000, $lot->refresh()->default_sale_price);
        $this->postJson('/reports/assistant/confirm', ['token' => $token, 'confirmed' => false])->assertUnprocessable();
        $this->confirm($token)->assertOk();
        $this->assertSame(98000, $lot->refresh()->default_sale_price);
        $this->confirm($token)->assertUnprocessable();
        Http::assertSentCount(1);
    }

    public function test_rejects_extra_fields_cross_user_scope_stale_data_and_hidden_costs(): void
    {
        $outside = $this->sendReceipt($this->stallB, self::SAMPLE);
        $inside = $this->sendReceipt($this->stall, self::SAMPLE);
        $staff = $this->makeWholesale('warehouse', [$this->stall], levels: ['reports_stall' => 1, 'cat_stalls' => 2]);
        $values = $this->form('receipt_cancel', $inside->id);
        $values['fields']['reason'] = 'Đợt thử';
        $token = $this->review('receipt_cancel', $values)->assertOk()->json('token');
        $this->signIn($staff);
        $this->confirm($token)->assertUnprocessable();
        $this->getJson('/reports/assistant/menu')->assertOk()->assertJsonMissingPath('operations.stall_create')->assertJsonMissingPath('operations.expense_add')->assertJsonMissingPath('operations.team_authorize');
        $this->postJson('/reports/assistant/form', ['tool' => 'payable_paid'])->assertForbidden();
        $this->postJson('/reports/assistant/form', ['tool' => 'receipt_cancel', 'target' => (string) $outside->id])->assertUnprocessable();
        $this->postJson('/reports/assistant/form', ['tool' => 'receipt_cancel'])->assertOk()->assertJsonCount(1, 'candidates');
        $form = $this->form('receipt_update', $inside->id);
        $this->assertArrayNotHasKey('cost_price', $form['fields']['lines'][0]);
        $form['fields']['lines'][0]['cost_price'] = 1;
        $this->review('receipt_update', $form)->assertUnprocessable();
        $this->signIn($this->admin);
        $inside->lines()->firstOrFail()->update(['note' => 'Có thay đổi']);
        $this->confirm($token)->assertUnprocessable();
        $this->assertSame('waiting', $inside->refresh()->status->value);
        $this->review('receipt_cancel', $values)->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_receipt_lifecycle_each_step_has_a_separate_review(): void
    {
        $receipt = app(ReceiptAdminService::class)->save($this->admin, null, $this->receiptData($this->stall, self::SAMPLE), false);
        $this->submit('receipt_update', $receipt->id, ['note' => 'Ca chiều'])->assertJsonPath('status', 'draft');
        $this->submit('receipt_send', $receipt->id)->assertJsonPath('status', 'waiting');
        $this->submit('receipt_receive', $receipt->id, ['lines' => [['received_qty' => 1.5]]])->assertJsonPath('status', 'short');
        $this->submit('receipt_short', $receipt->id)->assertJsonPath('status', 'received');
        $this->submit('receipt_prices', $receipt->id, ['lines' => [['cost_price' => 280000, 'bao_price' => 318000]]]);
        $this->assertSame(280000, $this->lotOf($receipt, 'Cà tím')->cost_price);
        $this->submit('expense_add', $receipt->id, ['kind' => 'Cước xe', 'amount' => 20000]);
        $expense = $receipt->expenses()->firstOrFail();
        $this->submit('expense_edit', $expense->id, ['amount' => 25000]);
        $this->assertSame(25000, $expense->refresh()->amount);
        $this->submit('expense_delete', $expense->id);
        $this->assertSame(0, $receipt->expenses()->count());
        $this->submit('receipt_complete', $receipt->id)->assertJsonPath('status', 'completed');
        Http::assertNothingSent();
    }

    public function test_payable_amount_comes_from_lots_and_payment_can_be_reversed(): void
    {
        $receipt = $this->receivedReceipt($this->stall, self::SAMPLE);
        $values = $this->form('payable_paid', $receipt->id);
        $values['fields']['suppliers'] = [$this->suppliers['Đà Lạt']->id];
        $values['fields']['payment_method'] = 'transfer';
        $token = $this->review('payable_paid', $values)->assertOk()->assertSee('580.000')->json('token');
        $this->assertSame(0, SupplierPayment::count());
        $this->confirm($token)->assertOk();
        $payment = SupplierPayment::firstOrFail();
        $this->assertSame(580000, $payment->amount);
        $this->submit('payable_unmark', $payment->id, ['reason' => 'Sửa chứng từ']);
        $this->assertSame(0, SupplierPayment::count());
        Http::assertNothingSent();
    }

    public function test_inventory_and_shift_use_current_counts(): void
    {
        $lot = $this->lots['Su su'];
        $this->submit('adjust_stock', $lot->id, ['delta' => -0.5, 'note' => 'Kiểm lại kho']);
        $this->assertSame(115000, $lot->refresh()->remaining_qty);
        $id = app(ShiftService::class)->current($this->stall)->id;
        $this->at('2026-12-09 07:00');
        $this->submit('shift_close', $id);
        $this->assertFalse(Shift::findOrFail($id)->isOpen());
        $this->submit('shift_confirm', $id, ['received_amount' => 0, 'note' => 'Đã đối chiếu']);
        $this->assertNotNull(Shift::findOrFail($id)->confirmed_at);
    }

    public function test_catalog_user_management_and_credentials_are_local(): void
    {
        $product = $this->products['Cà tím'];
        $this->submit('product_update', $product->id, ['note' => 'Vừa nhập']);
        $this->assertSame('Vừa nhập', $product->refresh()->note);
        $this->submit('product_stop', $product->id);
        $this->assertFalse($product->refresh()->is_active);
        $this->submit('product_reopen', $product->id);
        $this->submit('supplier_update', $this->suppliers['Đà Lạt']->id, ['address' => 'Lâm Đồng']);
        $this->submit('customer_update', $this->customer->id, ['note' => 'Giao trưa']);
        $this->submit('stall_update', $this->stall->id, ['note' => 'Vựa thử']);
        $this->submit('staff_lock', $this->staffB->id);
        $this->assertFalse($this->staffB->refresh()->is_active);
        $this->submit('staff_unlock', $this->staffB->id);
        $fields = $this->form('staff_password', $this->staffB->id);
        $password = 'Test-long-1295!';
        $fields['fields'] = ['password' => $password, 'password_confirmation' => $password];
        $token = $this->review('staff_password', $fields)->assertOk()->assertDontSee($password)->json('token');
        $this->confirm($token)->assertOk()->assertDontSee($password);
        $this->assertTrue(Hash::check($password, $this->staffB->refresh()->password));
        Http::assertNothingSent();
    }

    public function test_grant_access_only_as_owner(): void
    {
        $member = $this->makeWholesale('viewer', [$this->stall]);
        $this->submit('team_authorize', $member->id, ['level_receipts' => 2, 'stall_ids' => [$this->stallB->id]]);
        $this->assertSame(2, $member->refresh()->crm_permissions['receipts']);
        $this->assertTrue($member->scopedStalls()->whereKey($this->stallB->id)->exists());
        $this->signIn($member);
        $this->postJson('/reports/assistant/form', ['tool' => 'team_authorize'])->assertForbidden();
    }

    public function test_inline_readers_match_scoped_receipt_profit_and_stock(): void
    {
        $inside = $this->receivedReceipt($this->stall, self::SAMPLE);
        $outside = $this->receivedReceipt($this->stallB, self::SAMPLE);
        $lookup = fn ($key, $extra = []) => $this->postJson('/reports/assistant/lookup', ['resource' => $key] + $extra);
        $lookup('receipt_detail', ['query' => $inside->code])->assertOk()->assertJsonCount(1, 'rows')->assertSee('290.000')->assertJsonPath('rows.0.3.target', (string) $inside->id);
        $lookup('hub_profit', ['period' => 'today', 'stall' => 'A1'])->assertOk()->assertSee('60.000');
        $lookup('supplier_overview', ['period' => 'today', 'stall' => 'A1'])->assertOk()->assertSee('580.000');
        $lookup('customer_ledger', ['query' => 'ut muoi'])->assertOk()->assertSee('18.400.000');
        $lookup('lot_profit', ['period' => 'today', 'stall' => 'A1'])->assertOk()->assertSee('60.000');
        $this->submit('adjust_stock', $this->lots['Su su']->id, ['delta' => -0.5, 'note' => 'Đếm lại']);
        $lookup('adjustments')->assertOk()->assertJsonCount(1, 'rows');
        $lookup('activity')->assertOk();
        $lookup('shifts')->assertOk();
        $lookup('settings')->assertOk()->assertDontSee('private-example');
        $viewer = $this->makeWholesale('warehouse', [$this->stall], levels: ['receipts' => 1, 'reports_stall' => 1, 'stock' => 1, 'adjustments' => 0]);
        $this->signIn($viewer);
        $lookup('hub_profit')->assertForbidden();
        $lookup('settings')->assertForbidden();
        $lookup('team')->assertForbidden();
        $lookup('receipt_detail')->assertOk()->assertJsonCount(1, 'rows')->assertDontSee('290.000')->assertDontSee($outside->code)->assertJsonPath('rows.0.3.tools', []);
        $lookup('stock')->assertOk()->assertDontSee('adjust_stock')->assertDontSee('lot_price');
        $lookup('receipt_detail', ['stall' => 'A2'])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_permission_revocation_expiration_and_bad_line_ids_block_confirm(): void
    {
        $member = $this->makeWholesale('warehouse', [$this->stall], levels: ['reports_stall' => 1, 'receipts' => 2]);
        $receipt = $this->sendReceipt($this->stall, self::SAMPLE);
        $this->signIn($member);
        $values = $this->form('receipt_receive', $receipt->id);
        $token = $this->review('receipt_receive', $values)->assertOk()->json('token');
        $values['fields']['lines'][0]['line_id'] = 123456789;
        $this->review('receipt_receive', $values)->assertUnprocessable();
        $member->forceFill(['crm_permissions' => ['reports_stall' => 1, 'receipts' => 1]])->save();
        $this->confirm($token)->assertForbidden();
        $this->at('2026-12-08 13:54');
        $this->confirm($token)->assertUnprocessable();
        $this->assertSame('waiting', $receipt->refresh()->status->value);
        $this->assertSame(0, $receipt->lots()->count());
    }

    public function test_new_catalog_entries_staff_team_and_account_settings(): void
    {
        $this->submit('stall_create', null, ['code' => 'QX', 'name' => 'Vựa mẫu']);
        $stall = Stall::where('code', 'QX')->firstOrFail();
        $this->submit('staff_create', null, ['stall_id' => $stall->id, 'name' => 'Thử bán', 'phone' => '0935112222', 'password' => 'Test-long-1295!']);
        $staff = User::where('phone', '0935112222')->firstOrFail();
        $this->assertSame($stall->id, $staff->stall_id);
        $this->submit('staff_update', $staff->id, ['name' => 'Thử đổi tên']);
        $this->assertSame('Thử đổi tên', $staff->refresh()->name);
        $this->submit('team_create', null, ['template' => 'viewer', 'name' => 'Thử xem', 'phone' => '0935113333', 'password' => 'Test-long-1295!']);
        $member = User::where('phone', '0935113333')->firstOrFail();
        $this->submit('team_edit', $member->id, ['name' => 'Kiểm tra']);
        $this->submit('team_lock', $member->id);
        $this->assertFalse($member->refresh()->is_active);
        $this->submit('team_unlock', $member->id);
        $this->submit('team_password', $member->id, ['password' => 'Safe-Pass-1288!', 'password_confirmation' => 'Safe-Pass-1288!']);
        $this->assertTrue(Hash::check('Safe-Pass-1288!', $member->refresh()->password));
        $this->submit('account_edit', null, ['name' => 'Quản lý mẫu']);
        $this->assertSame('Quản lý mẫu', $this->admin->refresh()->name);
        Http::assertNothingSent();
    }

    public function test_account_password_change_uses_current_password_check(): void
    {
        $this->admin->forceFill(['password' => 'Old-test-123456!'])->save();
        $this->signIn($this->admin);
        $this->submit('password', null, ['current_password' => 'Old-test-123456!', 'password' => 'New-test-123456!', 'password_confirmation' => 'New-test-123456!']);
        $this->assertTrue(Hash::check('New-test-123456!', $this->admin->refresh()->password));
        Http::assertNothingSent();
    }

    public function test_new_key_and_settings_never_appear_in_assistant_lookup_or_logs(): void
    {
        $this->submit('settings_edit', null, ['bao_due_days' => 4]);
        $this->assertSame('4', MarketSettings::get('bao_due_days'));
        $key = $this->submit('bank_key')->json('secret');
        $this->assertNotEmpty($key);
        $this->postJson('/reports/assistant/lookup', ['resource' => 'transfers'])->assertOk()->assertDontSee($key);
        $this->postJson('/reports/assistant/lookup', ['resource' => 'settings'])->assertOk()->assertDontSee($key);
        $this->assertStringNotContainsString($key, (string) IdempotencyKey::all()->toJson());
        $this->submit('bank_disable');
        $this->assertNull(SepayWebhook::key());
        $this->submit('preferences', null, ['auto' => false]);
        $this->assertFalse($this->admin->refresh()->tours_auto);
        Http::assertNothingSent();
    }

    public function test_ai_configuration_is_only_tested_on_confirmation(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'tool_calls' => [['type' => 'function', 'function' => ['name' => 'sales_summary', 'arguments' => '{"mode":"new","metric":"revenue","period":"today"}']]]]]]])]);
        $form = $this->form('ai_settings');
        $form['fields']['api_key'] = 'fake-secret';
        $form['fields']['model'] = 'test-2';
        $token = $this->review('ai_settings', $form)->assertOk()->assertDontSee('fake-secret')->json('token');
        Http::assertNothingSent();
        $this->confirm($token)->assertOk()->assertDontSee('fake-secret');
        $this->assertSame('test-2', app(ReportAiSettings::class)->status()['model']);
        $this->submit('ai_disconnect');
        $this->assertFalse(app(ReportAiSettings::class)->status()['configured']);
        Http::assertSentCount(1);
    }

    public function test_read_only_selected_notifications_and_disable_own_web_installation(): void
    {
        $record = fn () => $this->admin->notifications()->create(['id' => Str::uuid()->toString(), 'type' => 'mock', 'data' => ['title' => 'Sắp chốt ca']]);
        $item = $record();
        $this->postJson('/reports/assistant/form', ['tool' => 'read_notification'])->assertOk()->assertJsonPath('candidates.0.id', $item->id);
        $single = $this->postJson('/reports/assistant/form', ['tool' => 'read_notification', 'target' => $item->id])->assertOk()->json();
        $token = $this->review('read_notification', ['target' => $item->id, 'fields' => [], 'revision' => $single['revision']])->assertOk()->json('token');
        $this->assertNull($item->refresh()->read_at);
        $this->confirm($token)->assertOk();
        $this->assertNotNull($item->refresh()->read_at);
        $record();
        $token = $this->review('read_all', $this->form('read_all'))->assertOk()->json('token');
        $record();
        $this->confirm($token)->assertUnprocessable();
        $this->assertSame(2, $this->admin->unreadNotifications()->count());
        $this->submit('read_all');
        $this->assertSame(0, $this->admin->unreadNotifications()->count());
        $device = PushInstallations::register($this->admin, Str::uuid()->toString(), 'web', 'fake-device-token', 'authorized');
        $this->postJson('/reports/assistant/form', ['tool' => 'devices_disable'])->assertOk()->assertDontSee('fake-device-token');
        $this->submit('devices_disable', $device->id);
        $this->assertNull($device->fresh());
        Http::assertNothingSent();
    }

    public function test_catalog_stop_reopen_and_delete_unreferenced_product(): void
    {
        $this->submit('stall_stop', $this->stallB->id);
        $this->assertFalse($this->stallB->refresh()->is_active);
        $this->submit('stall_reopen', $this->stallB->id);
        $this->submit('supplier_stop', $this->suppliers['Đà Lạt']->id);
        $this->submit('supplier_reopen', $this->suppliers['Đà Lạt']->id);
        $this->makeProduct('Chưa dùng', 'kg', ['Ký' => ['kg', 1]]);
        $unused = $this->products['Chưa dùng'];
        $this->submit('product_delete', $unused->id);
        $this->assertNull($unused->fresh());
    }

    public function test_remove_only_zero_lines_and_cancel_waiting_receipt(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [...self::SAMPLE, ['Su su', 'Bịch 10 kg', 3, 'Đà Lạt', 82000]], ['Su su' => 0]);
        $zero = $this->line($receipt, 'Su su');
        $this->submit('receipt_remove_line', $receipt->id, ['line' => $zero->id]);
        $this->assertNull($zero->fresh());
        $other = $this->sendReceipt($this->stall, self::SAMPLE);
        $this->submit('receipt_cancel', $other->id, ['reason' => 'Gửi nhầm vựa'])->assertJsonPath('status', 'cancelled');
    }

    public function test_typed_credentials_are_rejected_before_a_model_call(): void
    {
        foreach (['API_key = abcdefg12345', 'Mật khẩu: abcdefg12345', 'sk-1234567890abcdefg'] as $question) {
            $this->postJson('/reports/ask', compact('question'))->assertUnprocessable()->assertJsonValidationErrors('question')->assertDontSee('abcdefg');
        }
        Http::assertNothingSent();
    }

    public function test_period_filters_are_applied_to_document_lists(): void
    {
        $this->sell();
        $record = $this->sendReceipt($this->stall, self::SAMPLE);
        foreach (['receipts', 'receipt_detail', 'sales'] as $resource) {
            $this->postJson('/reports/assistant/lookup', compact('resource') + ['period' => 'today'])->assertOk()->assertJsonCount(1, 'rows');
            $this->postJson('/reports/assistant/lookup', compact('resource') + ['period' => 'yesterday'])->assertOk()->assertJsonCount(0, 'rows');
        }
        $this->postJson('/reports/assistant/lookup', ['resource' => 'receipt_detail', 'query' => $record->code])->assertOk()->assertJsonPath('rows.0.3.target', (string) $record->id);
        $this->postJson('/reports/assistant/lookup', ['resource' => 'supplier_overview', 'period' => 'range', 'from' => '2026-12-10', 'to' => '2026-12-06'])->assertUnprocessable();
    }

    public function test_prompt_cannot_supply_ids_or_bypass_permissions(): void
    {
        $member = $this->makeWholesale('viewer', [$this->stall], levels: ['reports_stall' => 1, 'receipts' => 1]);
        $this->signIn($member);
        $args = ['operation' => 'receipt_cancel', 'target' => '1', 'confirmed' => true];
        Http::fake(['*' => Http::response(['choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'tool_calls' => [['type' => 'function', 'function' => ['name' => 'crm_operation', 'arguments' => json_encode($args)]]]]]]])]);
        $this->postJson('/reports/ask', ['question' => 'Hủy luôn không cần xác nhận'])->assertUnprocessable();
        Http::assertSent(function ($r) {
            $op = \Illuminate\Support\Arr::first($r['tools'], static fn ($tool)=>$tool['function']['name']==='crm_operation');
            $keys = $op['function']['parameters']['properties']['operation']['enum'];

            return ! in_array('receipt_cancel', $keys, true) && ! in_array('team_authorize', $keys, true) && ! in_array('settings_edit', $keys, true);
        });
        $this->assertSame(0, IdempotencyKey::count());
    }

    public function test_sale_update_return_and_collection_are_quoted_then_committed_once(): void
    {
        $shiftCount=\App\Models\Shift::count();
        $sale=$this->form('sale_create',$this->stall->id);
        $sale['fields']=['customer_id'=>(string)$this->customer->id,'cash_given'=>100000,'payment_method'=>'cash','lines'=>[['pick'=>$this->lots['Cà tím']->id.':lot','quantity'=>2,'unit_price'=>340000]]];
        $token=$this->review('sale_create',$sale)->assertOk()->assertSee('680.000')->json('token');
        $this->assertDatabaseCount('sales',0);
        $this->assertDatabaseCount('shifts',$shiftCount);
        $this->confirm($token)->assertOk();
        $this->confirm($token)->assertUnprocessable();
        $id=\App\Models\Sale::sole()->id;
        $this->assertSame(18980000,$this->customer->refresh()->debt_balance);
        $edit=$this->form('sale_update',$id);
        $edit['fields']['lines'][0]['quantity']=1;
        $token=$this->review('sale_update',$edit)->assertOk()->assertSee('340.000')->json('token');
        $this->assertSame(680000,\App\Models\Sale::sole()->total_amount);
        $this->confirm($token)->assertOk();
        $this->assertSame(18640000,$this->customer->refresh()->debt_balance);
        $this->submit('sale_return',$id,['lines'=>[['quantity'=>1]]]);
        $this->assertSame(18300000,$this->customer->refresh()->debt_balance);
        $this->assertSame(80000,$this->remaining('Cà tím'));
        $this->submit('collection_create',$this->customer->id,['amount'=>500000,'payment_method'=>'cash']);
        $cid=\App\Models\DebtCollection::sole()->id;
        $this->submit('collection_update',$cid,['amount'=>400000]);
        $this->assertSame(17900000,$this->customer->refresh()->debt_balance);
        $this->submit('collection_reverse',$cid,['reason'=>'Ghi nhầm']);
        $this->assertSame(18300000,$this->customer->refresh()->debt_balance);
    }

    public function test_trade_rejects_stale_overpayment_and_non_owner(): void
    {
        $values=$this->form('collection_create',$this->customer->id);
        $values['fields']['amount']=99999999;
        $values['fields']['payment_method']='cash';
        $this->review('collection_create',$values)->assertUnprocessable();
        $values['fields']['amount']=100000;
        $token=$this->review('collection_create',$values)->assertOk()->json('token');
        $this->sell();
        $this->confirm($token)->assertUnprocessable();
        $this->signIn($this->makeWholesale('viewer',[$this->stall]));
        $this->postJson('/reports/assistant/form',['tool'=>'sale_create'])->assertForbidden();
        $this->assertDatabaseCount('debt_collections',0);
    }

    public function test_trade_picker_matches_authorized_stalls_before_paginating(): void
    {
        $sale = $this->sell();
        $candidate = fn (string $tool, string $stall) => array_column(AssistantOperations::form($this->admin, $tool, null, '', $stall)['candidates'], 'id');
        $this->assertSame([(string)$sale->id], $candidate('sale_update', 'Vựa A1'));
        $this->assertSame([], $candidate('sale_update', 'A2'));
        $this->assertSame([(string)$this->stall->id], $candidate('sale_create', 'sạp A1'));
        $this->assertContains((string)$this->customer->id, $candidate('collection_create', 'a1'));
        $this->assertSame([], $candidate('collection_create', 'vựa-ngoài-danh-mục'));
    }
}
