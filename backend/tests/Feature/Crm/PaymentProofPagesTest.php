<?php

namespace Tests\Feature\Crm;

use App\Models\PaymentProof;
use App\Models\Stall;
use App\Services\DebtService;
use App\Services\PaymentProofService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

/** Ảnh chứng minh thanh toán vựa thêm ở app, xem trên CRM để đối chiếu. */
class PaymentProofPagesTest extends CrmWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('market.media.disk'));
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->image('chuyen-khoan.jpg', 800, 1600);
    }

    public function test_sales_page_shows_the_photos_of_an_order(): void
    {
        $sale = $this->sell();
        $proof = app(PaymentProofService::class)->add($this->stall, $this->staff, $sale, $this->image());
        $url = route('crm.payment-proofs.show', ['proof' => $proof->id]);

        $this->signIn($this->admin)->get('/sales?sale='.$sale->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sales.data.0.proofs_count', 1)
            ->where('sale.proofs.0.url', $url)
            ->where('sale.proofs.0.uploaded_by', $this->staff->name)
            // CRM chỉ xem.
            ->where('sale.proofs.0.can_delete', false));
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/activity')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('logs.data.0.action_label', 'Thêm ảnh thanh toán của đơn')
            ->where('logs.data.0.target', $sale->code));
    }

    public function test_ledger_shows_the_photos_of_a_collection(): void
    {
        $this->sell();
        $collection = app(DebtService::class)->collect($this->stall, $this->staff, $this->customer->id, 200000);
        app(PaymentProofService::class)->add($this->stall, $this->staff, $collection, $this->image());

        $this->signIn($this->admin)->get('/customers/'.$this->customer->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ledger.data.0.type', 'collection')
            ->has('ledger.data.0.collection.proofs', 1));
    }

    public function test_photos_follow_the_permission_and_stall_scope_of_their_document(): void
    {
        $sale = $this->sell();
        $collection = app(DebtService::class)->collect($this->stall, $this->staff, $this->customer->id, 200000);
        $service = app(PaymentProofService::class);
        $ofSale = '/payment-proofs/'.$service->add($this->stall, $this->staff, $sale, $this->image())->id;
        $ofCollection = '/payment-proofs/'.$service->add($this->stall, $this->staff, $collection, $this->image())->id;

        $this->get($ofSale)->assertRedirect('/login');
        $this->signIn($this->makeWholesale('viewer', levels: ['sales' => 1, 'customers' => 0]));
        $this->get($ofSale)->assertOk();
        $this->get($ofCollection)->assertForbidden();
        $this->signIn($this->makeWholesale('viewer', levels: ['sales' => 0, 'customers' => 1]));
        $this->get($ofSale)->assertForbidden();
        $this->get($ofCollection)->assertOk();

        $other = Stall::create(['code' => 'B2', 'name' => 'Sạp B2']);
        $this->signIn($this->makeWholesale('viewer', [$other]))->get($ofSale)->assertNotFound();
        $this->assertSame(2, PaymentProof::query()->count());
    }
}
