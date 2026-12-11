<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Api\V1\PushInstallationController;
use App\Models\PushInstallation;
use Illuminate\Support\Str;

/**
 * Một tài khoản không đăng ký được vô số máy nhận thông báo đẩy: quá mức thì bỏ máy lâu không
 * thấy nhất, để mỗi thông báo không phải gửi tới hàng loạt mã máy giả.
 */
class PushInstallationLimitTest extends MarketTestCase
{
    public function test_an_account_keeps_only_the_most_recent_installations(): void
    {
        $max = PushInstallationController::MAX_PER_USER;
        $ids = [];

        foreach (range(1, $max + 3) as $i) {
            $this->travel(1)->minutes();
            $ids[] = $id = (string) Str::uuid();

            $this->putJson('/api/v1/me/push-installations/'.$id, [
                'platform' => 'android',
                'fid' => 'fid-'.$i,
                'permission_status' => 'authorized',
            ])->assertOk();
        }

        $kept = PushInstallation::query()->where('user_id', $this->staff->id)->pluck('installation_id')->all();

        $this->assertCount($max, $kept);
        $this->assertEqualsCanonicalizing(array_slice($ids, -$max), $kept);

        // Máy đã đăng ký gọi lại để cập nhật thì không làm mất máy nào.
        $this->putJson('/api/v1/me/push-installations/'.end($ids), [
            'platform' => 'android',
            'fid' => 'fid-moi',
            'permission_status' => 'authorized',
        ])->assertOk();

        $this->assertSame($max, PushInstallation::query()->where('user_id', $this->staff->id)->count());
    }

    public function test_the_limit_is_per_account(): void
    {
        $other = $this->makeStaff($this->stall, '0935555448', 'Nhân viên khác');
        PushInstallation::create([
            'installation_id' => (string) Str::uuid(),
            'user_id' => $other->id,
            'platform' => 'android',
            'fid' => 'fid-nguoi-khac',
            'permission_status' => 'authorized',
            'last_seen_at' => now()->subYear(),
        ]);

        foreach (range(1, PushInstallationController::MAX_PER_USER + 1) as $i) {
            $this->putJson('/api/v1/me/push-installations/'.Str::uuid(), [
                'platform' => 'android',
                'fid' => 'fid-'.$i,
                'permission_status' => 'authorized',
            ])->assertOk();
        }

        $this->assertSame(1, PushInstallation::query()->where('user_id', $other->id)->count());
    }
}
