<?php

namespace Tests\Feature\Api;

use App\Models\ActivityLog;
use App\Models\Stall;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Ảnh khách sỉ: vựa chụp hoặc chọn ở app, danh sách khách và màn Chọn khách hiện ảnh.
 */
class CustomerImageTest extends MarketTestCase
{
    public function test_stall_sets_replaces_and_removes_a_customer_photo(): void
    {
        $disk = (string) config('market.media.disk');
        Storage::fake($disk);
        $id = $this->customer->id;

        $this->getJson('/api/v1/customers?filter=all')->assertOk()->assertJsonPath('data.0.image_url', null);

        $first = $this->post('/api/v1/customers/'.$id.'/image', ['image' => UploadedFile::fake()->image('ut-muoi.jpg', 2400, 1800)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.name', 'Quán cơm Út Mười')
            ->json('data.image_url');
        $this->assertStringContainsString('/api/v1/customers/'.$id.'/image?v=', (string) $first);

        // Ảnh được thu nhỏ còn cạnh dài 800 và lưu ở thư mục của khách.
        $path = (string) $this->customer->refresh()->image_path;
        $this->assertStringStartsWith('customers/'.$id.'/', $path);
        [$width, $height] = (array) getimagesizefromstring((string) Storage::disk($disk)->get($path));
        $this->assertSame([800, 600], [$width, $height]);

        // Danh sách, sổ nợ và bản chụp mất mạng cùng có đường dẫn ảnh.
        $this->getJson('/api/v1/customers?filter=all')->assertOk()->assertJsonPath('data.0.image_url', $first);
        $this->getJson('/api/v1/customers/'.$id)->assertOk()->assertJsonPath('data.image_url', $first);
        $snapshot = collect($this->getJson('/api/v1/offline/snapshot')->assertOk()->json('customers'));
        $this->assertSame($first, $snapshot->firstWhere('id', $id)['image_url']);

        $this->get((string) $first)->assertOk()->assertHeader('Content-Type', 'image/webp');

        // Thay ảnh: đường dẫn đổi, tệp cũ bị xóa.
        $second = $this->post('/api/v1/customers/'.$id.'/image', ['image' => UploadedFile::fake()->image('ut-muoi-moi.png', 300, 200)], ['Accept' => 'application/json'])
            ->assertOk()
            ->json('data.image_url');
        $this->assertNotSame($first, $second);
        Storage::disk($disk)->assertMissing($path);
        $newPath = (string) $this->customer->refresh()->image_path;
        Storage::disk($disk)->assertExists($newPath);

        // Bỏ ảnh.
        $this->deleteJson('/api/v1/customers/'.$id.'/image')->assertOk()->assertJsonPath('data.image_url', null);
        Storage::disk($disk)->assertMissing($newPath);
        $this->assertNull($this->customer->refresh()->image_path);
        $this->getJson('/api/v1/customers/'.$id.'/image')->assertNotFound()->assertJsonPath('code', 'CUSTOMER_IMAGE_NOT_FOUND');

        $this->assertSame(3, ActivityLog::query()->where('action', 'customer.updated')->where('subject_id', $id)->count());
    }

    public function test_bad_files_and_other_stalls_customers_are_refused(): void
    {
        Storage::fake((string) config('market.media.disk'));
        $id = $this->customer->id;

        $this->postJson('/api/v1/customers/'.$id.'/image', [])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->post('/api/v1/customers/'.$id.'/image', ['image' => UploadedFile::fake()->create('so-no.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');
        $this->post('/api/v1/customers/'.$id.'/image', ['image' => UploadedFile::fake()->image('to.jpg')->size(5 * 1024 + 1)], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'Ảnh khách tối đa 5 MB.');
        $this->assertNull($this->customer->refresh()->image_path);

        $other = $this->makeCustomer(Stall::create(['code' => 'B2', 'name' => 'Sạp B2']), 'Quán bún Cô Ba');
        $this->post('/api/v1/customers/'.$other->id.'/image', ['image' => UploadedFile::fake()->image('co-ba.jpg', 300, 200)], ['Accept' => 'application/json'])
            ->assertNotFound()
            ->assertJsonPath('code', 'CUSTOMER_NOT_FOUND');
        $this->getJson('/api/v1/customers/'.$other->id.'/image')->assertNotFound()->assertJsonPath('code', 'CUSTOMER_NOT_FOUND');
        $this->deleteJson('/api/v1/customers/'.$other->id.'/image')->assertNotFound();
    }
}
