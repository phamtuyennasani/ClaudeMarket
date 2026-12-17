<?php

namespace Tests\Feature\Crm;

use App\Enums\DebtEntryType;
use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\DebtEntry;
use App\Models\SupplierPayment;
use App\Services\CustomerImage;
use App\Services\DebtService;
use App\Services\ProductImage;
use App\Services\SaleService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

/**
 * T12, T13 Công nợ khách của vựa và T14 Công nợ nhà cung cấp qua trình duyệt.
 */
class DebtPagesTest extends CrmWebTestCase
{
    public function test_customer_list_with_totals_per_stall(): void
    {
        $this->makeCustomer($this->stall, 'Chị Lan', '0908555300');
        $this->makeCustomer($this->stallB, 'Anh Tâm', '0908555301', 2500000);

        $this->signIn($this->admin)->get('/customers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/customers/Index')
            ->has('customers.data', 3)
            ->where('customers.data.0.name', 'Quán cơm Út Mười')
            ->where('customers.data.0.debt_balance', 18400000)
            ->where('customers.data.0.stall.code', 'A1')
            ->where('stall_totals.0.code', 'A1')
            ->where('stall_totals.0.customers_count', 2)
            ->where('stall_totals.0.owing_count', 1)
            ->where('stall_totals.0.total_debt', 18400000)
            ->where('stall_totals.1.total_debt', 2500000));

