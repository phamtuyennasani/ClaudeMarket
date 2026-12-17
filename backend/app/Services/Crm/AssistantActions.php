<?php

namespace App\Services\Crm;

use App\Enums\UserRole;
use App\Models\IdempotencyKey;
use App\Models\Stall;
use App\Models\User;
use App\Services\CustomerService;
use App\Support\Qty;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Chỉ nút xác nhận trong CRM mới gửi mã của bản đã soát. Không có công cụ AI xác nhận. */
final class AssistantActions
{
    public function __construct(private ReceiptAdminService $receipts, private CustomerService $customers) {}

    /** @param array<string,mixed> $values
     * @return array<string,mixed>
     */
    public function review(User $user, string $tool, array $values, string $nonce): array
    {
        [$data,$summary,$versions] = $this->prepare($user, $tool, $values, false);
        $token = Crypt::encryptString(json_encode([
            'action' => $tool, 'actor' => $user->id, 'owner_review' => $user->isOwner(), 'nonce' => $nonce, 'expires' => now()->addMinutes(10)->timestamp,
            'values' => $values, 'digest' => self::digest([$data, $summary, $versions]),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        $review = ['summary' => $summary, 'token' => $token];
        if ($tool === 'receipt_create') {
            $review['draft_count'] = count($data['drafts']);
            $review['learning'] = array_column($data['learning'] ?? [], 'description');
        }

        if ($tool === 'mam_schedule' && ! empty($data['enabled'])) {
            $review['sample'] = AssistantReadSession::run($user, ['schedule_preview'],
                static fn (User $actor) => app(MamDigest::class)->make($actor, $data['options'], \App\Support\MarketTime::now()));
        }

        MamControl::register($user,$tool,$nonce,$token);
        return $review;
    }

    /** @return array<string,mixed> */
    public function confirm(User $user, #[\SensitiveParameter] string $token): array
    {
        try {
            $state = json_decode(Crypt::decryptString($token), true, 12, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            $state = null;
        }
        if (! is_array($state) || ($state['actor'] ?? null) !== $user->id || ! isset($state['action'],$state['nonce'],$state['digest'],$state['values']) || ($state['expires'] ?? 0) <= now()->timestamp) {
            self::invalid('Bản xem trước đã hết hạn hoặc không thuộc tài khoản này. Bạn xem lại giúp mình nhé.');
        }

        return DB::transaction(function () use ($user, $state, $token): array {
            $actor = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($actor->isOwner() && ($state['owner_review'] ?? false) === true, 403, 'Chủ CRM cần xem lại và xác nhận trên tài khoản của mình.');
            $tool = $state['action'];
            abort_unless(CrmAccess::canView($actor, 'reports_stall'), 403);
            AssistantTools::authorize($actor, $tool);
            MamControl::accept($actor,$state['nonce'],$token);
            $key = IdempotencyKey::query()->firstOrCreate(['user_id' => $actor->id, 'key' => 'assistant:'.$state['nonce']], [
                'method' => 'POST', 'path' => 'crm/assistant/'.$tool, 'request_hash' => $state['digest'],
            ]);
            if (! $key->wasRecentlyCreated) {
                self::invalid('Yêu cầu này đã được xử lý. Mình không ghi thêm lần nữa.');
            }
            [$data,$summary,$versions] = $this->prepare($actor, $tool, $state['values'], true);
            if (! hash_equals($state['digest'], self::digest([$data, $summary, $versions]))) {
                self::invalid('Dữ liệu hoặc người nhận đã thay đổi. Bạn kiểm tra lại bản xem trước nhé.');
            }
            if (in_array($tool, ['business_memory', 'mam_document', 'mam_schedule'], true)) {
                $result = match ($tool) {
                    'mam_schedule' => AssistantSchedule::save($actor, $data),
                    'mam_document' => AssistantKnowledge::save($actor, $data),
                    default => AssistantBusinessMemory::save($actor, $data),
                };
                $key->update(['response_status' => 200, 'response_body' => json_encode(['tool' => $tool], JSON_THROW_ON_ERROR)]);

                return $result;
            }
            if (isset(AssistantOperations::TASKS[$tool])) {
                $result = AssistantExecutor::execute($actor, $tool, $data);
                $key->update(['response_status' => 200, 'response_body' => json_encode(['tool' => $tool], JSON_THROW_ON_ERROR)]);

                return $result;
            }
            switch ($tool) {
                case 'product_create':
                    $model = CatalogWriter::createProduct($actor, $data);
                    $message = 'Đã thêm sản phẩm '.$model->name.'.';
                    $url = route('crm.catalog.products.index', ['q' => $model->name], false);
                    break;
                case 'supplier_create':
                    $model = CatalogWriter::createSupplier($actor, $data);
                    $message = 'Đã thêm nhà cung cấp '.$model->name.' ('.$model->code.').';
                    $url = route('crm.catalog.suppliers.index', ['q' => $model->code], false);
                    break;
                case 'customer_create':
                    $model = $this->customers->create(Stall::query()->findOrFail((int) $data['stall_id']), $actor, $data);
                    $message = 'Đã thêm khách '.$model->name.'.';
                    $url = route('crm.customers.show', $model, false);
                    break;
                case 'receipt_create':
                    $drafts = [];
                    foreach ($data['drafts'] as $lines) {
                        $receipt = $this->receipts->save($actor, null, [
                            'stall_id' => (int) $data['stall_id'], 'receipt_date' => $data['receipt_date'],
                            'lines' => $lines, 'note' => $data['note'] ?? null,
                        ], false);
                        $drafts[] = ['id' => $receipt->id, 'code' => $receipt->code, 'source' => route('crm.receipts.edit', $receipt, false)];
                    }
                    $message = count($drafts) === 1
                        ? 'Đã lưu nháp phiếu '.$drafts[0]['code'].'. Phiếu chưa gửi cho vựa.'
                        : 'Đã lưu '.count($drafts).' phiếu nháp. Chưa gửi phiếu nào cho vựa.';
                    if (! empty($data['learning'])) {
                        AssistantReceiptMemory::save($actor, $data['learning']);
                        $message .= ' Mầm đã cập nhật '.count($data['learning']).' mục ghi nhớ.';
                    }
                    $key->update(['response_status' => 200, 'response_body' => json_encode(['id' => $drafts[0]['id'], 'ids' => array_column($drafts, 'id'), 'tool' => $tool], JSON_THROW_ON_ERROR)]);

                    return ['message' => $message, 'drafts' => $drafts] + $drafts[0];
                case 'announcement_send':
                    $stalls = Stall::query()->whereKey($data['stall_ids'])->orderBy('code')->get();
                    $model = AnnouncementService::send($actor, $stalls, ['title' => $data['title'], 'body' => $data['body']]);
                    $message = 'Đã gửi thông báo đến '.$model->recipients_count.' nhân viên của '.$stalls->count().' vựa.';
                    $url = route('crm.notifications.index', ['tab' => 'sent'], false);
                    break;
                default: abort(403);
            }
            $key->update(['response_status' => 200, 'response_body' => json_encode(['id' => $model->id, 'tool' => $tool], JSON_THROW_ON_ERROR)]);

            return ['message' => $message, 'id' => $model->id, 'source' => $url];
        });
    }

    /** @param array<string,mixed> $values
     * @return array{array<string,mixed>,list<string>,array<mixed>}
     */
    private function prepare(User $user, string $tool, array $values, bool $lock): array
    {
        AssistantTools::authorize($user, $tool);
        if ($tool === 'mam_schedule') {
            return AssistantSchedule::prepare($user, $values, $lock);
        }
        if ($tool==='mam_document') {
            return AssistantKnowledge::prepare($user,$values,$lock);
        }
        if ($tool === 'business_memory') {
            return AssistantBusinessMemory::prepare($user, $values, $lock);
        }
        if (isset(AssistantOperations::TASKS[$tool])) {
            return AssistantOperations::prepare($user, $tool, $values, $lock);
        }
        $r = Request::create('/', 'POST', $values);
        if ($tool === 'product_create') {
            $data = CatalogWriter::productInput($r);
            $rows = [$data['name'].' · Đơn vị gốc '.$data['base_unit']];
            foreach ($data['packagings'] as $pack) {
                if ($pack['base_qty'] <= 0 || $pack['id'] !== null) {
                    self::invalid('Kiểm tra lại hệ số quy cách sản phẩm.');
                }
                $rows[] = $pack['label'].' · 1 '.$pack['unit_name'].' = '.self::quantity($pack['base_qty']).' '.$data['base_unit'];
            }
            if ($data['note'] !== null) {
                $rows[] = $data['note'];
            }

            return [$data, $rows, []];
        }
        if ($tool === 'supplier_create') {
            $data = CatalogWriter::supplierInput($r);

            return [$data, self::contact($data), []];
        }
        if ($tool === 'announcement_send') {
            $data = $r->validate([
                'title' => ['required', 'string', 'min:2', 'max:150'], 'body' => ['required', 'string', 'min:2', 'max:2000'],
                'stall_ids' => ['required', 'array', 'list', 'min:1', 'max:500'], 'stall_ids.*' => ['integer', 'distinct'],
            ]);
            $stalls = CrmAccess::scope(Stall::query(), $user, 'id')->whereKey($data['stall_ids'])->where('is_active', true)
                ->orderBy('code')->when($lock, fn ($query) => $query->lockForUpdate())->get();
            if ($stalls->count() !== count($data['stall_ids'])) {
                self::invalid('Chọn lại đúng vựa đang hoạt động trong phạm vi của bạn.');
            }
            $recipients = User::query()->where('role', UserRole::StallStaff)->where('is_active', true)->whereIn('stall_id', $stalls->modelKeys())
                ->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->pluck('id')->all();
            if (! $recipients) {
                self::invalid('Không có nhân viên đang hoạt động tại các vựa đã chọn.');
            }
            $data['stall_ids'] = $stalls->modelKeys();

            return [$data, [$data['title'], $data['body'], 'Gửi tới '.count($recipients).' nhân viên · '.$stalls->map(fn (Stall $s): string => $s->code.' '.$s->name)->implode(', ')], $recipients];
        }
        $r->validate(['stall_id' => ['required', 'integer']]);
        $stall = CrmAccess::scope(Stall::query(), $user, 'id')->where('is_active', true)->when($lock, fn ($query) => $query->lockForUpdate())->find($r->integer('stall_id'));
        if (! $stall) {
            self::invalid('Bạn chọn một vựa đang hoạt động mà mình có quyền thao tác nhé.');
        }
        $target = $stall->code.' · '.$stall->name;
        if ($tool === 'customer_create') {
            $customer = $this->customers->validate($r);
            unset($customer['is_active']);

            return [['stall_id' => $stall->id] + $customer, [$target, ...self::contact($customer)], []];
        }

        return AssistantReceiptPlan::prepare($user, $r, $target, $lock);
    }

    /** @param array<string,mixed> $data
     * @return list<string>
     */
    private static function contact(array $data): array
    {
        $rows = [$data['name']];
        foreach (['phone' => 'Điện thoại', 'address' => 'Địa chỉ', 'note' => 'Ghi chú'] as $field => $label) {
            if (isset($data[$field])) {
                $rows[] = $label.' · '.$data[$field];
            }
        }

        return $rows;
    }

    /** @param array<mixed> $data */
    private static function digest(array $data): string
    {
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private static function quantity(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / Qty::SCALE, 3, ',', '.'), '0'), ',');
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['draft' => $message]);
    }
}
