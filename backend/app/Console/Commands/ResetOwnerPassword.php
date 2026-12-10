<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Activity;
use App\Services\Crm\AccountService;
use App\Support\LoginThrottle;
use App\Support\VietText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Chủ đầu mối quên mật khẩu: CRM không có thư hay tin nhắn để tự đặt lại trên web, và không ai khác
 * có quyền đặt lại cho chủ. Người vào được máy chủ chạy lệnh này để đặt mật khẩu mới; quyền chạy lệnh
 * trên máy chủ chính là bằng chứng đó là người quản trị hệ thống.
 *
 * Mật khẩu mới theo cùng luật với CRM. Đặt xong thì mọi phiên CRM đang mở của tài khoản bị đăng xuất.
 */
class ResetOwnerPassword extends Command
{
    protected $signature = 'market:reset-owner-password
        {phone? : Số điện thoại đăng nhập của chủ đầu mối; bỏ trống khi chỉ có một chủ}
        {--generate : Tự tạo mật khẩu ngẫu nhiên và in ra một lần, không hỏi}';

    protected $description = 'Đặt lại mật khẩu CRM cho chủ đầu mối khi quên';

    public function handle(AccountService $accounts): int
    {
        $owner = $this->owner();
        if ($owner === null) {
            return self::FAILURE;
        }

        $generated = (bool) $this->option('generate');
        $password = $generated ? Str::password(14, symbols: false) : $this->askPassword();
        if ($password === null) {
            return self::FAILURE;
        }

        $accounts->setPassword($owner, $password);
        // Quên mật khẩu thường đi kèm nhập sai nhiều lần: bỏ luôn thời gian chờ của số này.
        LoginThrottle::clear($owner->phone);
        Activity::log(null, $owner, 'auth.password_reset', $owner, ['text' => 'Đặt lại bằng lệnh trên máy chủ'], $owner->name);

        $this->info('Đã đặt lại mật khẩu cho '.$owner->name.' ('.$owner->phone.'). Các phiên CRM đang mở của tài khoản đã bị đăng xuất.');
        if ($generated) {
            $this->line('Mật khẩu mới: '.$password);
            $this->line('Đăng nhập rồi đổi lại ở trang Tài khoản của tôi.');
        }

        return self::SUCCESS;
    }

    private function owner(): ?User
    {
        $owners = User::query()->where('role', UserRole::Admin)->orderBy('id')->get();
        if ($owners->isEmpty()) {
            $this->error('Hệ thống chưa có tài khoản chủ đầu mối.');

            return null;
        }

        $input = $this->argument('phone');
        if (is_string($input) && $input !== '') {
            $phone = VietText::phone($input);
            $owner = $owners->firstWhere('phone', $phone);
            if ($owner === null) {
                // Lệnh này chỉ dành cho chủ đầu mối: nhân viên thì chủ đặt lại trong CRM.
                $this->error('Không có chủ đầu mối nào dùng số '.$input.'.');
            }

            return $owner;
        }

        if ($owners->count() === 1) {
            return $owners->first();
        }

        $this->error('Có '.$owners->count().' tài khoản chủ đầu mối, hãy ghi rõ số điện thoại:');
        foreach ($owners as $owner) {
            $this->line('  '.$owner->phone.'  '.$owner->name);
        }

        return null;
    }

    private function askPassword(): ?string
    {
        $password = (string) $this->secret('Mật khẩu mới (ít nhất 8 ký tự, có cả chữ và số)');
        $validator = Validator::make(['password' => $password], ['password' => AccountService::passwordRules()]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return null;
        }

        if ($password !== (string) $this->secret('Nhập lại mật khẩu mới')) {
            $this->error('Hai lần nhập chưa giống nhau. Chưa đổi gì.');

            return null;
        }

        return $password;
    }
}
