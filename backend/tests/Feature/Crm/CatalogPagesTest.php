<?php

namespace Tests\Feature\Crm;

use App\Enums\ShiftStatus;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductPackaging;
use App\Models\PushInstallation;
use App\Models\Shift;
use App\Models\Stall;
use App\Models\Supplier;
use App\Models\User;
use App\Rules\PlainPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * T19 đến T22 Danh mục qua trình duyệt: vựa, nhân viên vựa, sản phẩm, nhà cung cấp.
 */
class CatalogPagesTest extends CrmWebTestCase
{
    public function test_stall_list_shows_what_is_still_open_at_each_stall(): void
    {
        $this->sell();

        $this->signIn($this->admin)->get('/catalog/stalls')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/catalog/Stalls')
            ->has('stalls', 2)
            ->where('stalls.0.code', 'A1')
            ->where('stalls.0.is_active', true)
            ->where('stalls.0.staff_count', 1)
            ->where('stalls.0.lots_count', 3)
            ->where('stalls.0.owing_customers_count', 1)
            ->where('stalls.0.customer_debt', 18915000)
            ->where('stalls.0.open_shift.work_date', '2026-12-08')
            ->where('stalls.0.open_shift.has_transactions', true)
            ->has('stalls.0.created_at')
            ->where('stalls.1.code', 'A2')
            ->where('stalls.1.open_shift', null)
            ->where('can_create', true));

        $this->get('/catalog/stalls?q=a2')->assertInertia(fn (AssertableInertia $page) => $page->has('stalls', 1));

