<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ảnh của sản phẩm. Ảnh chụp từ điện thoại thường vài MB nên lúc tải lên thu nhỏ còn cạnh dài
 * tối đa {@see self::MAX_SIDE} điểm ảnh và lưu dạng WebP, để màn Bán hàng tải nhanh.
 *
 * Ảnh nằm ở ổ riêng tư như ảnh phiếu nhập (`market.media.disk`), chỉ phát qua route có đăng nhập.
 * Đường dẫn ảnh kèm `?v=` đổi theo từng lần tải lên, nên trình duyệt và app giữ ảnh trong bộ nhớ đệm lâu
 * mà vẫn thấy ảnh mới ngay sau khi đổi.
 */
final class ProductImage
{
    public const MAX_SIDE = 800;

    /** Giới hạn ảnh tải lên trước khi giải nén: máy ảnh điện thoại 50 MP vẫn lọt, ảnh dựng để phá bộ nhớ thì không. */
    public const MAX_INPUT_SIDE = 12000;

    public const MAX_INPUT_PIXELS = 50_000_000;

    /** Các loại ảnh nhận khi tải lên. */
    public const MIMES = 'image/jpeg,image/png,image/webp';

    /**
     * Đọc và thu nhỏ ảnh tải lên, trả về nội dung tệp sẽ lưu. Gọi trước khi mở giao dịch để ảnh hỏng
     * bị báo lỗi mà chưa ghi gì.
     *
     * Ảnh loại khác (ảnh chứng từ của phiếu chi) dùng lại hàm này với cạnh dài riêng ($maxSide) và tên ô
     * báo lỗi riêng ($field).
     *
     * @return array{bytes: string, ext: string, name: string, width: int|null, height: int|null}
     */
    public static function prepare(UploadedFile $file, int $maxSide = self::MAX_SIDE, string $field = 'image'): array
    {
        $raw = (string) file_get_contents((string) $file->getRealPath());
        // Tên tệp lúc chọn, hiện ở ngăn Sửa sản phẩm. Bỏ phần thư mục nếu trình duyệt gửi kèm.
        $name = Str::limit(basename(str_replace('\\', '/', $file->getClientOriginalName())), 120, '');

        if (! function_exists('imagecreatefromstring')) {
            // Máy chủ không có GD: giữ nguyên ảnh gốc.
            $size = @getimagesizefromstring($raw);

            return [
                'bytes' => $raw,
                'ext' => strtolower($file->extension() ?: 'jpg'),
                'name' => $name,
                'width' => $size === false ? null : $size[0],
                'height' => $size === false ? null : $size[1],
            ];
        }

        // Tệp nén nhỏ vẫn có thể khai kích thước rất lớn; giải nén ra sẽ ngốn hết bộ nhớ máy chủ.
        // Đọc kích thước ở phần đầu tệp trước, quá cỡ thì từ chối mà chưa giải nén.
        $size = @getimagesizefromstring($raw);
        if ($size !== false && ($size[0] > self::MAX_INPUT_SIDE || $size[1] > self::MAX_INPUT_SIDE || $size[0] * $size[1] > self::MAX_INPUT_PIXELS)) {
            throw ValidationException::withMessages([$field => 'Ảnh có kích thước quá lớn. Chọn ảnh nhỏ hơn 50 triệu điểm ảnh.']);
        }

        $image = $size === false ? false : @imagecreatefromstring($raw);
        if ($image === false) {
            throw ValidationException::withMessages([$field => 'Không đọc được ảnh này. Chọn ảnh JPG, PNG hoặc WebP khác.']);
        }

        $image = self::upright($image, $file);
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxSide / max($width, $height));

        if ($scale < 1) {
            $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
            if ($scaled !== false) {
                $image = $scaled;
            }
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($image, null, 82);
        if (! $webp) {
            imagejpeg($image, null, 85);
        }
        $bytes = (string) ob_get_clean();

        return ['bytes' => $bytes, 'ext' => $webp ? 'webp' : 'jpg', 'name' => $name, 'width' => imagesx($image), 'height' => imagesy($image)];
    }

