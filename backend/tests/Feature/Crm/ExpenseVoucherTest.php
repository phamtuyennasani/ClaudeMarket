<?php

namespace Tests\Feature\Crm;

use App\Models\ActivityLog;
use App\Models\ExpenseKind;
use App\Models\ExpenseVoucher;
use App\Models\ExpenseVoucherImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

/**
 * Phiếu chi (mục Công nợ): thương lái ghi từng khoản đã chi với mã tự sinh, loại chi (chọn hoặc thêm mới), số tiền,
 * ghi chú và một ảnh chứng từ không bắt buộc; trang có bộ lọc; Tổng quan thương lái có ô Tổng chi. Chỉ người có quyền
 * giá vốn được xem và ghi.
 */
class ExpenseVoucherTest extends CrmWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('market.media.disk'));
        $this->at('2026-12-08 09:00');
    }

    public function test_admin_creates_vouchers_with_generated_codes_and_reused_kind_spelling(): void
    {
        $this->signIn($this->admin);

        $this->post('/expenses', ['kind' => '  Tiền   điện ', 'amount' => 1200000, 'note' => ' Hóa đơn tháng 11 '])
            ->assertRedirect()->assertSessionHas('success', 'Đã tạo phiếu chi PC-081226-01.');
        $this->post('/expenses', ['kind' => 'tiền điện', 'amount' => 300000, 'note' => ''])
            ->assertSessionHasNoErrors();

        $first = ExpenseVoucher::query()->where('code', 'PC-081226-01')->firstOrFail();
        $this->assertSame('Tiền điện', $first->kind);
        $this->assertSame(1200000, $first->amount);
        $this->assertSame('Hóa đơn tháng 11', $first->note);
        $this->assertSame($this->admin->id, $first->created_by);

        // Gõ khác hoa thường thì lấy cách viết của loại đã có, để ô chọn không có hai dòng.
        $second = ExpenseVoucher::query()->where('code', 'PC-081226-02')->firstOrFail();
        $this->assertSame('Tiền điện', $second->kind);
        $this->assertNull($second->note);

        // Sang ngày khác số thứ tự đếm lại từ 01.
        $this->at('2026-12-09 07:30');
        $this->post('/expenses', ['kind' => 'Lương', 'amount' => 5000000])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('expense_vouchers', ['code' => 'PC-091226-01', 'kind' => 'Lương']);

        $log = ActivityLog::query()->where('action', 'expense.created')->orderBy('id')->firstOrFail();
        $this->assertSame('expense', $log->properties['kind']);
        $this->assertSame('Tạo phiếu chi PC-081226-01, "Tiền điện" 1.200.000đ', $log->properties['text']);
    }

    public function test_input_is_validated(): void
    {
        $this->signIn($this->admin);

        $this->post('/expenses', ['kind' => '', 'amount' => 0, 'note' => str_repeat('a', 501)])
            ->assertSessionHasErrors(['kind', 'amount', 'note']);
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 100000, 'images' => [
            UploadedFile::fake()->create('hoa-don.pdf', 20, 'application/pdf'),
        ]])->assertSessionHasErrors('images.0');
        // Mỗi phiếu chỉ một ảnh chứng từ.
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 100000, 'images' => [
            UploadedFile::fake()->image('anh-1.jpg', 40, 40),
            UploadedFile::fake()->image('anh-2.jpg', 40, 40),
        ]])->assertSessionHasErrors('images');

        $this->assertSame(0, ExpenseVoucher::query()->count());
    }

    public function test_list_shows_vouchers_newest_first_with_filters_and_summary(): void
    {
        $this->signIn($this->admin);

        $this->at('2026-11-20 10:00');
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 200000, 'note' => 'Xe tháng trước']);
        $this->at('2026-12-02 10:00');
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 500000, 'note' => 'Xe tải Đà Lạt']);
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 150000]);
        $this->at('2026-12-08 09:00');
        $this->post('/expenses', ['kind' => 'Tiền điện', 'amount' => 1200000, 'note' => 'Hóa đơn tháng 11']);

        $this->get('/expenses')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('crm/expenses/Index')
            ->has('vouchers.data', 4)
            ->where('vouchers.data.0.code', 'PC-081226-01')
            ->where('vouchers.data.0.kind', 'Tiền điện')
            ->where('vouchers.data.0.amount', 1200000)
            ->where('vouchers.data.0.note', 'Hóa đơn tháng 11')
            ->where('vouchers.data.0.created_by', 'Thương lái')
            ->where('vouchers.data.0.images', [])
            ->where('vouchers.data.1.code', 'PC-021226-02')
            ->where('vouchers.data.3.code', 'PC-201126-01')
            ->where('summary', ['total' => 2050000, 'count' => 4, 'today' => 1200000, 'month' => 1850000])
            // Loại dùng nhiều đứng trước.
            ->where('kinds', ['Tiền xe', 'Tiền điện'])
            ->where('can_act', true)
            ->where('max_images', 1)
            ->where('image_max_mb', 5));

        $this->get('/expenses?kind='.urlencode('Tiền xe'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('vouchers.data', 3)
            ->where('summary.total', 850000)
            ->where('summary.count', 3)
            // Hai ô Hôm nay và Tháng này không theo bộ lọc.
            ->where('summary.today', 1200000)
            ->where('filters.kind', 'Tiền xe'));

        $this->get('/expenses?q='.urlencode('đà lạt'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('vouchers.data', 1)
            ->where('vouchers.data.0.code', 'PC-021226-01'));

        // Gõ không dấu vẫn tìm ra, kể cả theo loại chi.
        $this->get('/expenses?q='.urlencode('tien dien'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('vouchers.data', 1)
            ->where('vouchers.data.0.code', 'PC-081226-01'));

        $this->get('/expenses?q=PC-2011')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('vouchers.data', 1)
            ->where('vouchers.data.0.amount', 200000));

        $this->get('/expenses?from=2026-12-01&to=2026-12-07')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('vouchers.data', 2)
            ->where('summary.total', 650000));
    }

    public function test_admin_adds_kinds_that_stay_in_the_list_before_any_voucher_uses_them(): void
    {
        $this->signIn($this->admin);

        $this->post('/expense-kinds', ['name' => '  Thuê   kho '])
            ->assertRedirect()->assertSessionHas('success', 'Đã thêm loại chi "Thuê kho".');
        // Thêm lại loại đã có, khác hoa thường: không tạo dòng thứ hai.
        $this->post('/expense-kinds', ['name' => 'thuê kho'])->assertSessionHas('success', 'Loại chi "Thuê kho" đã có sẵn.');
        $this->post('/expense-kinds', ['name' => 'Lương'])->assertSessionHasNoErrors();
        $this->post('/expense-kinds', ['name' => ''])->assertSessionHasErrors('name');
        $this->post('/expense-kinds', ['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');

        $this->assertSame(['Lương', 'Thuê kho'], ExpenseKind::query()->orderBy('name')->pluck('name')->all());
        $this->assertSame(1, ActivityLog::query()->where('action', 'expense.kind_added')->where('target', 'Thuê kho')->count());

        // Loại đã có trên phiếu đứng trước, rồi tới loại đã thêm mà chưa dùng; loại đã có trên phiếu không thêm lại.
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 100000]);
        $this->post('/expense-kinds', ['name' => 'tiền xe'])->assertSessionHas('success', 'Loại chi "Tiền xe" đã có sẵn.');
        $this->get('/expenses')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('kinds', ['Tiền xe', 'Lương', 'Thuê kho']));

        // Phiếu gõ khác hoa thường lấy cách viết của loại đã thêm.
        $this->post('/expenses', ['kind' => 'THUÊ KHO', 'amount' => 2000000])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('expense_vouchers', ['kind' => 'Thuê kho', 'amount' => 2000000]);
    }

    public function test_voucher_keeps_one_optional_proof_image_shrunk_and_served_to_viewers(): void
    {
        $disk = (string) config('market.media.disk');
        $this->signIn($this->admin);

        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 500000, 'images' => [
            UploadedFile::fake()->image('bien-nhan.jpg', 3200, 2400),
        ]])->assertSessionHasNoErrors();

        $voucher = ExpenseVoucher::query()->firstOrFail();
        $images = $voucher->images;
        $this->assertCount(1, $images);
        $this->assertSame('bien-nhan.jpg', $images[0]->original_name);
        // Ảnh lớn được thu về cạnh dài 1600.
        $this->assertSame(1600, max((int) $images[0]->width, (int) $images[0]->height));
        $this->assertStringStartsWith("expenses/{$voucher->id}/", $images[0]->path);
        Storage::disk($disk)->assertExists($images[0]->path);

        $this->get('/expenses')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('vouchers.data.0.images', 1)
            ->where('vouchers.data.0.images.0.id', $images[0]->id)
            ->where('vouchers.data.0.images.0.url', route('crm.expense-images.show', $images[0]))
            ->where('vouchers.data.0.images.0.name', 'bien-nhan.jpg'));

        $this->get("/expense-images/{$images[0]->id}")->assertOk();
        $this->get('/expense-images/999999')->assertNotFound();
    }

    public function test_admin_edits_a_voucher_and_replaces_its_image(): void
    {
        $disk = (string) config('market.media.disk');
        $this->signIn($this->admin);
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 500000, 'note' => 'Xe tải', 'images' => [
            UploadedFile::fake()->image('cu.jpg', 300, 200),
        ]]);
        $voucher = ExpenseVoucher::query()->firstOrFail();
        $old = $voucher->images()->firstOrFail();

        // Đang có ảnh mà gửi thêm ảnh, không bỏ ảnh cũ: quá một ảnh.
        $this->post("/expenses/{$voucher->id}", [
            '_method' => 'put',
            'kind' => 'Tiền xe',
            'amount' => 500000,
            'images' => [UploadedFile::fake()->image('them.jpg', 40, 40)],
        ])->assertSessionHasErrors('images');
        $this->assertSame([$old->id], $voucher->images()->pluck('id')->all());

        // Đổi ảnh: gửi ảnh mới kèm id ảnh cũ cần bỏ. Có tệp thì trình duyệt gửi POST kèm _method=put.
        $this->at('2026-12-10 08:00');
        $this->post("/expenses/{$voucher->id}", [
            '_method' => 'put',
            'kind' => 'Bốc xếp',
            'amount' => 450000,
            'note' => '',
            'images' => [UploadedFile::fake()->image('moi.jpg', 300, 200)],
            'remove_image_ids' => [$old->id],
        ])->assertRedirect()->assertSessionHas('success', 'Đã lưu phiếu chi PC-081226-01.');

        $voucher->refresh();
        $this->assertSame('Bốc xếp', $voucher->kind);
        $this->assertSame(450000, $voucher->amount);
        $this->assertNull($voucher->note);
        // Mã chi và ngày tạo không đổi khi sửa.
        $this->assertSame('PC-081226-01', $voucher->code);
        $this->assertSame('2026-12-08', $voucher->created_at->setTimezone('Asia/Ho_Chi_Minh')->toDateString());

        $new = $voucher->images()->firstOrFail();
        $this->assertSame(1, $voucher->images()->count());
        $this->assertSame('moi.jpg', $new->original_name);
        Storage::disk($disk)->assertExists($new->path);
        Storage::disk($disk)->assertMissing($old->path);

        $log = ActivityLog::query()->where('action', 'expense.updated')->firstOrFail();
        $this->assertSame('Sửa phiếu chi PC-081226-01: thành "Bốc xếp" 450.000đ, thêm 1 ảnh chứng từ, bỏ 1 ảnh chứng từ', $log->properties['text']);

        // Lưu lại không đổi gì thì không ghi thêm Nhật ký.
        $this->put("/expenses/{$voucher->id}", ['kind' => 'Bốc xếp', 'amount' => 450000, 'note' => null])->assertSessionHasNoErrors();
        $this->assertSame(1, ActivityLog::query()->where('action', 'expense.updated')->count());

        // Ảnh của phiếu khác không bị bỏ nhầm.
        $this->post('/expenses', ['kind' => 'Tiền điện', 'amount' => 100000, 'images' => [UploadedFile::fake()->image('khac.jpg', 40, 40)]]);
        $foreign = ExpenseVoucherImage::query()->latest('id')->firstOrFail();
        $this->put("/expenses/{$voucher->id}", ['kind' => 'Bốc xếp', 'amount' => 450000, 'remove_image_ids' => [$foreign->id]])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('expense_voucher_images', ['id' => $foreign->id]);

        // Bỏ ảnh, không thay ảnh mới.
        $this->put("/expenses/{$voucher->id}", ['kind' => 'Bốc xếp', 'amount' => 450000, 'remove_image_ids' => [$new->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $voucher->images()->count());
        Storage::disk($disk)->assertMissing($new->path);
    }

    public function test_admin_deletes_a_voucher_with_its_images(): void
    {
        $disk = (string) config('market.media.disk');
        $this->signIn($this->admin);
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 500000, 'images' => [UploadedFile::fake()->image('anh.jpg', 300, 200)]]);
        $voucher = ExpenseVoucher::query()->firstOrFail();
        $path = (string) $voucher->images()->value('path');

        $this->delete("/expenses/{$voucher->id}")->assertRedirect()->assertSessionHas('success', 'Đã xóa phiếu chi PC-081226-01.');

        $this->assertDatabaseMissing('expense_vouchers', ['id' => $voucher->id]);
        $this->assertSame(0, ExpenseVoucherImage::query()->count());
        Storage::disk($disk)->assertMissing($path);
        $this->assertSame('Xóa phiếu chi PC-081226-01, "Tiền xe" 500.000đ', ActivityLog::query()->where('action', 'expense.deleted')->firstOrFail()->properties['text']);

        // Mã của phiếu đã xóa không cấp lại trong ngày khi còn phiếu số lớn hơn.
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 1]);
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 2]);
        $this->delete('/expenses/'.ExpenseVoucher::query()->where('amount', 1)->value('id'));
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 3]);
        $this->assertSame('PC-081226-03', ExpenseVoucher::query()->where('amount', 3)->value('code'));

        $this->delete('/expenses/999999')->assertNotFound();
    }

    public function test_only_staff_with_the_expenses_permission_and_cost_access_reach_vouchers(): void
    {
        $this->signIn($this->admin)->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 500000, 'images' => [UploadedFile::fake()->image('anh.jpg', 300, 200)]]);
        $voucher = ExpenseVoucher::query()->firstOrFail();
        $image = $voucher->images()->firstOrFail();

        // Kế toán: xem và ghi được.
        $this->signIn($this->makeWholesale('accountant'));
        $this->get('/expenses')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('can_act', true));
        $this->post('/expenses', ['kind' => 'Tiền điện', 'amount' => 100000])->assertSessionHasNoErrors();
        $this->post('/expense-kinds', ['name' => 'Lương'])->assertSessionHasNoErrors();

        // Chỉ được xem: thấy trang và ảnh, không ghi được.
        $this->signIn($this->makeWholesale('accountant', null, ['expenses' => 1]));
        $this->get('/expenses')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('can_act', false)
            ->has('vouchers.data', 2));
        $this->get("/expense-images/{$image->id}")->assertOk();
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 1])->assertForbidden();
        $this->put("/expenses/{$voucher->id}", ['kind' => 'Tiền xe', 'amount' => 1])->assertForbidden();
        $this->post('/expense-kinds', ['name' => 'Thuê kho'])->assertForbidden();
        $this->delete("/expenses/{$voucher->id}")->assertForbidden();

        // Thủ kho không có quyền Phiếu chi; kế toán bị tắt quyền giá vốn cũng không vào được.
        foreach ([$this->makeWholesale('warehouse'), $this->makeWholesale('accountant', null, [], false)] as $user) {
            $this->signIn($user);
            $this->get('/expenses')->assertForbidden();
            $this->get("/expense-images/{$image->id}")->assertForbidden();
            $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 1])->assertForbidden();
        }

        $this->assertSame(2, ExpenseVoucher::query()->count());
        $this->assertSame(500000, $voucher->fresh()?->amount);
        $this->assertSame(['Lương'], ExpenseKind::query()->pluck('name')->all());
    }

    public function test_hub_overview_totals_vouchers_created_in_the_period(): void
    {
        $this->signIn($this->admin);

        // Kỳ mặc định là 7 ngày tới hôm nay (02/12 đến 08/12), kỳ trước là 7 ngày liền trước.
        $this->at('2026-11-28 10:00');
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 200000]);
        $this->at('2026-12-05 23:30');
        $this->post('/expenses', ['kind' => 'Tiền xe', 'amount' => 500000]);
        $this->post('/expenses', ['kind' => 'Bốc xếp', 'amount' => 100000]);
        $this->at('2026-12-08 09:00');
        $this->post('/expenses', ['kind' => 'Tiền điện', 'amount' => 1200000]);

        $this->get('/overview/hub')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('vouchers.total', 1800000)
            ->where('vouchers.previous_total', 200000)
            ->where('vouchers.count', 3)
            ->where('vouchers.by_day', [
                ['date' => '2026-12-05', 'amount' => 600000],
                ['date' => '2026-12-08', 'amount' => 1200000],
            ]));

        // Phiếu chi không gắn vựa: lọc vựa không đổi tổng chi.
        $this->get('/overview/hub?stall_id='.$this->stallB->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('vouchers.total', 1800000));

        $this->get('/overview/hub?from=2026-11-25&to=2026-11-30')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('vouchers.total', 200000)
            ->where('vouchers.count', 1));

        // Thủ kho không có quyền Phiếu chi: không có ô Tổng chi.
        $this->signIn($this->makeWholesale('warehouse'))->get('/overview/hub')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('vouchers', null));
    }
}
