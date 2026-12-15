<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Customer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ảnh của khách sỉ, vựa tải lên ở app. Thu nhỏ và lưu như ảnh sản phẩm ({@see ProductImage::prepare()}),
 * ở ổ riêng tư, chỉ phát qua route có đăng nhập. Đường dẫn ảnh kèm `?v=` đổi theo từng lần tải lên.
 */
final class CustomerImage
{
    /**
     * Ghi ảnh đã chuẩn bị cho khách. Trả về ảnh cũ để xóa tệp sau khi giao dịch xong.
     *
     * @param  array{bytes: string, ext: string, name: string, width: int|null, height: int|null}  $prepared
     * @return array{disk: string|null, path: string|null}
     */
    public static function put(Customer $customer, array $prepared): array
    {
        $old = self::file($customer);
        $disk = (string) config('market.media.disk', 'local');
        $path = 'customers/'.$customer->id.'/'.Str::random(24).'.'.$prepared['ext'];

        Storage::disk($disk)->put($path, $prepared['bytes']);
        $customer->forceFill(['image_disk' => $disk, 'image_path' => $path])->save();

        return $old;
    }

    /**
     * Bỏ ảnh của khách khỏi bản ghi. Trả về ảnh cũ để xóa tệp sau khi giao dịch xong.
     *
     * @return array{disk: string|null, path: string|null}
     */
    public static function clear(Customer $customer): array
    {
        $old = self::file($customer);
        $customer->forceFill(['image_disk' => null, 'image_path' => null])->save();

        return $old;
    }

    /** @return array{disk: string|null, path: string|null} */
    public static function file(Customer $customer): array
    {
        return ['disk' => $customer->image_disk, 'path' => $customer->image_path];
    }

    /**
     * Đường dẫn ảnh theo nơi đang gọi: lệnh API của app vựa nhận đường dẫn API (tải kèm token),
     * trang CRM nhận đường dẫn web. `null` khi khách chưa có ảnh.
     */
    public static function urlFor(Customer $customer): ?string
    {
        if ($customer->image_path === null) {
            return null;
        }

        return route(
            request()->routeIs('api.*') ? 'api.v1.customers.image' : 'crm.customer-images.show',
            ['customer' => $customer->id, 'v' => substr(md5($customer->image_path), 0, 10)],
        );
    }

    public static function response(Customer $customer): StreamedResponse
    {
        $disk = $customer->image_disk;
        $path = $customer->image_path;

        if ($disk === null || $path === null || ! Storage::disk($disk)->exists($path)) {
            throw new DomainException('Khách này chưa có ảnh.', 'CUSTOMER_IMAGE_NOT_FOUND', 404);
        }

        // Đường dẫn đổi theo ảnh (tham số v), nên giữ trong bộ nhớ đệm lâu được.
        return Storage::disk($disk)->response($path, null, ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }
}