    /**
     * Ghi ảnh đã chuẩn bị cho sản phẩm. Trả về hàm dọn ảnh cũ, gọi sau khi giao dịch xong;
     * giao dịch lỗi thì gọi {@see self::discard()} với sản phẩm để bỏ ảnh vừa ghi.
     *
     * @param  array{bytes: string, ext: string, name: string, width: int|null, height: int|null}  $prepared
     * @return array{disk: string|null, path: string|null} Ảnh cũ cần xóa.
     */
    public static function put(Product $product, array $prepared): array
    {
        $old = ['disk' => $product->image_disk, 'path' => $product->image_path];
        $disk = (string) config('market.media.disk', 'local');
        $path = 'products/'.$product->id.'/'.Str::random(24).'.'.$prepared['ext'];

        Storage::disk($disk)->put($path, $prepared['bytes']);
        $product->forceFill([
            'image_disk' => $disk,
            'image_path' => $path,
            'image_name' => $prepared['name'] === '' ? null : $prepared['name'],
            'image_width' => $prepared['width'],
            'image_height' => $prepared['height'],
            'image_bytes' => strlen($prepared['bytes']),
        ])->save();

        return $old;
    }

    /**
     * Bỏ ảnh của sản phẩm khỏi bản ghi. Trả về ảnh cũ để xóa tệp sau khi giao dịch xong.
     *
     * @return array{disk: string|null, path: string|null}
     */
    public static function clear(Product $product): array
    {
        $old = ['disk' => $product->image_disk, 'path' => $product->image_path];
        $product->forceFill(['image_disk' => null, 'image_path' => null, 'image_name' => null, 'image_width' => null, 'image_height' => null, 'image_bytes' => null])->save();

        return $old;
    }

    /** @param  array{disk: string|null, path: string|null}  $file */
    public static function delete(array $file): void
    {
        if ($file['disk'] !== null && $file['path'] !== null) {
            Storage::disk($file['disk'])->delete($file['path']);
        }
    }

    /**
     * Thông tin ảnh đang lưu cho ngăn Sửa sản phẩm của CRM: tên tệp lúc tải lên, cỡ và dung lượng
     * của ảnh đã thu nhỏ. `null` khi chưa có ảnh; từng mục `null` khi không biết.
     *
     * @return array{name: string|null, width: int|null, height: int|null, bytes: int|null}|null
     */
    public static function meta(Product $product): ?array
    {
        if ($product->image_path === null) {
            return null;
        }

        return [
            'name' => $product->image_name,
            'width' => $product->image_width === null ? null : (int) $product->image_width,
            'height' => $product->image_height === null ? null : (int) $product->image_height,
            'bytes' => $product->image_bytes === null ? null : (int) $product->image_bytes,
        ];
    }

    /** Đường dẫn ảnh theo route đã đặt tên (CRM hoặc API), `null` khi chưa có ảnh. */
    public static function url(Product $product, string $route): ?string
    {
        if ($product->image_path === null) {
            return null;
        }

        return route($route, ['product' => $product->id, 'v' => substr(md5($product->image_path), 0, 10)]);
    }

    /**
     * Đường dẫn ảnh theo nơi đang gọi: lệnh API của app vựa nhận đường dẫn API (tải kèm token),
     * trang CRM nhận đường dẫn web. Dùng cho dữ liệu trình bày chung cho cả hai nơi.
     */
    public static function urlFor(Product $product): ?string
    {
        return self::url($product, request()->routeIs('api.*') ? 'api.v1.products.image' : 'crm.product-images.show');
    }

    public static function response(Product $product): StreamedResponse
    {
        $disk = $product->image_disk;
        $path = $product->image_path;

        if ($disk === null || $path === null || ! Storage::disk($disk)->exists($path)) {
            throw new DomainException('Sản phẩm này chưa có ảnh.', 'PRODUCT_IMAGE_NOT_FOUND', 404);
        }

        // Đường dẫn đổi theo ảnh (tham số v), nên giữ trong bộ nhớ đệm lâu được.
        return Storage::disk($disk)->response($path, null, ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    /** Ảnh JPEG chụp xoay máy mang hướng trong EXIF: xoay lại cho đứng. */
    public static function upright(\GdImage $image, UploadedFile $file): \GdImage
    {
        if ($file->getMimeType() !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data((string) $file->getRealPath());
        $angle = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
    }
}