        // Xem được danh mục Vựa nhưng không có quyền Khách của vựa: không nhận số công nợ khách.
        $noDebt = $this->makeWholesale('viewer', levels: ['cat_stalls' => 1, 'customers' => 0]);
        $this->signIn($noDebt)->get('/catalog/stalls')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stalls.0.lots_count', 3)
            ->where('stalls.0.owing_customers_count', null)
            ->where('stalls.0.customer_debt', null));
    }

    public function test_stall_is_created_edited_stopped_and_reopened(): void
    {
        $this->signIn($this->admin)->act('post', '/catalog/stalls', ['code' => ' b5 ', 'name' => 'Sạp  B5', 'note' => 'Dãy B'])
            ->assertRedirect('/')
            ->assertSessionHas('success', 'Đã thêm Sạp B5.');

        $stall = Stall::query()->where('code', 'B5')->firstOrFail();
        $this->assertSame('Sạp B5', $stall->name);
        // Vựa mới có ngay ca đầu tiên.
        $this->assertSame(1, Shift::query()->where('stall_id', $stall->id)->where('status', ShiftStatus::Open)->count());

        $this->act('post', '/catalog/stalls', ['code' => 'B5', 'name' => 'Vựa trùng mã'])->assertSessionHasErrors(['code' => 'Mã đã được dùng.']);
        $this->act('post', '/catalog/stalls', ['code' => 'B 6', 'name' => 'Sạp B6'])->assertSessionHasErrors('code');

        $this->act('put', '/catalog/stalls/'.$stall->id, ['code' => 'B5', 'name' => 'Sạp B5 mới'])->assertSessionHas('success');
        $this->assertSame('Sạp B5 mới', $stall->refresh()->name);

        $this->act('post', '/catalog/stalls/'.$stall->id.'/stop')->assertSessionHas('success', 'Đã ngừng Sạp B5 mới.');
        $this->assertFalse($stall->refresh()->is_active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'stall.stopped', 'stall_id' => $stall->id]);

        $this->act('post', '/catalog/stalls/'.$stall->id.'/reopen')->assertSessionHas('success');
        $this->assertTrue($stall->refresh()->is_active);
    }

    /** Tài khoản nhận chuyển khoản của vựa: ngân hàng theo mã BIN và số tài khoản đi cùng nhau. */
    public function test_stall_bank_account_is_saved_for_transfer_qr(): void
    {
        $this->signIn($this->admin)->get('/catalog/stalls')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('banks', 54)
            ->where('banks.1', ['bin' => '970436', 'short_name' => 'Vietcombank', 'name' => 'Ngân hàng TMCP Ngoại Thương Việt Nam'])
            ->where('stalls.0.bank_bin', null)
            ->where('stalls.0.bank_account_no', null));

        $this->act('put', '/catalog/stalls/'.$this->stall->id, [
            'code' => 'A1',
            'name' => 'Sạp A1',
            'bank_bin' => '970436',
            'bank_account_no' => ' 0123 456-789 ',
            'bank_account_name' => '  nguyen   van a ',
        ])->assertSessionHas('success');
        $this->stall->refresh();
        $this->assertSame(['970436', '0123456789', 'NGUYEN VAN A'], [$this->stall->bank_bin, $this->stall->bank_account_no, $this->stall->bank_account_name]);

        $this->get('/catalog/stalls')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stalls.0.bank_bin', '970436')
            ->where('stalls.0.bank_account_no', '0123456789')
            ->where('stalls.0.bank_account_name', 'NGUYEN VAN A'));

        // Thiếu một trong hai, ngân hàng lạ, số tài khoản có ký tự lạ: không lưu.
        $base = ['code' => 'A1', 'name' => 'Sạp A1'];
        $this->act('put', '/catalog/stalls/'.$this->stall->id, $base + ['bank_bin' => '970436'])
            ->assertSessionHasErrors(['bank_account_no' => 'Nhập số tài khoản nhận tiền.']);
        $this->act('put', '/catalog/stalls/'.$this->stall->id, $base + ['bank_account_no' => '0123456789'])
            ->assertSessionHasErrors(['bank_bin' => 'Chọn ngân hàng của số tài khoản này.']);
        $this->act('put', '/catalog/stalls/'.$this->stall->id, $base + ['bank_bin' => '123456', 'bank_account_no' => '0123456789'])
            ->assertSessionHasErrors(['bank_bin' => 'Ngân hàng này không có trong danh sách.']);
        $this->act('put', '/catalog/stalls/'.$this->stall->id, $base + ['bank_bin' => '970436', 'bank_account_no' => '0123/456'])
            ->assertSessionHasErrors('bank_account_no');
        $this->assertSame('0123456789', $this->stall->refresh()->bank_account_no);

        // Bỏ trống cả hai: vựa không còn tài khoản nhận tiền.
        $this->act('put', '/catalog/stalls/'.$this->stall->id, $base)->assertSessionHas('success');
        $this->assertNull($this->stall->refresh()->bank_bin);
        $this->assertNull($this->stall->bank_account_no);
    }

    public function test_stalls_follow_permission_and_scope(): void
    {
        // Mẫu Chỉ xem không có quyền ở mục Vựa.
        $this->signIn($this->makeWholesale('viewer'))->get('/catalog/stalls')->assertForbidden();

        $viewOnly = $this->makeWholesale('viewer', levels: ['cat_stalls' => 1]);
        $this->signIn($viewOnly)->get('/catalog/stalls')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('can_create', false));
        $this->act('post', '/catalog/stalls', ['code' => 'B5', 'name' => 'Sạp B5'])->assertForbidden();
        $this->act('post', '/catalog/stalls/'.$this->stall->id.'/stop')->assertForbidden();

        // Người chỉ phụ trách Sạp A2: không thấy, không sửa Sạp A1 và không thêm vựa mới.
        $scoped = $this->makeWholesale('viewer', [$this->stallB], ['cat_stalls' => 2]);
        $this->signIn($scoped)->get('/catalog/stalls')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('stalls', 1)
            ->where('stalls.0.code', 'A2')
            ->where('can_create', false));
        $this->act('put', '/catalog/stalls/'.$this->stall->id, ['code' => 'A1', 'name' => 'Đổi tên'])->assertNotFound();
        $this->act('post', '/catalog/stalls/'.$this->stall->id.'/stop')->assertNotFound();
        $this->act('post', '/catalog/stalls', ['code' => 'B5', 'name' => 'Sạp B5'])->assertSessionHas('error');
        $this->act('put', '/catalog/stalls/'.$this->stallB->id, ['code' => 'A2', 'name' => 'Sạp A2 mới'])->assertSessionHas('success');

        $this->assertSame(2, Stall::query()->count());
        $this->assertTrue($this->stall->refresh()->is_active);
        $this->assertSame('Sạp A1', $this->stall->name);
    }

    public function test_stall_staff_list_never_carries_secrets(): void
    {
        $response = $this->signIn($this->admin)->get('/catalog/staff')->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/catalog/Staff')
            ->has('staff', 2)
            ->where('staff.0.name', 'Trần Thị Mai')
            ->where('staff.0.phone', '0935555447')
            ->where('staff.0.stall.code', 'A1')
            ->where('staff.0.is_active', true)
            ->where('staff.0.devices_count', 0)
            ->missing('staff.0.password')
            ->missing('staff.0.remember_token'));

        $this->get('/catalog/staff?q=tam')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('staff', 1)
            ->where('staff.0.name', 'Lê Văn Tâm'));
        $this->get('/catalog/staff?stall_id='.$this->stall->id.'&status=locked')->assertInertia(fn (AssertableInertia $page) => $page->has('staff', 0));
    }

    public function test_stall_staff_is_created_edited_reset_and_locked(): void
    {
        $password = Str::random(10).'a1';

        $this->signIn($this->admin)->act('post', '/catalog/staff', [
            'name' => 'Nguyễn  Văn Bình', 'phone' => '0935 555 450', 'stall_id' => $this->stall->id, 'password' => $password,
        ])->assertRedirect('/')->assertSessionHas('success', 'Đã thêm nhân viên Nguyễn Văn Bình cho Sạp A1.');

        $staff = User::query()->where('phone', '0935555450')->firstOrFail();
        $this->assertSame(UserRole::StallStaff, $staff->role);
        $this->assertSame($this->stall->id, $staff->stall_id);
        $this->assertTrue($staff->is_active);
        $this->assertTrue(Hash::check($password, $staff->password));

        // Mỗi số điện thoại chỉ gắn với một tài khoản trên toàn hệ thống, kể cả tài khoản thương lái.
        $this->act('post', '/catalog/staff', ['name' => 'Người trùng số', 'phone' => '0901555001', 'stall_id' => $this->stallB->id, 'password' => $password])
            ->assertSessionHasErrors(['phone' => 'Số điện thoại này đã gắn với tài khoản Thương lái.']);
        $this->act('post', '/catalog/staff', ['name' => 'Mật khẩu ngắn', 'phone' => '0935555451', 'stall_id' => $this->stall->id, 'password' => '123'])
            ->assertSessionHasErrors('password');
        // Mật khẩu không được có khoảng trắng hoặc chữ có dấu, cả lúc tạo lẫn lúc đặt lại.
        foreach (['mat khau 2026', 'mậtkhẩu2026'] as $bad) {
            $this->act('post', '/catalog/staff', ['name' => 'Mật khẩu có dấu', 'phone' => '0935555451', 'stall_id' => $this->stall->id, 'password' => $bad])
                ->assertSessionHasErrors(['password' => PlainPassword::MESSAGE]);
            $this->act('post', '/catalog/staff/'.$staff->id.'/password', ['password' => $bad])
                ->assertSessionHasErrors(['password' => PlainPassword::MESSAGE]);
        }
        $this->assertTrue(Hash::check($password, $staff->refresh()->password));

        // Sửa tên và số điện thoại; gửi kèm vựa khác cũng không chuyển vựa.
        $this->act('put', '/catalog/staff/'.$staff->id, ['name' => 'Nguyễn Văn Bình', 'phone' => '0935555452', 'stall_id' => $this->stallB->id])
            ->assertSessionHas('success');
        $staff->refresh();
        $this->assertSame('0935555452', $staff->phone);
        $this->assertSame($this->stall->id, $staff->stall_id);

        // Đặt lại mật khẩu: token của app và máy nhận thông báo đẩy bị thu hồi.
        $token = $staff->createToken('may-ban-hang', ['stall-app']);
        PushInstallation::create(['installation_id' => (string) Str::uuid(), 'user_id' => $staff->id, 'token_id' => $token->accessToken->id, 'platform' => 'android']);
        $newPassword = Str::random(10).'a1';

        $this->act('post', '/catalog/staff/'.$staff->id.'/password', ['password' => $newPassword])->assertSessionHas('success');
        $this->assertTrue(Hash::check($newPassword, $staff->refresh()->password));
        $this->assertNotNull($staff->password_changed_at);
        $this->assertSame(0, $staff->tokens()->count());
        $this->assertSame(0, PushInstallation::query()->where('user_id', $staff->id)->count());

        // Khóa: thu hồi token; mở khóa lại được.
        $staff->createToken('may-ban-hang', ['stall-app']);
        $this->act('post', '/catalog/staff/'.$staff->id.'/lock')->assertSessionHas('success', 'Đã khóa Nguyễn Văn Bình.');
        $this->assertFalse($staff->refresh()->is_active);
        $this->assertSame(0, $staff->tokens()->count());

        $this->act('post', '/catalog/staff/'.$staff->id.'/unlock')->assertSessionHas('success');
        $this->assertTrue($staff->refresh()->is_active);
    }

    public function test_stall_staff_actions_follow_permission_scope_and_role(): void
    {
        $password = Str::random(10).'a1';
        $payload = ['name' => 'Nhân viên mới', 'phone' => '0935555460', 'stall_id' => $this->stall->id, 'password' => $password];

        $this->signIn($this->makeWholesale('warehouse'))->get('/catalog/staff')->assertForbidden();

        $viewOnly = $this->makeWholesale('viewer', levels: ['cat_staff' => 1]);
        $this->signIn($viewOnly)->get('/catalog/staff')->assertOk();
        $this->act('post', '/catalog/staff', $payload)->assertForbidden();
        $this->act('post', '/catalog/staff/'.$this->staff->id.'/lock')->assertForbidden();
        $this->act('post', '/catalog/staff/'.$this->staff->id.'/password', ['password' => $password])->assertForbidden();

        $scoped = $this->makeWholesale('viewer', [$this->stallB], ['cat_staff' => 2]);
        $this->signIn($scoped)->get('/catalog/staff')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('staff', 1)
            ->where('staff.0.name', 'Lê Văn Tâm'));
        $this->act('post', '/catalog/staff', $payload)->assertNotFound();
        $this->act('post', '/catalog/staff/'.$this->staff->id.'/lock')->assertNotFound();
        $this->act('post', '/catalog/staff/'.$this->staff->id.'/password', ['password' => $password])->assertNotFound();
        $this->act('post', '/catalog/staff/'.$this->staffB->id.'/lock')->assertSessionHas('success');

        // Trang Nhân viên vựa không được dùng để khóa hay đổi mật khẩu tài khoản thương lái.
        $this->signIn($this->admin);
        $this->act('post', '/catalog/staff/'.$viewOnly->id.'/lock')->assertNotFound();
        $this->act('post', '/catalog/staff/'.$this->admin->id.'/password', ['password' => $password])->assertNotFound();

        $this->assertTrue($this->staff->refresh()->is_active);
        $this->assertFalse($this->staffB->refresh()->is_active);
        $this->assertTrue($viewOnly->refresh()->is_active);
        $this->assertSame(0, User::query()->where('phone', '0935555460')->count());
    }

    public function test_product_with_packagings_is_created_and_edited(): void
    {
        $this->signIn($this->admin)->act('post', '/catalog/products', [
            'name' => 'Cà  rốt', 'base_unit' => 'kg', 'note' => 'Hàng Đà Lạt',
            'packagings' => [
                ['label' => 'Bao 50 kg', 'unit_name' => 'bao', 'base_qty' => 50],
                ['label' => 'Ký', 'unit_name' => 'kg', 'base_qty' => 1],
            ],
        ])->assertRedirect('/')->assertSessionHas('success', 'Đã thêm sản phẩm Cà rốt.');

        $product = Product::query()->where('name', 'Cà rốt')->firstOrFail();
        $bao = $product->packagings()->where('label', 'Bao 50 kg')->firstOrFail();
        $this->assertSame(50000, $bao->base_qty);

        // Trùng tên sau khi bỏ dấu và viết thường, thiếu quy cách, hệ số bằng 0.
        $this->act('post', '/catalog/products', ['name' => 'ca tim', 'base_unit' => 'kg', 'packagings' => [['label' => 'Ký', 'unit_name' => 'kg', 'base_qty' => 1]]])
            ->assertSessionHasErrors(['name' => 'Đã có sản phẩm Cà tím.']);
        $this->act('post', '/catalog/products', ['name' => 'Ớt', 'base_unit' => 'kg', 'packagings' => []])->assertSessionHasErrors('packagings');
        $this->act('post', '/catalog/products', ['name' => 'Ớt', 'base_unit' => 'kg', 'packagings' => [['label' => 'Ký', 'unit_name' => 'kg', 'base_qty' => 0]]])
            ->assertSessionHasErrors(['packagings.0.base_qty']);

        // N03: sửa quy cách đang có, thêm quy cách mới, bỏ quy cách chưa dùng.
        $this->act('put', '/catalog/products/'.$product->id, [
            'name' => 'Cà rốt', 'base_unit' => 'kg',
            'packagings' => [
                ['id' => $bao->id, 'label' => 'Bao 40 kg', 'unit_name' => 'bao', 'base_qty' => 40],
                ['label' => 'Túi 5 kg', 'unit_name' => 'túi', 'base_qty' => 5],
            ],
        ])->assertSessionHas('success');

        $this->assertSame(['Bao 40 kg', 'Túi 5 kg'], $product->packagings()->pluck('label')->all());
        $this->assertSame(40000, $bao->refresh()->base_qty);

        $this->get('/catalog/products?q=ca+rot')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/catalog/Products')
            ->has('products', 1)
            ->where('products.0.in_use', false)
            ->where('products.0.packagings.0.base_qty', 40)
            ->where('products.0.packagings.1.label', 'Túi 5 kg'));
    }

    public function test_product_in_use_can_only_be_stopped(): void
    {
        $caTim = $this->products['Cà tím'];
        $thung = $this->packagings['Cà tím|Thùng 20 kg'];
        $unused = Product::create(['name' => 'Ớt hiểm', 'base_unit' => 'kg']);
        ProductPackaging::create(['product_id' => $unused->id, 'label' => 'Ký', 'unit_name' => 'kg', 'base_qty' => 1000]);

        $this->signIn($this->admin)->get('/catalog/products')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('products', 4)
            ->where('products.1.name', 'Cà tím')
            ->where('products.1.in_use', true)
            // Cột "Lô còn hàng": Cà tím có một lô có sẵn, Ớt hiểm chưa có lô nào.
            ->where('products.1.lots_count', 1)
            ->where('products.1.lots_stalls_count', 1)
            ->where('products.3.name', 'Ớt hiểm')
            ->where('products.3.lots_count', 0)
            ->where('products.3.lots_stalls_count', 0));

        $this->act('delete', '/catalog/products/'.$caTim->id)
            ->assertSessionHas('error', 'Sản phẩm đã có giao dịch nên chỉ ngừng được, không xóa.');
        $this->assertNotNull(Product::query()->find($caTim->id));

        // Quy cách đã có lô dùng: bỏ khỏi danh sách thì chỉ ngừng, không xóa.
        $this->act('put', '/catalog/products/'.$caTim->id, [
            'name' => 'Cà tím', 'base_unit' => 'kg',
            'packagings' => [['id' => $this->packagings['Cà tím|Ký']->id, 'label' => 'Ký', 'unit_name' => 'kg', 'base_qty' => 1]],
        ])->assertSessionHas('success');
        $this->assertFalse($thung->refresh()->is_active);

        $this->act('post', '/catalog/products/'.$caTim->id.'/stop')->assertSessionHas('success');
        $this->assertFalse($caTim->refresh()->is_active);
        $this->get('/catalog/products?status=stopped')->assertInertia(fn (AssertableInertia $page) => $page->has('products', 1));
        $this->act('post', '/catalog/products/'.$caTim->id.'/reopen')->assertSessionHas('success');

        $this->act('delete', '/catalog/products/'.$unused->id)->assertSessionHas('success', 'Đã xóa sản phẩm Ớt hiểm.');
        $this->assertNull(Product::query()->find($unused->id));
        $this->assertSame(0, ProductPackaging::query()->where('product_id', $unused->id)->count());
    }

    public function test_supplier_is_created_edited_and_stopped(): void
    {
        $this->signIn($this->admin)->act('post', '/catalog/suppliers', [
            'name' => 'Trang trại  Đơn Dương', 'phone' => '0263 555 0100', 'address' => 'Đơn Dương, Lâm Đồng',
        ])->assertRedirect('/')->assertSessionHas('success', 'Đã thêm nhà cung cấp Trang trại Đơn Dương.');

        $supplier = Supplier::query()->where('name', 'Trang trại Đơn Dương')->firstOrFail();
        $this->assertSame('NCC-003', $supplier->code);
        $this->assertSame('02635550100', $supplier->phone);

        $this->act('post', '/catalog/suppliers', ['name' => 'vuon rau da lat'])
            ->assertSessionHasErrors(['name' => 'Đã có nhà cung cấp Vườn rau Đà Lạt (NCC-001).']);

        $this->act('put', '/catalog/suppliers/'.$supplier->id, ['name' => 'Trang trại Đơn Dương', 'note' => 'Giao sáng thứ hai'])->assertSessionHas('success');
        $this->assertSame('Giao sáng thứ hai', $supplier->refresh()->note);
        $this->assertNull($supplier->phone);

        $this->act('post', '/catalog/suppliers/'.$supplier->id.'/stop')->assertSessionHas('success');
        $this->assertFalse($supplier->refresh()->is_active);
        $this->get('/catalog/suppliers?status=active')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/catalog/Suppliers')
            ->has('suppliers', 2));
        $this->act('post', '/catalog/suppliers/'.$supplier->id.'/reopen')->assertSessionHas('success');
        $this->assertTrue($supplier->refresh()->is_active);
    }

    public function test_supplier_unpaid_amount_needs_payables_permission(): void
    {
        $this->receivedReceipt($this->stall, [
            ['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000, 60000],
            ['Cà tím', 'Thùng 20 kg', 3, 'Lâm Đồng', 340000, 295000],
        ]);

        // Danh sách xếp theo tên: Hợp tác xã Lâm Đồng rồi tới Vườn rau Đà Lạt.
        $this->signIn($this->admin)->get('/catalog/suppliers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            // Mã sẽ cấp cho nhà cung cấp kế tiếp, hiện ở đầu hộp thêm mới.
            ->where('next_code', 'NCC-003')
            ->where('suppliers.0.name', 'Hợp tác xã Lâm Đồng')
            ->where('suppliers.0.unpaid_count', 1)
            ->where('suppliers.0.unpaid_amount', 0)
            ->where('suppliers.0.waiting_count', 1)
            ->where('suppliers.1.unpaid_count', 1)
            ->where('suppliers.1.unpaid_amount', 300000)
            ->where('suppliers.1.waiting_count', 0));

        // Thủ kho xem được danh mục nhưng không thấy tiền nợ nhà cung cấp.
        $this->signIn($this->makeWholesale('warehouse'))->get('/catalog/suppliers')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('suppliers', 2)
            ->missing('suppliers.0.unpaid_amount')
            ->missing('suppliers.1.unpaid_count'));

        // Kế toán chỉ phụ trách Sạp A2: danh mục dùng chung vẫn thấy, tiền nợ chỉ tính phiếu trong phạm vi.
        $this->signIn($this->makeWholesale('accountant', [$this->stallB]))->get('/catalog/suppliers')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('suppliers', 2)
            ->where('suppliers.1.unpaid_count', 0)
            ->where('suppliers.1.unpaid_amount', 0));
    }

    public function test_products_and_suppliers_need_act_permission_to_change(): void
    {
        $product = ['name' => 'Ớt', 'base_unit' => 'kg', 'packagings' => [['label' => 'Ký', 'unit_name' => 'kg', 'base_qty' => 1]]];

        // Thủ kho chỉ được xem hai danh mục này.
        $this->signIn($this->makeWholesale('warehouse'))->get('/catalog/products')->assertOk();
        $this->act('post', '/catalog/products', $product)->assertForbidden();
        $this->act('post', '/catalog/products/'.$this->products['Su su']->id.'/stop')->assertForbidden();
        $this->act('delete', '/catalog/products/'.$this->products['Su su']->id)->assertForbidden();
        $this->act('post', '/catalog/suppliers', ['name' => 'Nhà cung cấp mới'])->assertForbidden();
        $this->act('post', '/catalog/suppliers/'.$this->suppliers['Đà Lạt']->id.'/stop')->assertForbidden();

        $none = $this->makeWholesale('viewer', levels: ['cat_products' => 0, 'cat_suppliers' => 0]);
        $this->signIn($none)->get('/catalog/products')->assertForbidden();
        $this->get('/catalog/suppliers')->assertForbidden();

        $this->assertSame(3, Product::query()->count());
        $this->assertSame(2, Supplier::query()->count());
        $this->assertTrue($this->products['Su su']->refresh()->is_active);
    }
}
