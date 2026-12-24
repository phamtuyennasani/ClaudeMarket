<?php

namespace Tests\Feature\Api;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\DebtCollection;
use App\Models\PaymentProof;
use App\Models\Sale;
use App\Models\Stall;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Ảnh chứng minh thanh toán: vựa thêm ở app sau khi bán hoặc thu nợ, giữ để đối chiếu.
 */
class PaymentProofTest extends MarketTestCase
{
    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disk = (string) config('market.media.disk');
        Storage::fake($this->disk);
    }

    private function upload(string $url, ?UploadedFile $file = null, array $headers = []): TestResponse
    {
        return $this->post('/api/v1'.$url, ['image' => $file ?? UploadedFile::fake()->image('chuyen-khoan.jpg', 1080, 2400)], ['Accept' => 'application/json', ...$headers]);
    }

    private function sell(): int
    {
        return (int) $this->postJson('/api/v1/sales', [...$this->designOrder(), 'payment_method' => 'transfer'])
            ->assertCreated()
            ->assertJsonPath('data.proofs', [])
            ->assertJsonPath('data.proofs_count', 0)
            ->json('data.id');
    }

    private function collect(Customer $customer, int $amount): int
    {
        return (int) $this->postJson('/api/v1/customers/'.$customer->id.'/collections', ['amount' => $amount, 'payment_method' => 'transfer'])
            ->assertCreated()
            ->assertJsonPath('data.proofs', [])
            ->json('data.id');
    }

    public function test_photos_are_added_to_a_sale_without_touching_its_money(): void
    {
        $id = $this->sell();
        $before = Sale::query()->findOrFail($id)->getAttributes();

        $url = $this->upload("/sales/{$id}/proofs")
            ->assertCreated()
            ->assertJsonPath('data.uploaded_by', $this->staff->name)
            ->assertJsonPath('data.can_delete', true)
            ->assertJsonPath('data.height', 1600)
            ->json('data.url');
        $this->upload("/sales/{$id}/proofs", UploadedFile::fake()->image('bien-nhan.png', 600, 400))->assertCreated()->assertJsonPath('data.width', 600);

        $this->assertSame($before, Sale::query()->findOrFail($id)->getAttributes());
        $this->getJson("/api/v1/sales/{$id}")->assertOk()
            ->assertJsonCount(2, 'data.proofs')
            ->assertJsonPath('data.proofs_count', 2)
            ->assertJsonPath('data.proofs.0.url', $url);
        $this->getJson('/api/v1/sales')->assertOk()->assertJsonPath('data.0.proofs_count', 2)->assertJsonMissingPath('data.0.proofs');

        // Ảnh thu nhỏ còn cạnh dài 1600, chỉ phát qua đường dẫn có đăng nhập.
        $proof = PaymentProof::query()->orderBy('id')->firstOrFail();
        $this->assertStringStartsWith("payment-proofs/sales/{$id}/", $proof->path);
        [$width, $height] = (array) getimagesizefromstring((string) Storage::disk($this->disk)->get($proof->path));
        $this->assertSame([720, 1600], [$width, $height]);
        $this->get((string) $url)->assertOk()->assertHeader('Content-Type', 'image/webp');

        $log = ActivityLog::query()->where('action', 'sale.proof_added')->firstOrFail();
        $this->assertSame([Sale::query()->findOrFail($id)->code, $this->staff->id], [$log->target, $log->user_id]);
    }

    public function test_photos_are_added_to_a_debt_collection_and_show_in_the_ledger(): void
    {
        $customer = $this->makeCustomer($this->stall, 'Quán bún Cô Ba', debt: 900000);
        $id = $this->collect($customer, 400000);

        $proofId = $this->upload("/collections/{$id}/proofs")->assertCreated()->json('data.id');

        $this->getJson('/api/v1/customers/'.$customer->id)->assertOk()
            ->assertJsonPath('ledger.0.collection.id', $id)
            ->assertJsonPath('ledger.0.collection.proofs.0.id', $proofId)
            ->assertJsonPath('ledger.0.collection.proofs.0.can_delete', true);
        // Sửa lần thu thì ảnh vẫn còn.
        $this->putJson("/api/v1/collections/{$id}", ['amount' => 300000])->assertOk()->assertJsonPath('data.proofs.0.id', $proofId);
        $this->assertSame(1, ActivityLog::query()->where('action', 'debt.proof_added')->where('subject_id', $id)->count());

        // Lần thu đã đảo thì không thêm ảnh nữa, ảnh cũ vẫn xem được.
        $this->postJson("/api/v1/collections/{$id}/reverse", ['reason' => 'Ghi nhầm khách'])->assertOk()->assertJsonCount(1, 'data.proofs');
        $this->upload("/collections/{$id}/proofs")->assertConflict()->assertJsonPath('code', 'COLLECTION_REVERSED');
        $this->get('/api/v1/payment-proofs/'.$proofId)->assertOk();
    }

    public function test_surplus_and_wholesaler_collections_take_no_photos(): void
    {
        $customer = $this->makeCustomer($this->stall, 'Quán bún Cô Ba', debt: 900000);
        // Tiền dư của đơn trừ vào nợ cũ: ảnh thuộc về đơn.
        $this->postJson('/api/v1/sales', $this->designOrder(1600000, $customer->id))->assertCreated();
        $surplus = DebtCollection::query()->whereNotNull('sale_id')->firstOrFail();
        $this->upload("/collections/{$surplus->id}/proofs")->assertConflict()->assertJsonPath('code', 'COLLECTION_FROM_SALE');

        $byWholesaler = $surplus->replicate()->fill(['sale_id' => null, 'shift_id' => null, 'code' => 'TL-A1-1', 'seq' => null]);
        $byWholesaler->save();
        $this->upload("/collections/{$byWholesaler->id}/proofs")->assertConflict()->assertJsonPath('code', 'COLLECTION_BY_WHOLESALER');
        $this->assertSame(0, PaymentProof::query()->count());
        $this->assertSame([], Storage::disk($this->disk)->allFiles());
    }

    public function test_a_wrong_photo_is_deleted_during_the_shift_and_kept_after_closing(): void
    {
        $id = $this->sell();
        $wrong = $this->upload("/sales/{$id}/proofs")->assertCreated()->json('data.id');
        $path = PaymentProof::query()->findOrFail($wrong)->path;

        $this->deleteJson('/api/v1/payment-proofs/'.$wrong)->assertOk();
        Storage::disk($this->disk)->assertMissing($path);
        $this->assertSame(1, ActivityLog::query()->where('action', 'sale.proof_removed')->count());
        $this->getJson('/api/v1/payment-proofs/'.$wrong)->assertNotFound()->assertJsonPath('code', 'PROOF_NOT_FOUND');

        $kept = $this->upload("/sales/{$id}/proofs")->assertCreated()->json('data.id');
        $this->closeShiftCleanly();
        $this->deleteJson('/api/v1/payment-proofs/'.$kept)->assertConflict()->assertJsonPath('code', 'PROOF_LOCKED');

        // Đơn của ca đã chốt vẫn thêm ảnh được; ảnh mới thuộc ca đang mở nên xóa được.
        $late = $this->upload("/sales/{$id}/proofs")->assertCreated()->json('data.id');
        $this->getJson("/api/v1/sales/{$id}")->assertOk()
            ->assertJsonPath('data.proofs.0.can_delete', false)
            ->assertJsonPath('data.proofs.1.id', $late)
            ->assertJsonPath('data.proofs.1.can_delete', true);
    }

    public function test_limits_bad_files_retries_and_other_stalls(): void
    {
        $id = $this->sell();
        $this->postJson("/api/v1/sales/{$id}/proofs", [])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->upload("/sales/{$id}/proofs", UploadedFile::fake()->create('sao-ke.pdf', 20, 'application/pdf'))
            ->assertUnprocessable()->assertJsonPath('errors.image.0', 'Ảnh phải là JPG, PNG hoặc WebP.');
        $this->upload("/sales/{$id}/proofs", UploadedFile::fake()->image('to.jpg')->size(10 * 1024 + 1))
            ->assertUnprocessable()->assertJsonPath('errors.image.0', 'Ảnh tối đa 10 MB.');

        // Gửi lại cùng mã vì mất phản hồi: chỉ lưu một ảnh.
        $first = $this->upload("/sales/{$id}/proofs", headers: ['Idempotency-Key' => 'anh-1'])->assertCreated()->json('data.id');
        $this->upload("/sales/{$id}/proofs", headers: ['Idempotency-Key' => 'anh-1'])->assertCreated()->assertJsonPath('data.id', $first);
        for ($i = 2; $i <= 5; $i++) {
            $this->upload("/sales/{$id}/proofs")->assertCreated();
        }
        $this->upload("/sales/{$id}/proofs")->assertConflict()->assertJsonPath('code', 'PROOF_LIMIT')->assertJsonPath('meta.max_images', 5);
        $this->assertCount(5, Storage::disk($this->disk)->allFiles());

        // Vựa khác không thấy ảnh, không thêm được vào đơn này.
        PaymentProof::query()->whereKey($first)->update(['stall_id' => Stall::create(['code' => 'B2', 'name' => 'Sạp B2'])->id]);
        $this->getJson('/api/v1/payment-proofs/'.$first)->assertNotFound();
        $this->deleteJson('/api/v1/payment-proofs/'.$first)->assertNotFound();
        $this->upload('/sales/999999/proofs')->assertNotFound()->assertJsonPath('code', 'SALE_NOT_FOUND');
        $this->upload('/collections/999999/proofs')->assertNotFound()->assertJsonPath('code', 'COLLECTION_NOT_FOUND');
    }
}
