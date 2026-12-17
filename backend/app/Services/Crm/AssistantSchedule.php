<?php

namespace App\Services\Crm;

use App\Models\MamSchedule;
use App\Models\Stall;
use App\Models\User;
use App\Notifications\MarketNotification;
use App\Support\MarketTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AssistantSchedule
{
    public const HEARTBEAT = 'mam:schedules:heartbeat';

    public const SECTIONS = ['sales' => 'Doanh thu', 'debts' => 'Công nợ', 'shifts' => 'Ca bán', 'receipts' => 'Phiếu nhập', 'expenses' => 'Chi phí và hao hụt'];

    public static function enabled(): bool
    {
        return AssistantAgentTools::copilot() && config('market.mam_schedules');
    }

    /** @return array<string,mixed> */
    public static function tool(): array
    {
        return AssistantAgentTools::tool('crm_schedule', 'Xem hoặc đề xuất lịch báo cáo, nhắc việc và cảnh báo của chính chủ CRM. Không gửi hoặc tự lưu. Đề nghị sửa, xóa, tạm ngưng thì mở danh sách lịch. Chủ CRM tự chọn thêm người nhận có quyền khi duyệt.', [
            'history' => ['type' => 'boolean', 'description' => 'Nhận diện doanh thu và số đơn bất thường so với cùng thứ 8 tuần trước.'],
            'intent' => ['type' => 'string', 'enum' => ['list', 'draft']],
            'frequency' => ['type' => 'string', 'enum' => ['daily', 'weekly']],
            'time' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 5, 'description' => 'Giờ địa phương HH:MM'],
            'weekday' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7, 'description' => 'Thứ hai là 1, chủ nhật là 7.'],
            'mode' => ['type' => 'string', 'enum' => ['digest', 'alerts'], 'description' => 'digest gửi định kỳ. alerts chỉ nhắc khi có việc cần chú ý.'],
            'stall' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
            'sections' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(self::SECTIONS)], 'minItems' => 1, 'maxItems' => 5],
            'drop' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Mức giảm doanh thu theo phần trăm.'],
            'expense' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Tỷ lệ chi trên doanh thu, phần trăm.'],
            'debt' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 999999999999, 'description' => 'Dư nợ mỗi khách, đơn vị đồng.'],
        ], ['intent']);
    }

    /** @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function suggest(User $user, array $args, AssistantConversation $conversation): array
    {
        AssistantTools::authorize($user, 'mam_schedule');
        $draft = $args['intent'] === 'draft';
        $name = trim($args['stall'] ?? '');
        unset($args['intent'],$args['stall']);
        if ($name !== '' && $name !== 'all') {
            $args['stall_id'] = AssistantDirectory::stallId($user, $name);
            if (! $args['stall_id']) {
                SalesReportQuestion::ask('Mình chưa xác định được vựa. Bạn nói rõ mã vựa nhé.');
            }
        }
        if (isset($args['time']) && ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $args['time'])) {
            SalesReportQuestion::ask('Bạn cho mình biết giờ nhận bản tin, ví dụ 07:30 nhé.');
        }

        return ['kind' => 'schedule', 'draft' => $draft ? $args : null, 'message' => $draft ?
            'Mình đã soạn lịch cho bạn. Bạn kiểm tra các mục, giờ và ngưỡng cảnh báo trước khi bật nhé.' : 'Bạn có thể xem bản tin mới nhất, sửa hoặc tạm dừng từng lịch tại đây.',
            'context' => $conversation->reportContext($conversation->filters)];
    }

    public static function scope(User $user, ?int $id): string
    {
        if (! $id) {
            return 'Tất cả vựa';
        }
        foreach (CrmAccess::stalls($user) as $stall) {
            if ($stall['id'] === $id && $stall['is_active']) {
                return 'Vựa '.$stall['code'].' · '.$stall['name'];
            }
        }
        self::invalid('Vựa đã ngừng hoạt động hoặc thay đổi quyền. Bạn chọn lại nhé.');
    }

    /** @param array<string,mixed> $options */
    private static function label(array $options): string
    {
        $day = $options['frequency'] === 'daily' ? 'Hằng ngày' : ($options['weekday'] === 7 ? 'Chủ nhật' : 'Thứ '.($options['weekday'] + 1));

        return $day.' lúc '.$options['time'].' · '.($options['mode'] === 'alerts' ? 'Chỉ cảnh báo' : 'Bản tin định kỳ');
    }

    /** @param array<string,mixed> $values
     * @return array{array<string,mixed>,list<string>,array<string,mixed>}
     */
    public static function prepare(User $user, array $values, bool $lock): array
    {
        AssistantTools::authorize($user, 'mam_schedule');
        $remove = ($values['remove'] ?? false) === true;
        $rules = ['id' => ['sometimes', 'integer', 'min:1'], 'version' => ['required_with:id', 'integer', 'min:1'], 'remove' => ['sometimes', 'boolean']];
        if (! $remove) {
            $rules += ['recipients' => ['sometimes', 'array', 'list', 'max:20'], 'recipients.*' => ['integer', 'min:1', 'distinct'], 'history' => ['sometimes', 'boolean'], 'enabled' => ['required', 'boolean'], 'frequency' => ['required', 'in:daily,weekly'], 'weekday' => ['required', 'integer', 'between:1,7'],
                'time' => ['required', 'date_format:H:i'], 'mode' => ['required', 'in:digest,alerts'], 'stall_id' => ['nullable', 'integer', 'min:1'],
                'sections' => ['required', 'array', 'min:1', 'max:5'], 'sections.*' => ['string', 'distinct', Rule::in(array_keys(self::SECTIONS))],
                'drop' => ['required', 'integer', 'between:1,100'], 'expense' => ['required', 'integer', 'between:1,100'],
                'debt' => ['required', 'integer', 'between:1,999999999999']];
        }
        $data = validator($values, $rules)->validate();
        if (array_diff_key($values, $rules) || ($remove && ! isset($data['id'])) || (! isset($data['id']) && isset($data['version']))
            || (! $remove && (! array_is_list($data['sections']) || ! is_bool($data['enabled'])))) {
            ReportTools::invalid();
        }
        $owned = MamSchedule::query()->where('user_id', $user->id);
        $old = null;
        if (isset($data['id'])) {
            $old = (clone $owned)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail((int) $data['id']);
            if ($data['version'] !== $old->version) {
                self::invalid('Lịch đã được thay đổi. Bạn mở bản mới để xem lại nhé.');
            }
        } elseif ((clone $owned)->count() >= 12) {
            self::invalid('Bạn đã có 12 lịch. Hãy sửa một lịch đang có nhé.');
        }
        $summary = ['Người nhận · '.$user->name.' (chủ CRM)'];
        if ($old) {
            $summary[] = 'Lịch hiện tại · '.self::label($old->options).' · '.$old->options['scope'];
        }
        if ($remove) {
            $summary[] = 'Xóa lịch và bản tin gần nhất trong Mầm. Thông báo đã gửi vẫn nằm trong hộp thư.';

            return [$data, $summary, ['version' => $old?->version]];
        }
        $id = isset($data['stall_id']) ? (int) $data['stall_id'] : null;
        $scope = ! $data['enabled'] && $old && $id === $old->options['stall_id']
            ? $old->options['scope'] : self::scope($user, $id);
        $options = ['frequency' => $data['frequency'], 'weekday' => $data['frequency'] === 'weekly' ? (int) $data['weekday'] : 1,
            'time' => $data['time'], 'mode' => $data['mode'], 'stall_id' => $id, 'scope' => $scope,
            'sections' => array_values(array_intersect(array_keys(self::SECTIONS), $data['sections'])),
            'drop' => (int) $data['drop'], 'expense' => (int) $data['expense'], 'debt' => (int) $data['debt']];
        $options['history'] = in_array('sales', $options['sections'], true) && (bool) ($data['history'] ?? false);
        $options['recipients'] = array_map('intval', $data['recipients'] ?? []);
        sort($options['recipients']);
        $readers = MamWatch::readers($options, $data['enabled'], $lock);
        if ($data['enabled'] && $readers) {
            $summary[] = 'Gửi thêm cho '.implode(', ', array_map(static fn (User $u) => $u->name.' #'.$u->id, $readers)).'. Người nhận xem được toàn bộ bản tin này.';
        }
        if ($options['history']) {
            $summary[] = 'So doanh thu và số đơn với tối đa 8 kỳ cùng thứ. Mức lệch tối thiểu 25% và 3 lần độ lệch tuyệt đối trung vị đã chuẩn hóa.';
        }
        $fingerprint = hash('sha256', json_encode(array_intersect_key($options, array_flip(['frequency', 'weekday', 'time', 'mode', 'stall_id', 'sections'])), JSON_THROW_ON_ERROR));
        if ($owned->when($old, fn ($q) => $q->whereKeyNot($old->id))->where('fingerprint', $fingerprint)->exists()) {
            self::invalid('Bạn đã có lịch trùng giờ và nội dung. Hãy chỉnh sửa lịch đang có nhé.');
        }
        $summary[] = ($data['enabled'] ? 'Bật lịch' : 'Tạm dừng').' · '.self::label($options).' · '.MarketTime::tz();
        $summary[] = $scope.' · '.implode(', ', array_intersect_key(self::SECTIONS, array_flip($options['sections'])));
        $summary[] = $options['frequency'] === 'daily' ? 'Ngày bán hôm qua. Công nợ và việc chờ theo thời điểm chạy.' : '7 ngày bán vừa qua đến hết hôm qua. Công nợ và việc chờ theo thời điểm chạy.';
        if (in_array('sales', $options['sections'], true)) {
            $summary[] = 'Doanh thu giảm từ '.$options['drop'].'% so với kỳ liền trước đã chốt.';
        }
        if (in_array('debts', $options['sections'], true)) {
            $summary[] = 'Khách nợ từ '.number_format($options['debt'], 0, ',', '.').' đ hoặc có đảo thu nợ.';
        }
        if (in_array('expenses', $options['sections'], true)) {
            $summary[] = 'Chi phí từ '.$options['expense'].'% doanh thu, có chi khi chưa có doanh thu hoặc ca hao hụt.';
        }
        if (in_array('shifts', $options['sections'], true)) {
            $summary[] = 'Ca đến hạn chưa chốt.';
        }
        if (in_array('receipts', $options['sections'], true)) {
            $summary[] = 'Phiếu nhận thiếu chờ xác nhận hoặc quá hạn báo giá.';
        }
        if ($data['enabled']) {
            $summary[] = 'Kể từ giờ hẹn tiếp theo, CRM tự gửi nhắc vào hộp thư và thiết bị đã bật thông báo. Xem số liệu bên trong Mầm. Bạn có thể tạm dừng bất cứ lúc nào.';
        }

        return [['id' => $old?->id, 'enabled' => $data['enabled'], 'options' => $options, 'fingerprint' => $fingerprint], $summary, ['version' => $old?->version]];
    }

    /** @param array<string,mixed> $data
     * @return array{message:string}
     */
    public static function save(User $user, array $data): array
    {
        AssistantTools::authorize($user, 'mam_schedule');
        $item = isset($data['id']) ? MamSchedule::query()->where('user_id', $user->id)->findOrFail((int) $data['id']) : new MamSchedule;
        $remove = ! empty($data['remove']);
        if ($remove) {
            $item->delete();
        } else {
            $item->user_id = $user->id;
            $item->version = ($item->version ?? 0) + 1;
            if ($item->exists && $item->options !== $data['options']) {
                $item->latest = null;
                $item->last_run = null;
            }
            $item->enabled = $data['enabled'];
            $item->options = $data['options'];
            $item->fingerprint = $data['fingerprint'];
            $item->save();
        }
        logger()->info('mam.schedule', ['id' => $item->id, 'actor' => $user->id, 'removed' => $remove, 'version' => $item->version]);

        return ['message' => $remove ? 'Đã xóa lịch.' : ($item->enabled ? 'Đã bật lịch cho tài khoản của bạn.' : 'Đã tạm dừng lịch.')];
    }

    /** @return array<string,mixed> */
    public static function dashboard(User $user): array
    {
        AssistantTools::authorize($user, 'mam_schedule');
        $schedules = [];
        $stalls = array_values(array_filter(CrmAccess::stalls($user), fn ($stall) => $stall['is_active']));
        $ids = array_column($stalls, 'id');
        foreach (MamSchedule::query()->where('user_id', $user->id)->latest('last_run')->latest('id')->get() as $item) {
            $available = $item->options['stall_id'] === null || in_array($item->options['stall_id'], $ids, true);
            $schedules[] = ['id' => $item->id, 'enabled' => $item->enabled, 'version' => $item->version,
                'label' => self::label($item->options), 'scope' => $item->options['scope'], 'available' => $available,
                'latest' => $available ? $item->latest : null,
                'checked' => $item->last_run ? MarketTime::local($item->last_run)->format('H:i d/m/Y') : null,
                'options' => array_diff_key($item->options, ['scope' => true])];
        }

        return ['readers' => MamWatch::choices(), 'items' => $schedules, 'sections' => self::SECTIONS, 'timezone' => MarketTime::tz(), 'usage' => MamUsage::stats(),
            'stalls' => $stalls];
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['schedule' => $message]);
    }

    public static function due(MamSchedule $item): bool
    {
        $now = MarketTime::now();
        $options = $item->options;
        $at = $now->setTimeFromTimeString($options['time'].':00');

        return $item->enabled && $item->last_period !== $now->toDateString()
            && ($options['frequency'] === 'daily' || $options['weekday'] === $now->isoWeekday())
            && $now->gte($at) && $item->updated_at && $item->updated_at->lt($at);
    }

    public static function dispatch(MamSchedule $candidate): bool
    {
        if (! self::enabled() || ! self::due($candidate)) {
            return false;
        }

        $done = DB::transaction(function () use ($candidate) {
            $owner = User::query()->lockForUpdate()->find($candidate->user_id);
            if (! $owner || ! $owner->isOwner() || ! $owner->is_active || ! CrmAccess::canView($owner, 'reports_stall')) {
                return null;
            }
            $item = MamSchedule::query()->where('user_id', $owner->id)->lockForUpdate()->find($candidate->id);
            if (! $item || ! self::due($item)) {
                return null;
            }
            $options = $item->options;
            if ($options['stall_id'] && ! CrmAccess::scope(Stall::query(), $owner, 'id')->whereKey($options['stall_id'])->where('is_active', true)->exists()) {
                return null;
            }
            $now = MarketTime::now();
            $summary = app(MamDigest::class)->make($owner, $options, $now);
            $notify = $options['mode'] === 'digest' || count($summary['alerts']) > 0;
            $item->last_period = $now->toDateString();
            $item->last_run = $now->utc();
            $readers = $notify ? MamWatch::readers($options, false, true) : [];
            $item->latest = $summary + ['notified' => $notify, 'delivered' => array_keys($readers)];
            $item->save();
            if ($notify) {
                foreach ([$owner, ...$readers] as $reader) {
                    $reader->notify(new MarketNotification('mam.digest', 'Mầm · '.($options['mode'] === 'alerts' ? 'Có việc cần chú ý' : 'Bản tin mới'),
                        'Mở báo cáo trong CRM để xem chi tiết.', ['schedule_id' => $item->id]));
                }
            }

            return [$notify, $owner->id];
        });
        if ($done === null) {
            return false;
        }
        [$notify, $ownerId] = $done;
        if ($notify) {
            // Giao dịch và các khóa đã đóng trước khi chờ AI. Lời nhận định được gắn vào bản tin vừa lưu.
            MamDigestInsight::attach($candidate->id, $ownerId);
        }

        return $notify;
    }
}
