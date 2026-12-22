<?php

namespace Tests\Feature\Crm;

use App\Models\Receipt;
use App\Models\ReceiptLineMedia;
use App\Services\ReceiptService;
use App\Support\MarketSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ScheduledCommandsTest extends CrmTestCase
{
    private function runCommand(string $command): void
    {
        $this->artisan($command)->assertSuccessful();
    }

    /** Phiếu Sạp A1 nhận 13:42 ngày 08/12 chưa có giá cho lái: hạn nhập là hết ngày 10/12. */
    private function receiptWithoutBao(): Receipt
    {
        return $this->receivedReceipt($this->stall, [
            ['Cà tím', 'Thùng 20 kg', 10, 'Đà Lạt', 340000],
            ['Su su', 'Bịch 10 kg', 20, 'Lâm Đồng', 95000],
        ]);
    }

    public function test_stall_is_reminded_every_day_until_the_shift_is_closed(): void
    {
        // Ca 08/12 của Sạp A1 có giao dịch và chưa chốt. Ca của Sạp A2 rỗng.
        $this->at('2026-12-09 06:59');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(0, $this->notified($this->staff, 'shift.close_reminder'));

        $this->at('2026-12-09 07:00');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(1, $this->notified($this->staff, 'shift.close_reminder'));
        $this->assertSame(0, $this->notified($this->staffB, 'shift.close_reminder'));
        $this->assertSame(0, $this->notified($this->admin, 'shift.close_reminder'));

        $notification = $this->staff->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'shift.close_reminder');
        $this->assertSame('Nhắc chốt ca', $notification->data['title']);
        $this->assertArrayHasKey('shift_id', $notification->data['data']);

        $this->assertSame('Sạp A1: ca ngày 08/12 chưa chốt. Hãy kiểm tồn và chốt ca.', $notification->data['body']);

        // Lệnh chạy mỗi phút: trong ngày không gửi lần hai, sang ngày sau đợi tới giờ nhắc chứ không gửi lúc nửa đêm.
        foreach (['2026-12-09 07:01', '2026-12-09 23:59', '2026-12-10 00:00', '2026-12-10 06:59'] as $quiet) {
            $this->at($quiet);
            $this->runCommand('market:remind-shift-close');
            $this->assertSame(1, $this->notified($this->staff, 'shift.close_reminder'), $quiet);
        }

        // Vẫn chưa chốt: mỗi sáng nhắc lại đúng một lần, kèm số ngày đã trễ.
        foreach (['2026-12-10' => 1, '2026-12-11' => 2] as $day => $late) {
            foreach (['07:00', '07:01', '15:00'] as $time) {
                $this->at($day.' '.$time);
                $this->runCommand('market:remind-shift-close');
            }
            $this->assertSame(1 + $late, $this->notified($this->staff, 'shift.close_reminder'), $day);
            $this->assertContains(
                'Sạp A1: ca ngày 08/12 chưa chốt, đã trễ '.$late.' ngày. Đơn bán các ngày sau vẫn đang tính vào ca này. Hãy kiểm tồn và chốt ca.',
                $this->staff->notifications()->get()->pluck('data.body')->all(),
            );
        }

        // Chốt rồi thì thôi; ca kế tiếp có giao dịch mà để qua ngày thì được nhắc riêng, tính trễ lại từ đầu.
        $this->closeShift($this->stall);
        $this->receiptWithoutBao();
        $this->at('2026-12-11 23:00');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(3, $this->notified($this->staff, 'shift.close_reminder'));
        $this->at('2026-12-12 07:00');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(4, $this->notified($this->staff, 'shift.close_reminder'));
        $this->assertContains('Sạp A1: ca ngày 11/12 chưa chốt. Hãy kiểm tồn và chốt ca.', $this->staff->notifications()->get()->pluck('data.body')->all());
    }

    /** Đổi giờ nhắc sang muộn hơn sau khi đã nhắc sáng nay thì hôm nay không nhắc lần nữa. */
    public function test_moving_the_reminder_later_does_not_send_twice_in_one_day(): void
    {
        $this->at('2026-12-09 07:00');
        $this->runCommand('market:remind-shift-close');
        MarketSettings::put(['close_remind_time' => '08:00']);

        $this->at('2026-12-09 08:00');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(1, $this->notified($this->staff, 'shift.close_reminder'));

        $this->at('2026-12-10 07:30');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(1, $this->notified($this->staff, 'shift.close_reminder'));

        $this->at('2026-12-10 08:00');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(2, $this->notified($this->staff, 'shift.close_reminder'));
    }

    public function test_a_shift_closed_in_time_or_without_transactions_gets_no_reminder(): void
    {
        $this->at('2026-12-09 06:30');
        $this->closeShift($this->stall);

        $this->at('2026-12-09 09:30');
        $this->runCommand('market:remind-shift-close');
        $this->runCommand('market:alert-unclosed-shifts');

        $this->assertSame(0, $this->notified($this->staff, 'shift.close_reminder'));
        $this->assertSame(0, $this->notified($this->staffB, 'shift.close_reminder'));
        $this->assertSame(0, $this->notified($this->admin, 'shift.close_alert'));
        $this->assertSame(0, DB::table('market_notification_dispatches')->count());
    }

    public function test_reminder_times_follow_the_settings(): void
    {
        MarketSettings::put(['close_remind_time' => '07:30', 'close_alert_time' => '10:00']);

        $this->at('2026-12-09 07:00');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(0, $this->notified($this->staff, 'shift.close_reminder'));

        $this->at('2026-12-09 07:30');
        $this->runCommand('market:remind-shift-close');
        $this->assertSame(1, $this->notified($this->staff, 'shift.close_reminder'));

        $this->at('2026-12-09 09:30');
        $this->runCommand('market:alert-unclosed-shifts');
        $this->assertSame(0, $this->notified($this->admin, 'shift.close_alert'));

        $this->at('2026-12-09 10:00');
        $this->runCommand('market:alert-unclosed-shifts');
        $this->assertSame(1, $this->notified($this->admin, 'shift.close_alert'));
    }

    public function test_wholesaler_is_alerted_every_day_about_an_unclosed_shift(): void
    {
        $inScope = $this->makeWholesale('warehouse', [$this->stall]);
        $outOfScope = $this->makeWholesale('warehouse', [$this->stallB]);

        $this->at('2026-12-09 08:59');
        $this->runCommand('market:alert-unclosed-shifts');
        $this->assertSame(0, $this->notified($this->admin, 'shift.close_alert'));

        $this->at('2026-12-09 09:00');
        $this->runCommand('market:alert-unclosed-shifts');
        $this->runCommand('market:alert-unclosed-shifts');

        $this->assertSame(1, $this->notified($this->admin, 'shift.close_alert'));
        $this->assertSame(1, $this->notified($inScope, 'shift.close_alert'));
        $this->assertSame(0, $this->notified($outOfScope, 'shift.close_alert'));
        // Cảnh báo dành cho thương lái, vựa không nhận.
        $this->assertSame(0, $this->notified($this->staff, 'shift.close_alert'));

        // Hôm sau vẫn chưa chốt: đợi tới giờ báo rồi báo lại một lần, vẫn đúng phạm vi vựa.
        $this->at('2026-12-10 08:59');
        $this->runCommand('market:alert-unclosed-shifts');
        $this->assertSame(1, $this->notified($this->admin, 'shift.close_alert'));

        $this->at('2026-12-10 09:00');
        $this->runCommand('market:alert-unclosed-shifts');
        $this->runCommand('market:alert-unclosed-shifts');
        $this->assertSame(2, $this->notified($this->admin, 'shift.close_alert'));
        $this->assertSame(2, $this->notified($inScope, 'shift.close_alert'));
        $this->assertSame(0, $this->notified($outOfScope, 'shift.close_alert'));
        $this->assertContains('Sạp A1: ca ngày 08/12 chưa được chốt, đã trễ 1 ngày. Doanh thu các ngày sau đang dồn vào ca này.',
            $this->admin->notifications()->get()->pluck('data.body')->all());
    }

    public function test_stall_is_reminded_about_bao_prices_on_the_due_day(): void
    {
        $receipt = $this->receiptWithoutBao();
        // Phiếu đã có đủ giá cho lái từ lúc lập thì không nhắc.
        $this->receivedReceipt($this->stallB, [['Su su', 'Bịch 10 kg', 5, 'Đà Lạt', 95000, 80000]]);

        foreach (['2026-12-09 08:00', '2026-12-10 06:59'] as $tooEarly) {
            $this->at($tooEarly);
            $this->runCommand('market:remind-bao-prices');
            $this->assertSame(0, $this->notified($this->staff, 'receipt.bao_price_reminder'), $tooEarly);
        }

        $this->at('2026-12-10 07:00');
        $this->runCommand('market:remind-bao-prices');
        $this->at('2026-12-10 15:00');
        $this->runCommand('market:remind-bao-prices');

        $this->assertSame(1, $this->notified($this->staff, 'receipt.bao_price_reminder'));
        $this->assertSame(0, $this->notified($this->staffB, 'receipt.bao_price_reminder'));

        $notification = $this->staff->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'receipt.bao_price_reminder');
        $this->assertSame($receipt->id, $notification->data['data']['receipt_id']);
        $this->assertStringContainsString($receipt->code, $notification->data['body']);
    }

    public function test_no_bao_reminder_when_the_stall_already_entered_every_price(): void
    {
        $receipt = $this->receiptWithoutBao();

        $this->at('2026-12-09 18:00');
        app(ReceiptService::class)->saveBaoPrices($this->stall, $this->staff, $receipt->id, [
            ['line_id' => $this->line($receipt, 'Cà tím')->id, 'bao_price' => 300000],
            ['line_id' => $this->line($receipt, 'Su su')->id, 'bao_price' => 80000],
        ]);

        $this->at('2026-12-10 07:00');
        $this->runCommand('market:remind-bao-prices');
        $this->at('2026-12-11 07:00');
        $this->runCommand('market:alert-overdue-bao-prices');

        $this->assertSame(0, $this->notified($this->staff, 'receipt.bao_price_reminder'));
        $this->assertSame(0, $this->notified($this->admin, 'receipt.bao_price_overdue'));
    }

    public function test_wholesaler_is_alerted_once_when_bao_prices_are_overdue(): void
    {
        $receipt = $this->receiptWithoutBao();
        $inScope = $this->makeWholesale('accountant', [$this->stall]);
        $outOfScope = $this->makeWholesale('accountant', [$this->stallB]);

        // Chưa hết ngày đến hạn, rồi đã quá hạn nhưng chưa tới giờ nhắc buổi sáng.
        foreach (['2026-12-10 23:00', '2026-12-11 06:59'] as $tooEarly) {
            $this->at($tooEarly);
            $this->runCommand('market:alert-overdue-bao-prices');
            $this->assertSame(0, $this->notified($this->admin, 'receipt.bao_price_overdue'), $tooEarly);
        }

        $this->at('2026-12-11 07:00');
        $this->runCommand('market:alert-overdue-bao-prices');
        $this->at('2026-12-12 07:00');
        $this->runCommand('market:alert-overdue-bao-prices');

        $this->assertSame(1, $this->notified($this->admin, 'receipt.bao_price_overdue'));
        $this->assertSame(1, $this->notified($inScope, 'receipt.bao_price_overdue'));
        $this->assertSame(0, $this->notified($outOfScope, 'receipt.bao_price_overdue'));
        $this->assertSame(0, $this->notified($this->staff, 'receipt.bao_price_overdue'));

        $notification = $this->admin->notifications()->get()->first(fn ($n): bool => $n->data['kind'] === 'receipt.bao_price_overdue');
        $this->assertSame($receipt->id, $notification->data['data']['receipt_id']);
    }

    public function test_old_photos_and_videos_are_pruned_with_their_files(): void
    {
        Storage::fake('local');
        $line = $this->makeReceipt($this->stall, 'PN-081026-01', [['Su su', 'Bịch 10 kg', 10]])->lines()->firstOrFail();

        $media = function (string $createdLocal, string $path, bool $withFile = true) use ($line): ReceiptLineMedia {
            if ($withFile) {
                Storage::disk('local')->put($path, 'noi-dung');
            }

            return ReceiptLineMedia::create([
                'receipt_line_id' => $line->id,
                'type' => str_ends_with($path, '.mp4') ? 'video' : 'photo',
                'disk' => 'local',
                'path' => $path,
                'mime' => str_ends_with($path, '.mp4') ? 'video/mp4' : 'image/jpeg',
                'size' => 8,
                'original_name' => basename($path),
                'uploaded_by' => $this->staff->id,
                'created_at' => CarbonImmutable::parse($createdLocal, 'Asia/Ho_Chi_Minh')->utc(),
            ]);
        };

        // Lệnh chạy 02:00 ngày 09/12, giữ 2 tháng: mốc cắt là 02:00 ngày 09/10 giờ chợ.
        $old = $media('2026-10-09 01:59', 'receipts/cu.jpg');
        $oldVideo = $media('2026-09-01 10:00', 'receipts/cu.mp4');
        $lostFile = $media('2026-10-01 10:00', 'receipts/mat-tep.jpg', withFile: false);
        $kept = $media('2026-10-09 02:01', 'receipts/con-han.jpg');
        $recent = $media('2026-11-20 08:00', 'receipts/moi.jpg');

        $this->at('2026-12-09 02:00');
        $this->runCommand('market:prune-receipt-media');

        $this->assertSame([$kept->id, $recent->id], ReceiptLineMedia::query()->orderBy('id')->pluck('id')->all());
        Storage::disk('local')->assertMissing([$old->path, $oldVideo->path, $lostFile->path]);
        Storage::disk('local')->assertExists([$kept->path, $recent->path]);

        // Thời gian lưu lấy từ cài đặt.
        MarketSettings::put(['media_retention_months' => 1]);
        $this->runCommand('market:prune-receipt-media');

        $this->assertSame([$recent->id], ReceiptLineMedia::query()->pluck('id')->all());
        Storage::disk('local')->assertMissing($kept->path);
        Storage::disk('local')->assertExists($recent->path);
    }

    public function test_commands_are_registered_on_the_schedule(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $events = collect(app(Schedule::class)->events());
        $find = fn (string $command): Event => $events->sole(fn (Event $e): bool => str_contains((string) $e->command, $command));

        foreach (['market:remind-shift-close', 'market:alert-unclosed-shifts', 'market:remind-bao-prices', 'market:alert-overdue-bao-prices'] as $command) {
            // Bốn lệnh nhắc chạy mỗi phút và tự kiểm giờ theo cài đặt.
            $this->assertSame('* * * * *', $find($command)->expression, $command);
            $this->assertTrue($find($command)->withoutOverlapping, $command);
        }

        $prune = $find('market:prune-receipt-media');
        $this->assertSame('0 2 * * *', $prune->expression);
        $this->assertSame('Asia/Ho_Chi_Minh', (string) $prune->timezone);
    }
}
