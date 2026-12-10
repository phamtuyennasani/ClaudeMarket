<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Phiên "ghi nhớ đăng nhập" của app trước đây không có hạn. Từ nay hết hạn sau
     * market.remember_days ngày không dùng: token cũ nhận hạn đó tính từ lúc chạy migration và
     * được đánh dấu `remember` để mỗi lần dùng thì lùi hạn (xem EnsureStallStaff).
     */
    public function up(): void
    {
        $expiresAt = now()->addDays(max(1, (int) config('market.remember_days', 30)));

        DB::table('personal_access_tokens')
            ->whereNull('expires_at')
            // Theo id, không theo trang: dòng đã sửa rời khỏi điều kiện lọc nên phân trang sẽ bỏ sót.
            ->lazyById()
            ->each(function (object $token) use ($expiresAt): void {
                $abilities = json_decode((string) $token->abilities, true);
                $abilities = is_array($abilities) ? $abilities : [];

                if (! in_array('remember', $abilities, true)) {
                    $abilities[] = 'remember';
                }

                DB::table('personal_access_tokens')->where('id', $token->id)->update([
                    'abilities' => json_encode(array_values($abilities)),
                    'expires_at' => $expiresAt,
                ]);
            });
    }

    public function down(): void
    {
        // Không trả token về vô hạn.
    }
};