        $this->get('/customers?owing=1&stall_id='.$this->stall->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('customers.data', 1)
            // Tổng theo vựa không đổi theo ô lọc.
            ->has('stall_totals', 2));
        $this->get('/customers?q=chi+lan')->assertInertia(fn (AssertableInertia $page) => $page->has('customers.data', 1));
        $this->get('/customers?q=0908555301')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.name', 'Anh Tâm'));
    }

    /** Ảnh khách vựa tải lên ở app: CRM nhận đường dẫn web của ảnh, không phải đường dẫn API. */
    public function test_customer_photo_from_the_app_is_served_on_the_web(): void
    {
        Storage::fake((string) config('market.media.disk'));
        CustomerImage::put($this->customer, ProductImage::prepare(UploadedFile::fake()->image('ut-muoi.jpg', 400, 300)));

        $url = '';
        $this->signIn($this->admin)->get('/customers/'.$this->customer->id)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$url) {
            $url = (string) $page->toArray()['props']['customer']['image_url'];
        });
        $this->assertStringContainsString('/customer-images/'.$this->customer->id.'?v=', $url);
        $this->assertStringNotContainsString('/api/', $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    public function test_customer_is_created_and_edited_on_behalf_of_the_stall(): void
    {
        $this->signIn($this->admin)->act('post', '/customers', [
            'stall_id' => $this->stall->id,
            'name' => '  Bếp ăn   Thiện Tâm ',
            'phone' => '0908 555 400',
            'note' => 'Lấy hàng buổi sáng',
        ])->assertRedirect('/')->assertSessionHas('success', 'Đã thêm khách Bếp ăn Thiện Tâm cho Sạp A1.');

        $customer = Customer::query()->where('phone', '0908555400')->firstOrFail();
        $this->assertSame('Bếp ăn Thiện Tâm', $customer->name);
        $this->assertSame($this->stall->id, $customer->stall_id);
        $this->assertSame($this->admin->id, $customer->created_by);
        $this->assertSame(0, $customer->debt_balance);

        $this->act('put', '/customers/'.$customer->id, ['name' => 'Bếp ăn Thiện Tâm 2', 'is_active' => false])
            ->assertSessionHas('success', 'Đã ngừng khách Bếp ăn Thiện Tâm 2.');
        $this->assertFalse($customer->refresh()->is_active);

        // Trùng số điện thoại trong cùng vựa, và ngừng khách còn nợ: lỗi nghiệp vụ quay về trang.
        $this->act('post', '/customers', ['stall_id' => $this->stall->id, 'name' => 'Khách trùng số', 'phone' => '0908555214'])
            ->assertSessionHas('error', 'Số điện thoại này đã có ở khách Quán cơm Út Mười.');
        $this->act('put', '/customers/'.$this->customer->id, ['is_active' => false])
            ->assertSessionHas('error', 'Khách còn nợ nên chưa ngừng được.');
        $this->assertTrue($this->customer->refresh()->is_active);

        $this->act('post', '/customers', ['stall_id' => $this->stall->id, 'name' => 'A'])->assertSessionHasErrors('name');
    }

    public function test_customer_is_created_with_an_opening_debt_that_locks_after_the_first_order(): void
    {
        // Bỏ trống nợ ban đầu là 0, không có dòng sổ nào.
        $this->signIn($this->admin)->act('post', '/customers', ['stall_id' => $this->stall->id, 'name' => 'Chị Lan', 'opening_debt' => null])
            ->assertSessionHas('success');
        $lan = Customer::query()->where('name', 'Chị Lan')->firstOrFail();
        $this->assertSame(0, $lan->debt_balance);
        $this->assertSame(0, $lan->opening_debt);
        $this->assertSame(0, DebtEntry::query()->where('customer_id', $lan->id)->count());

        $this->act('post', '/customers', ['stall_id' => $this->stall->id, 'name' => 'Quán phở Hồng', 'opening_debt' => 4500000])
            ->assertSessionHas('success', 'Đã thêm khách Quán phở Hồng cho Sạp A1.');
        $hong = Customer::query()->where('name', 'Quán phở Hồng')->firstOrFail();
        $this->assertSame(4500000, $hong->debt_balance);
        $this->assertSame(4500000, $hong->opening_debt);

        // Nợ ban đầu là dòng sổ đầu tiên, không thuộc ca nào.
        $entry = DebtEntry::query()->where('customer_id', $hong->id)->sole();
        $this->assertSame(DebtEntryType::Opening, $entry->type);
        $this->assertSame(4500000, $entry->amount);
        $this->assertSame(4500000, $entry->balance_after);
        $this->assertNull($entry->shift_id);

        $this->get('/customers?q=pho hong')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('customers.data.0.opening_debt', 4500000)
            ->where('customers.data.0.opening_locked', false));

        // Chưa có giao dịch: sửa được, sổ vẫn chỉ một dòng nợ ban đầu.
        $this->act('put', '/customers/'.$hong->id, ['name' => 'Quán phở Hồng', 'opening_debt' => 4000000])
            ->assertSessionHas('success', 'Đã lưu khách Quán phở Hồng.');
        $this->assertSame(4000000, $hong->refresh()->debt_balance);
        $this->assertSame(4000000, $hong->opening_debt);
        $this->assertSame(4000000, DebtEntry::query()->where('customer_id', $hong->id)->sole()->amount);

        $this->act('post', '/customers', ['stall_id' => $this->stall->id, 'name' => 'Âm', 'opening_debt' => -1])
            ->assertSessionHasErrors('opening_debt');

        // Có đơn ghi nợ rồi thì nợ ban đầu khóa, gửi lại đúng số cũ vẫn lưu được.
        app(SaleService::class)->create($this->stall, $this->staff, $this->designOrder(1000000, $hong->id));
        $this->assertSame(4515000, $hong->refresh()->debt_balance);

        $this->get('/customers/'.$hong->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('customer.opening_debt', 4000000)
            ->where('customer.opening_locked', true)
            ->where('ledger.data.1.type', 'opening')
            ->where('ledger.data.1.label', 'Nợ ban đầu'));

        $this->act('put', '/customers/'.$hong->id, ['name' => 'Quán phở Hồng', 'opening_debt' => 0])
            ->assertSessionHas('error', 'Khách đã có đơn hoặc lần thu nên không sửa nợ ban đầu được nữa.');
        $this->assertSame(4515000, $hong->refresh()->debt_balance);

        $this->act('put', '/customers/'.$hong->id, ['name' => 'Phở Hồng', 'opening_debt' => 4000000])
            ->assertSessionHas('success', 'Đã lưu khách Phở Hồng.');
        $this->assertSame(4515000, $hong->refresh()->debt_balance);
    }

    public function test_customer_ledger_is_read_only(): void
    {
        $sale = $this->sell();
        app(DebtService::class)->collect($this->stall, $this->staff, $this->customer->id, 400000, 'Thu tiền mặt');

        $this->signIn($this->admin)->get('/customers/'.$this->customer->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/customers/Show')
            ->where('customer.name', 'Quán cơm Út Mười')
            ->where('customer.stall.code', 'A1')
            ->where('customer.debt_balance', 18515000)
            ->has('ledger.data', 3)
            ->where('ledger.data.0.type', 'collection')
            ->where('ledger.data.0.amount', -400000)
            ->where('ledger.data.0.balance_after', 18515000)
            ->where('ledger.data.0.collection.collected_by', 'Trần Thị Mai')
            ->missing('ledger.data.0.collection.can_edit')
            ->missing('ledger.data.0.collection.can_reverse')
            ->where('ledger.data.1.sale.code', $sale->code)
            ->where('ledger.data.2.type', 'opening')
            // Bốn ô chỉ số tính từ đầu tháng: một đơn ghi nợ 515.000đ, một lần thu 400.000đ, chưa trả hàng.
            ->where('summary', [
                'since' => '2026-12-01',
                'debt_added' => 515000, 'debt_orders' => 1,
                'collected' => 400000, 'collections_count' => 1, 'reversals_count' => 0,
                'returned' => 0, 'returns_count' => 0, 'last_return_at' => null,
            ])
            ->where('can_edit', true));

        // CRM không có đường thu nợ hay đảo phiếu thu.
        $this->act('post', '/customers/'.$this->customer->id.'/collections', ['amount' => 1000])->assertNotFound();
    }

    public function test_customers_follow_permission_and_scope(): void
    {
        $viewer = $this->makeWholesale('viewer');
        $this->signIn($viewer)->get('/customers/'.$this->customer->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('can_edit', false));
        $this->act('post', '/customers', ['stall_id' => $this->stall->id, 'name' => 'Khách mới'])->assertForbidden();
        $this->act('put', '/customers/'.$this->customer->id, ['name' => 'Tên khác'])->assertForbidden();

        // Kế toán được thao tác nhưng chỉ phụ trách Sạp A2.
        $scoped = $this->makeWholesale('accountant', [$this->stallB]);
        $this->signIn($scoped)->get('/customers')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('customers.data', 0)
            ->has('stall_totals', 1));
        $this->get('/customers/'.$this->customer->id)->assertNotFound();
        $this->act('put', '/customers/'.$this->customer->id, ['name' => 'Tên khác'])->assertNotFound();
        $this->act('post', '/customers', ['stall_id' => $this->stall->id, 'name' => 'Khách mới'])->assertNotFound();

        $this->assertSame('Quán cơm Út Mười', $this->customer->refresh()->name);
        $this->assertSame(1, Customer::query()->count());

        $this->signIn($this->makeWholesale('viewer', levels: ['customers' => 0]))->get('/customers')->assertForbidden();
    }

    public function test_payables_are_listed_paid_and_unmarked(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000],
            ['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng', 340000, 295000],
        ]);
        $daLat = $this->suppliers['Đà Lạt'];

        $this->signIn($this->admin)->get('/payables')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/payables/Index')
            ->where('tab', 'unpaid')
            ->has('payables', 2)
            ->where('payables.0.receipt_code', $receipt->code)
            ->where('payables.0.supplier_name', 'Vườn rau Đà Lạt')
            ->where('payables.0.stall.code', 'A1')
            ->where('payables.0.status', 'unpaid')
            ->where('payables.0.amount', 300000)
            // Cà tím chưa có giá vốn: chưa tính được tiền, không coi là 0 đồng.
            ->where('payables.1.status', 'waiting')
            ->where('payables.1.amount', null)
            ->where('summary', [
                'unpaid_count' => 1, 'unpaid_amount' => 300000, 'unpaid_suppliers' => 1, 'waiting_count' => 1,
                'paid_count' => 0, 'paid_amount' => 0, 'paid_from' => null,
                // Khoản chưa trả lâu nhất, kể cả khoản còn chờ giá vốn.
                'oldest' => ['days' => 0, 'receipt_code' => $receipt->code, 'supplier_name' => 'Vườn rau Đà Lạt'],
            ])
            ->where('today', '2026-12-08')
            ->where('can_pay', true));

        // Tìm theo mã phiếu; mã không khớp thì không còn khoản nào.
        $this->get('/payables?q='.$receipt->code)->assertInertia(fn (AssertableInertia $page) => $page->has('payables', 2));
        $this->get('/payables?q=PN-000000')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('payables', 0)
            ->where('summary.oldest', null));

        // H09: không đánh dấu trả được khoản còn thiếu giá vốn, và ngày trả không ở tương lai.
        $items = [['receipt_id' => $receipt->id, 'supplier_id' => $daLat->id]];
        $this->act('post', '/payables/pay', ['items' => [['receipt_id' => $receipt->id, 'supplier_id' => $this->suppliers['Lâm Đồng']->id]], 'paid_on' => '2026-12-08'])
            ->assertSessionHas('error');
        $this->act('post', '/payables/pay', ['items' => $items, 'paid_on' => '2026-12-09'])->assertSessionHasErrors('paid_on');
        $this->act('post', '/payables/pay', ['items' => $items, 'paid_on' => '2026-12-08', 'payment_method' => 'card'])
            ->assertSessionHasErrors('payment_method');
        $this->assertSame(0, SupplierPayment::query()->count());

        $this->act('post', '/payables/pay', ['items' => $items, 'paid_on' => '2026-12-08', 'payment_method' => 'transfer', 'note' => 'VCB'])
            ->assertRedirect('/')
            ->assertSessionHas('success', 'Đã đánh dấu trả 1 khoản, tổng 300.000đ.');
        $payment = SupplierPayment::query()->firstOrFail();
        $this->assertSame(PaymentMethod::Transfer, $payment->payment_method);

        $this->get('/payables?tab=paid')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'paid')
            ->has('payables', 1)
            ->where('payables.0.status', 'paid')
            ->where('payables.0.amount', 300000)
            ->where('payables.0.paid_on', '2026-12-08')
            ->where('payables.0.paid_method', 'transfer')
            ->where('payables.0.paid_method_label', 'Chuyển khoản')
            ->where('payables.0.paid_note', 'VCB')
            ->where('payables.0.paid_by_name', 'Thương lái')
            ->where('payables.0.payment_id', $payment->id)
            ->where('summary.paid_amount', 300000)
            ->where('summary.unpaid_count', 0));

        // Thẻ Tất cả gồm khoản chưa trả trước, khoản đã trả sau.
        $this->get('/payables?tab=all')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'all')
            ->has('payables', 2)
            ->where('payables.0.status', 'waiting')
            ->where('payables.1.status', 'paid'));

        // Ở thẻ Đã trả, khoảng ngày lọc theo ngày trả chứ không theo ngày nhận hàng.
        $this->get('/payables?tab=paid&from=2026-12-08&to=2026-12-08')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('payables', 1)
            ->where('summary.paid_from', '2026-12-08'));
        $this->get('/payables?tab=paid&to=2026-12-07')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('payables', 0)
            ->where('summary.paid_count', 0));

        // H10: bỏ đánh dấu phải có lý do.
        $this->act('post', '/payables/'.$payment->id.'/unmark')->assertSessionHasErrors('reason');
        $this->act('post', '/payables/'.$payment->id.'/unmark', ['reason' => 'Đánh dấu nhầm khoản'])->assertSessionHas('success');
        $this->assertSame(0, SupplierPayment::query()->count());
    }

    public function test_payables_need_cost_permission_and_stay_in_scope(): void
    {
        $receipt = $this->receivedReceipt($this->stall, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000]]);
        $items = [['receipt_id' => $receipt->id, 'supplier_id' => $this->suppliers['Đà Lạt']->id]];

        // Thủ kho không có quyền giá vốn: trang báo rõ là cần quyền giá vốn.
        $this->signIn($this->makeWholesale('warehouse'))->get('/payables')->assertForbidden()
            ->assertSee('Nhà cung cấp cần quyền xem giá vốn và lợi nhuận thương lái.');
        $this->act('post', '/payables/pay', ['items' => $items, 'paid_on' => '2026-12-08'])->assertForbidden();

        // Có mức quyền Công nợ nhà cung cấp nhưng bị tắt giá vốn thì vẫn không vào được.
        $this->signIn($this->makeWholesale('accountant', cost: false))->get('/payables')->assertForbidden();

        // Kế toán chỉ phụ trách Sạp A2: không thấy và không trả được khoản của Sạp A1.
        $scoped = $this->makeWholesale('accountant', [$this->stallB]);
        $this->signIn($scoped)->get('/payables')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('payables', 0)
            ->where('summary.unpaid_amount', 0));
        $this->act('post', '/payables/pay', ['items' => $items, 'paid_on' => '2026-12-08'])->assertNotFound();
        $this->assertSame(0, SupplierPayment::query()->count());

        // Kế toán thấy mọi vựa nhưng chỉ ở mức xem thì không đánh dấu trả được.
        $viewOnly = $this->makeWholesale('accountant', levels: ['payables' => 1]);
        $this->signIn($viewOnly)->get('/payables')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('payables', 1)
            ->where('can_pay', false));
        $this->act('post', '/payables/pay', ['items' => $items, 'paid_on' => '2026-12-08'])->assertForbidden();

        $this->signIn($this->admin)->act('post', '/payables/pay', ['items' => $items, 'paid_on' => '2026-12-08'])->assertSessionHas('success');
        $payment = SupplierPayment::query()->firstOrFail();
        $this->signIn($scoped)->act('post', '/payables/'.$payment->id.'/unmark', ['reason' => 'Thử bỏ đánh dấu'])->assertNotFound();
        $this->assertSame(1, SupplierPayment::query()->count());
    }
}
