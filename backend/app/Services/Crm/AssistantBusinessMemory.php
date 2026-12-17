<?php

namespace App\Services\Crm;

use App\Models\BusinessMemory;
use App\Models\User;
use App\Support\VietText;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Quy tắc có kiểu xác định. Ghi chú là văn bản chỉ dùng để hiện lại, không phải lệnh cho AI. */
final class AssistantBusinessMemory
{
    public const LABELS = [
        'low_stock_days' => 'Hàng sắp hết khi còn dưới',
        'restock_days' => 'Nhập hàng mặc định đủ bán',
        'debt_limit' => 'Nợ cao khi vượt',
        'report_days' => 'Kỳ báo cáo mặc định',
        'default_stall' => 'Vựa mặc định',
        'note' => 'Ghi chú nghiệp vụ',
        'report' => 'Báo cáo đã lưu',
    ];

    /** Mốc "sắp hết hàng" khi chủ CRM chưa lưu quy tắc riêng, tính bằng số ngày còn đủ bán. */
    public const LOW_STOCK_DAYS = 2;

    private const NAMED = ['note', 'report'];

    /** @return array{rows:list<array<string,mixed>>,labels:array<string,string>} */
    public static function listing(User $user): array
    {
        AssistantTools::authorize($user, 'business_memory');
        $rows = [];
        foreach (BusinessMemory::query()->where('user_id', $user->id)->latest('id')->limit(100)->get() as $item) {
            $rows[] = self::view($item);
        }

        return ['rows' => $rows, 'labels' => self::LABELS];
    }

    /** @return array<string,mixed> */
    private static function view(BusinessMemory $item): array
    {
        return [
            'id' => $item->id, 'revision' => $item->revision, 'key' => $item->kind,
            'name' => $item->payload['name'], 'value' => $item->payload['value'],
            'label' => self::LABELS[$item->kind], 'description' => $item->payload['description'],
        ];
    }

    private static function fingerprint(string $kind, string $name): string
    {
        return hash_hmac('sha256', $kind.'|'.mb_strtolower(trim($name)), (string) config('app.key'));
    }

    /** @return array<string,mixed> */
    public static function profile(User $user): array
    {
        if (! AssistantAgentTools::enabled() || ! $user->isOwner()) {
            return [];
        }
        $profile = [];
        foreach (BusinessMemory::query()->where('user_id', $user->id)->whereNotIn('kind', self::NAMED)->get() as $item) {
            $profile[$item->kind] = $item->payload;
        }

        return $profile;
    }

