<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    /**
     * Thông tin ảnh sản phẩm hiện ở ngăn Sửa sản phẩm của CRM (N03): tên tệp lúc tải lên,
     * cỡ và dung lượng của ảnh đã thu nhỏ đang lưu.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_name', 120)->nullable()->after('image_path');
            $table->unsignedSmallInteger('image_width')->nullable()->after('image_name');
            $table->unsignedSmallInteger('image_height')->nullable()->after('image_width');
            $table->unsignedInteger('image_bytes')->nullable()->after('image_height');
        });

        // Ảnh tải lên trước khi có các cột này: đọc cỡ và dung lượng từ tệp đang lưu. Tên tệp gốc không còn.
        $rows = DB::table('products')->whereNotNull('image_path')->get(['id', 'image_disk', 'image_path']);
        foreach ($rows as $row) {
            $disk = Storage::disk((string) $row->image_disk);
            if (! $disk->exists((string) $row->image_path)) {
                continue;
            }

            $bytes = (string) $disk->get((string) $row->image_path);
            $size = @getimagesizefromstring($bytes);
            DB::table('products')->where('id', $row->id)->update([
                'image_width' => $size === false ? null : $size[0],
                'image_height' => $size === false ? null : $size[1],
                'image_bytes' => strlen($bytes),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['image_name', 'image_width', 'image_height', 'image_bytes']);
        });
    }
};
