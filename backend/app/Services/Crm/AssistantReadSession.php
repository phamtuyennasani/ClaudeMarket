<?php

namespace App\Services\Crm;

use App\Models\User;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use PDOException;

/** Một ảnh chụp dữ liệu cho cả kế hoạch. Không giữ giao dịch trong lúc chờ AI. */
final class AssistantReadSession
{
    /**
     * @param  list<string>  $tools
     * @param  Closure(User):array<string,mixed>  $read
     * @return array<string,mixed>
     */
    public static function run(User $user, array $tools, Closure $read): array
    {
        $start = hrtime(true);
        $ok = false;
        try {
            $result = self::readOnly(function () use ($user, $read) {
                // Quyền hoặc phạm vi có thể đã đổi trong lúc đợi mô hình.
                $actor = User::query()->find($user->id, [
                    'id', 'role', 'is_active', 'crm_permissions', 'can_view_cost', 'stall_scope', 'name', 'phone', 'tours_auto',
                ]);
                abort_unless($actor && CrmAccess::canView($actor, 'reports_stall'), 403);

                return $read($actor);
            });
            $ok = true;

            return $result;
        } catch (PDOException|LogicException) {
            throw new HttpResponseException(response()->json([
                'message' => 'Mình chưa đọc được dữ liệu CRM. Quản trị viên có thể kiểm tra kết nối bằng php artisan mam:check.',
            ], 503)->header('Cache-Control', 'private, no-store'));
        } finally {
            Log::info('mam.read', [
                'user_id' => $user->id, 'tools' => $tools, 'ok' => $ok,
                'ms' => (int) ((hrtime(true) - $start) / 1000000),
            ]);
        }
    }

    /**
     * @template T
     *
     * @param  Closure():T  $work
     * @return T
     */
    public static function readOnly(Closure $work): mixed
    {
        $db = DB::connection();
        $username = config('market.mam_db_username');
        if (! $username && config('market.mam_db_password')) {
            throw new LogicException('Thiếu MAM_DB_USERNAME cho tài khoản đọc riêng.');
        }
        if ($db->getDriverName() === 'sqlite') {
            if ($username) {
                throw new LogicException('SQLite không hỗ trợ tài khoản đọc riêng.');
            }
            $old = (int) $db->scalar('PRAGMA query_only');
            $db->statement('PRAGMA query_only = ON');
            try {
                return $db->transaction($work);
            } finally {
                $db->statement('PRAGMA query_only = '.($old ? 'ON' : 'OFF'));
            }
        }

        // Tách kết nối để không đổi quyền hoặc trạng thái của kết nối ghi.
        $config = $db->getConfig();
        unset($config['url'], $config['read'], $config['write'], $config['name']);
        if (is_string($username) && $username !== '') {
            $config['username'] = $username;
            $config['password'] = config('market.mam_db_password');
        }
        $name = 'mam_reader';
        try {
            $reader = DB::connectUsing($name, $config, true);
            if (! $reader instanceof Connection) {
                throw new LogicException('Kết nối đọc không hỗ trợ kiểm tra loại cơ sở dữ liệu.');
            }

            return DB::usingConnection($name, function () use ($reader, $work) {
                if (! in_array($reader->getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
                    throw new LogicException('Mầm cần kết nối có hỗ trợ giao dịch chỉ đọc.');
                }
                if ($reader->getDriverName() !== 'pgsql') {
                    $reader->statement('SET TRANSACTION READ ONLY');
                }

                return $reader->transaction(function () use ($work, $reader) {
                    if ($reader->getDriverName() === 'pgsql') {
                        $reader->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                    }

                    return $work();
                });
            });
        } finally {
            DB::purge($name);
        }
    }
}