    /**
     * @param  array<string,mixed>  $args
     * @return array{array<string,mixed>,list<string>}
     */
    public static function apply(User $user, string $tool, array $args): array
    {
        $profile = self::profile($user);
        $used = [];
        $new = ($args['mode'] ?? null) === 'new' && empty($args['use_page']);
        if ($new && ! isset($args['stall']) && isset($profile['default_stall'])) {
            $stall = $profile['default_stall'];
            $allowed = array_column(CrmAccess::stalls($user), null, 'id')[$stall['stall_id']] ?? null;
            if (! $allowed || ! $allowed['is_active'] || $allowed['code'] !== $stall['value']) {
                SalesReportQuestion::ask('Vựa mặc định đã thay đổi. Bạn chọn lại vựa hoặc sửa mục ghi nhớ nhé.');
            }
            $args['stall'] = $stall['value'];
            $used[] = $stall['description'];
        }
        if ($new && $tool === 'crm_analyze' && ! empty($args['metrics'])
            && ! array_diff($args['metrics'], ['stock_qty', 'debt_balance']) && ($args['compare'] ?? 'none') === 'none'
            && ! array_intersect(['period', 'from', 'to', 'days'], array_keys($args))
            && ! array_diff(array_column($args['conditions'] ?? [], 'field'), ['stock_qty', 'debt_balance'])
            && ! array_diff($args['use_rules'] ?? [], ['debt_limit']) && ! isset($args['target_days'])
            && in_array($args['sort'] ?? $args['metrics'][0], ['stock_qty', 'debt_balance'], true)) {
            $args['period'] = 'today';
        }
        if ($new && ! in_array($tool, ['current_stock', 'customer_debt'], true)
            && ($tool !== 'query_analytics' || (($args['dataset'] ?? '') === 'sales' && empty($args['all_dates'])))
            && ! array_intersect(['period', 'from', 'to', 'days'], array_keys($args)) && isset($profile['report_days'])) {
            $args += ['period' => 'last_days', 'days' => (int) $profile['report_days']['value']];
            $used[] = $profile['report_days']['description'];
        }
        $rules = $args['use_rules'] ?? [];
        unset($args['use_rules']);
        if ($tool === 'restock_draft' && ! isset($args['target_days'])) {
            $rules[] = 'restock_days';
        }
        foreach (array_unique($rules) as $key) {
            $rule = $profile[$key] ?? null;
            if (! $rule && $key === 'low_stock_days') {
                // Chưa lưu quy tắc thì dùng cùng mốc mặc định với phần điều tra, và nói rõ cho người dùng.
                $rule = ['value' => self::LOW_STOCK_DAYS, 'description' => 'Chưa lưu quy tắc hàng sắp hết, tạm lấy mốc còn dưới '.self::LOW_STOCK_DAYS.' ngày bán'];
            }
            if (! $rule && $key === 'restock_days' && $tool === 'crm_analyze') {
                // Bảng đọc vẫn cho biết hàng nào sắp hết. Lượng cần nhập thì chờ người dùng cho số ngày, không tự đặt.
                if (! isset($args['target_days'])) {
                    $args['metrics'] = array_values(array_diff($args['metrics'] ?? [], ['reorder_qty'])) ?: ['days_left'];
                    $args['conditions'] = array_values(array_filter($args['conditions'] ?? [], static fn ($item) => ($item['field'] ?? null) !== 'reorder_qty'));
                    if (($args['sort'] ?? null) === 'reorder_qty') {
                        unset($args['sort']);
                    }
                    $used[] = 'Chưa lưu số ngày nhập đủ nên chưa tính lượng cần nhập, bạn cho số ngày để mình tính';
                }

                continue;
            }
            if (! $rule) {
                SalesReportQuestion::ask('Mình chưa có quy tắc “'.self::LABELS[$key].'”. Bạn cho mình con số cụ thể nhé.');
            }
            if ($key === 'restock_days') {
                if (isset($args['target_days'])) {
                    continue;
                }
                $args['target_days'] = (int) $rule['value'];
            } else {
                $field = $key === 'low_stock_days' ? 'days_left' : 'debt_balance';
                if (in_array($field, array_column($args['conditions'] ?? [], 'field'), true)) {
                    continue;
                }
                if (count($args['conditions'] ?? []) >= 5) {
                    SalesReportQuestion::ask('Bạn chọn tối đa 5 điều kiện cho một bảng nhé.');
                }
                $args['conditions'][] = ['field' => $field, 'op' => $key === 'low_stock_days' ? 'lt' : 'gt', 'value' => (int) $rule['value']];
            }
            $used[] = $rule['description'];
        }

        return [$args, $used];
    }

    /**
     * @param  array<string,mixed>  $args
     * @return array<string,mixed>
     */
    public static function answer(User $user, array $args, AssistantConversation $conversation, AssistantAnalysis $analysis): array
    {
        AssistantTools::authorize($user, 'business_memory');
        $context = $conversation->reportContext($conversation->filters);
        $key = $args['key'] ?? null;
        $name = trim($args['name'] ?? '');
        $action = $args['action'];
        if ($action === 'recall') {
            $rows = self::listing($user)['rows'];
            if ($key || $name !== '') {
                $rows = array_values(array_filter($rows, static fn ($row) => (! $key || $key === $row['key'])
                    && ($name === '' || str_contains(VietText::fold($row['name'].' '.($row['key']==='note'?$row['value']:'')), VietText::fold($name)))));
            }

            return ['kind' => 'memory', 'items' => $rows, 'context' => $context];
        }
        if ($action === 'run') {
            $key = 'report';
        }
        if (! $key || (in_array($key, self::NAMED, true) && $name === '')) {
            SalesReportQuestion::ask('Bạn cho mình tên ngắn của ghi chú, báo cáo hoặc quy tắc cần nhớ nhé.');
        }
        if (! in_array($key, self::NAMED, true)) {
            $name = '';
        }
        $item = BusinessMemory::query()->where('user_id', $user->id)->where('fingerprint', self::fingerprint($key, $name))->first();
        if (! $item && $action !== 'remember') {
            SalesReportQuestion::ask('Mình chưa thấy mục đó. Bạn xem lại tên trong Công cụ → Trí nhớ nghiệp vụ nhé.');
        }
        if ($action === 'run') {
            return self::runReport($user, $item, $conversation, $analysis);
        }
        $draft = [
            'key' => $key, 'name' => $name, 'value' => $action === 'forget' ? '' : trim($args['value'] ?? ''),
            'id' => $item?->id, 'revision' => $item ? $item->revision : 0, 'remove' => $action === 'forget',
        ];
        if ($key === 'report' && ! $draft['remove']) {
            $draft['context'] = $context;
        }

        return ['kind' => 'memory', 'draft' => $draft, 'context' => $context];
    }

