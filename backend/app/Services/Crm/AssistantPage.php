<?php

namespace App\Services\Crm;

use App\Models\Customer;
use App\Models\Receipt;
use App\Models\Shift;
use App\Models\User;
use App\Services\Crm\Analytics\DatasetRegistry;
use App\Services\MetricsService;
use App\Support\MarketTime;

/** Trình duyệt chỉ định trang. ID luôn được kiểm tra lại theo tài khoản, không gửi cho AI. */
final class AssistantPage
{
    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function resolve(User $user, array $input): array
    {
        $dataset = $input['dataset'] ?? '';
        abort_unless(isset(DatasetRegistry::available($user)[$dataset]), 403);
        if (isset($input['id'])) {
            $id = (int) $input['id'];
            $model = match ($dataset) {
                'customers' => Customer::class, 'receipts' => Receipt::class, 'shifts' => Shift::class,
                default => abort(422),
            };
            abort_unless(CrmAccess::scope($model::query(), $user)->whereKey($id)->exists(), 404);

            return compact('dataset', 'id');
        }

        $filters = array_intersect_key($input, array_flip(['state', 'slot', 'from', 'to']));
        if (isset($input['stall_id'])) {
            $stall = array_column(CrmAccess::stalls($user), 'code', 'id')[(int) $input['stall_id']] ?? null;
            abort_unless($stall !== null, 404);
            $filters['stall'] = $stall;
        }
        if (isset($input['from']) || isset($input['to'])) {
            $filters['period'] = 'range';
        }

        return ['dataset' => $dataset, 'filters' => $filters, 'unsupported' => ! empty($input['unsupported'])];
    }

    /** @param array<string,mixed> $page
     * @return array<string,mixed>
     */
    public static function describe(array $page): array
    {
        return ['dataset' => $page['dataset'], 'detail' => isset($page['id']),
            'active_filters' => array_keys($page['filters'] ?? []), 'unsupported' => $page['unsupported'] ?? false];
    }

    /** @param array<string,mixed> $page
     * @return array<string,mixed>
     */
    public static function record(User $user, array $page, AssistantConversation $conversation): array
    {
        if (! isset($page['id'],$page['dataset'])) {
            SalesReportQuestion::ask('Bạn mở trang chi tiết hoặc cho mình biết mã cần xem nhé.');
        }
        $dataset = $page['dataset'];
        abort_unless(CrmAccess::canView($user, $dataset), 403);
        $id = (int) $page['id'];
        $context = $conversation->reportContext(['record' => compact('dataset', 'id')]);
        if ($dataset === 'receipts') {
            return AssistantInsights::answer($user, 'receipt_detail', [], recordId: $id) + compact('context');
        }
        if ($dataset === 'customers') {
            $customer = CrmAccess::scope(Customer::query(), $user)->with('lastCollection')->findOrFail($id);
            $last = $customer->lastCollection;
            $summary = $customer->name.' hiện còn nợ '.number_format($customer->debt_balance, 0, ',', '.').' đ.';
            $summary .= $last ? ' Lần thu gần nhất '.MarketTime::local($last->created_at)->format('d/m/Y').' được '.number_format($last->amount, 0, ',', '.').' đ.' : ' Chưa có lần thu nợ nào còn hiệu lực.';

            return AssistantInsights::answer($user, 'customer_ledger', [], recordId: $id) + ['message' => $summary, 'context' => $context];
        }
        abort_unless($dataset === 'shifts', 404);
        $shift = CrmAccess::scope(Shift::query(), $user)->with('stall')->findOrFail($id);
        $data = app(MetricsService::class)->forShift($shift);
        $status = $shift->isOpen() ? 'Đang mở' : ($shift->isPendingConfirm() ? 'Chờ xác nhận' : 'Đã xác nhận');
        $title = $shift->label().' · '.$shift->stall->code.' · '.$status;

        return ['kind' => 'lookup', 'title' => $title, 'rows' => [
            ['Số đơn', (string) $data['orders_count']],
            ['Doanh thu', number_format($data['revenue'], 0, ',', '.').' đ'],
            ['Đã thu', number_format($data['collected'], 0, ',', '.').' đ'],
            ...($shift->isPendingConfirm() ? [['Chờ bàn giao', number_format($shift->dueAmount(), 0, ',', '.').' đ']] : []),
        ], 'open' => false, 'resource' => 'shifts', 'source' => route('crm.shifts.show',$shift,false), 'context' => $context];
    }
}