    /** @return array<string,mixed> */
    public static function runReport(User $user, BusinessMemory $item, AssistantConversation $conversation, AssistantAnalysis $analysis): array
    {
        AssistantTools::authorize($user, 'business_memory');
        abort_unless($item->user_id === $user->id && $item->kind === 'report', 403);
        $plan = AnalysisPlan::make($user, $item->payload['args'], []);
        if ($plan->query->stallId !== $item->payload['stall_id']) {
            SalesReportQuestion::ask('Vựa trong báo cáo đã thay đổi. Hãy lưu lại bộ lọc sau khi kiểm tra nhé.');
        }
        $result = $analysis->answer($user, $plan->args, $conversation);
        $result['applied'] = ['Báo cáo “'.$item->payload['name'].'”'];

        return $result;
    }

    /**
     * @param  array<string,mixed>  $values
     * @return array{array<string,mixed>,list<string>,array<mixed>}
     */
    public static function prepare(User $user, array $values, bool $lock): array
    {
        AssistantTools::authorize($user, 'business_memory');
        $v = Validator::make($values, [
            'key' => ['required', Rule::in(array_keys(self::LABELS))], 'name' => ['nullable', 'string', 'max:80'],
            'value' => ['nullable', 'string', 'max:500'], 'id' => ['nullable', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0'], 'remove' => ['required', 'boolean'],
            'context' => ['nullable', 'string', 'max:'.AssistantConversation::MAX_TOKEN_LENGTH],
        ])->validate();
        $key = $v['key'];
        $name = in_array($key, self::NAMED, true) ? trim($v['name'] ?? '') : '';
        if (in_array($key, self::NAMED, true) && $name === '') {
            self::invalid('Bạn đặt tên để tìm lại mục này nhé.');
        }
        $fingerprint = self::fingerprint($key, $name);
        $item = BusinessMemory::query()->where('user_id', $user->id)->where('fingerprint', $fingerprint)
            ->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (($item ? $item->id : 0) !== (int) ($v['id'] ?? 0) || ($item ? $item->revision : 0) !== (int) $v['revision'] || ($v['remove'] && ! $item)) {
            self::invalid('Mục ghi nhớ đã thay đổi hoặc trùng tên. Bạn mở lại danh sách và xem trước nhé.');
        }
        $data = ['kind' => $key, 'fingerprint' => $fingerprint, 'remove' => (bool) $v['remove'], 'id' => $item?->id, 'revision' => $item ? $item->revision : 0];
        $versions = [$item?->revision, $item?->id];
        if ($v['remove']) {
            return [$data, ['Quên mục này cho những lần sau', $item->payload['description']], $versions];
        }
        if (! $item && BusinessMemory::query()->where('user_id', $user->id)->count() >= 100) {
            self::invalid('Đã có 100 mục. Bạn quên bớt mục cũ trước khi thêm nhé.');
        }
        $value = trim($v['value'] ?? '');
        if (preg_match('/(?:\bsk-[A-Za-z0-9_-]{12,}|\b(?:api[_ -]?key|password|mật khẩu|khóa bí mật|bearer)\b)/iu', $name.' '.$value)) {
            self::invalid('Bạn bỏ thông tin bảo mật khỏi trí nhớ nhé.');
        }
        $payload = ['name' => $name, 'value' => $value];
        if ($key === 'report') {
            $context = AssistantConversation::resume($user, app(ReportAiSettings::class)->current(), $v['context'] ?? null);
            $args = $context->filters['analysis'] ?? AnalysisPlan::fromReport($user, $context->filters);
            if (! $args) {
                self::invalid('Bạn mở một báo cáo bán hàng hoặc phân tích trước khi lưu bộ lọc nhé.');
            }
            if (isset($context->filters['report_calendar'])) {
                $args = $context->filters['report_calendar'] + array_diff_key($args, array_flip(AnalysisPlan::CALENDAR));
            }
            $args['mode'] = 'new';
            $plan = AnalysisPlan::make($user, $args, []);
            // Một số model gửi cả ngày tuyệt đối và kỳ tương đối. Sau khi xác minh, chỉ giữ kỳ.
            if (($args['period'] ?? '') !== 'range') {
                unset($args['from'], $args['to']);
            }
            if (($args['period'] ?? '') !== 'last_days') {
                unset($args['days']);
            }
            $payload = ['name' => $name, 'value' => '', 'args' => $args, 'stall_id' => $plan->query->stallId];
            $description = self::describeReport($name, $plan);
        } elseif ($key === 'note') {
            if ($value === '') {
                self::invalid('Bạn điền nội dung ghi chú nghiệp vụ nhé.');
            }
            $description = $name.' · '.$value;
        } elseif ($key === 'default_stall') {
            $matches = array_values(array_filter(CrmAccess::stalls($user), fn ($s) => $s['is_active'] && VietText::fold($s['code']) === VietText::fold($value)));
            if (count($matches) !== 1) {
                self::invalid('Cần mã của đúng một vựa đang hoạt động.');
            }
            $payload['stall_id'] = $matches[0]['id'];
            $payload['value'] = $matches[0]['code'];
            $description = self::LABELS[$key].' '.$payload['value'];
        } else {
            $max = match ($key) {
                'debt_limit' => 999999999999, 'report_days' => 367, default => 90,
            };
            if (! preg_match('/^[1-9][0-9]{0,11}$/D', $value) || (int) $value > $max) {
                self::invalid("Bạn nhập số nguyên từ 1 đến $max nhé.");
            }
            $description = self::LABELS[$key].' '.number_format((int) $value, 0, ',', '.').($key === 'debt_limit' ? 'đ' : ' ngày');
        }
        $payload['description'] = $description;
        $summary = $item ? ['Nội dung cũ', $item->payload['description'], 'Bằng nội dung mới', $description] : ['Ghi nhớ cho những lần sau', $description];

        return [$data + ['payload' => $payload], $summary, $versions];
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array{message:string}
     */
    public static function save(User $user, array $data): array
    {
        AssistantTools::authorize($user, 'business_memory');
        $query = BusinessMemory::query()->where('user_id', $user->id);
        if ($data['remove']) {
            $query->whereKey($data['id'])->delete();

            return ['message' => 'Mình đã quên mục này. Chứng từ cũ vẫn giữ nguyên.'];
        }
        $query->updateOrCreate(['user_id' => $user->id, 'fingerprint' => $data['fingerprint']], [
            'kind' => $data['kind'], 'payload' => $data['payload'],
            'revision' => $data['revision'] + 1,
        ]);

        return ['message' => 'Mình đã ghi nhớ cho những lần sau.'];
    }

    private static function describeReport(string $name, AnalysisPlan $plan): string
    {
        $q = $plan->query;
        $a = $plan->args;
        $period = match ($a['period'] ?? '') {
            'today' => 'Hôm nay', 'yesterday' => 'Hôm qua', 'day_before_yesterday' => 'Hôm kia',
            'this_week' => 'Tuần này', 'last_week' => 'Tuần trước', 'this_month' => 'Tháng này', 'last_month' => 'Tháng trước',
            'last_days' => $plan->days.' ngày gần nhất',
            default => $q->from->format('d/m/Y').' – '.$q->to->format('d/m/Y').' (cố định)',
        };
        $compare = match ($a['compare'] ?? '') {
            'previous_period' => 'kỳ liền trước', 'last_week' => 'tuần trước', 'last_month' => 'tháng trước',
            'range' => $plan->compareFrom?->format('d/m/Y').' – '.$plan->compareTo?->format('d/m/Y'),
            default => '',
        };
        $parts = [$name, AnalysisPlan::GROUPS[$q->group], $q->scope, $q->slot?->label() ?? 'Tất cả ca',
            $period.($compare ? ' so với '.$compare : ''), implode(', ', array_map(fn ($m) => AnalysisPlan::LABELS[$m], $plan->columns))];
        foreach (['product' => 'Mặt hàng', 'unit' => 'Đơn vị', 'customer' => 'Khách'] as $key => $label) {
            if (isset($a[$key]) && $a[$key] !== 'all') {
                $parts[] = $label.' '.$a[$key];
            }
        }
        foreach ($a['conditions'] ?? [] as $condition) {
            $op = ['lt' => '<', 'lte' => '≤', 'eq' => '=', 'gte' => '≥', 'gt' => '>'][$condition['op']];
            $parts[] = AnalysisPlan::LABELS[$condition['field']].' '.$op.' '.str_replace('.', ',', (string) $condition['value']);
        }
        if (isset($a['target_days'])) {
            $parts[] = 'Nhập đủ '.$a['target_days'].' ngày';
        }
        if ($q->group !== 'summary' && ($q->group !== 'day' || $q->ranked || isset($a['sort']))) {
            $parts[] = AnalysisPlan::LABELS[$plan->sort].($q->ascending ? ' tăng dần' : ' giảm dần');
        }
        if ($q->limit) {
            $parts[] = 'Tối đa '.$q->limit.' dòng mỗi nhóm';
        }

        return implode(' · ', $parts);
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['memory' => $message]);
    }
}
