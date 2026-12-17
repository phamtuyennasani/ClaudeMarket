<?php

namespace App\Http\Controllers\Crm;

use App\Http\Responses\MamStream;
use App\Models\BusinessMemory;
use App\Models\User;
use App\Services\Crm\Analytics\MamWorkbook;
use App\Services\Crm\Analytics\ReportPresentation;
use App\Services\Crm\AssistantActions;
use App\Services\Crm\AssistantAgentTools;
use App\Services\Crm\AssistantAnalysis;
use App\Services\Crm\AssistantBusinessMemory;
use App\Services\Crm\AssistantConversation;
use App\Services\Crm\AssistantDirectory;
use App\Services\Crm\AssistantHistory;
use App\Services\Crm\AssistantInsights;
use App\Services\Crm\AssistantKnowledge;
use App\Services\Crm\AssistantOperations;
use App\Services\Crm\AssistantReadSession;
use App\Services\Crm\AssistantReceiptMemory;
use App\Services\Crm\AssistantSchedule;
use App\Services\Crm\AssistantTools;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\MamControl;
use App\Services\Crm\MamMisses;
use App\Services\Crm\MamUsage;
use App\Services\Crm\MamWatch;
use App\Services\Crm\ReportAiSettings;
use App\Services\Crm\ReportAssistant;
use App\Services\ProductImage;
use App\Support\MarketTime;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportAssistantController extends CrmController
{
    public function __invoke(Request $request, ReportAssistant $assistant): JsonResponse|StreamedResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        $input = $request->validate([
            'question' => ['required_without:image', 'nullable', 'string', 'max:6000'],
            'context' => ['nullable', 'string', 'max:'.AssistantConversation::MAX_TOKEN_LENGTH],
            'thread' => ['nullable', 'uuid'],
            'page' => ['sometimes', 'array:dataset,id,stall_id,from,to,state,slot,unsupported'],
            'page.dataset' => ['required_with:page', 'in:customers,receipts,shifts,sales,stock'],
            'page.id' => ['sometimes', 'integer', 'min:1'],
            'page.stall_id' => ['sometimes', 'integer', 'min:1'],
            'page.slot' => ['sometimes', 'in:morning,night,full'],
            'page.state' => ['sometimes', 'in:open,closed,pending,confirmed,draft,waiting,received,short,completed,cancelled'],
            'page.from' => ['sometimes', 'date_format:Y-m-d'],
            'page.to' => ['sometimes', 'date_format:Y-m-d'],
            'page.unsupported' => ['sometimes', 'boolean'],
            'image' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192', 'dimensions:max_width=8000,max_height=8000'],
            'intent' => ['nullable', 'string', 'in:receipt_create'],
            'clarify' => ['sometimes', 'string', Rule::in(AssistantTools::RECEIPT_QUESTIONS), 'prohibits:image,context,intent'],
        ]);
        $user = $this->user($request);
        if (preg_match('/(?:\bsk-[A-Za-z0-9_-]{16,}|\b(?:api[_ -]?key|password|mật khẩu|khóa bí mật)\s*(?:[:=]|là\s+)\s*\S+|\bBearer\s+[A-Za-z0-9_.-]{12,})/iu', $input['question'] ?? '')) {
            throw ValidationException::withMessages(['question' => 'Có vẻ tin nhắn chứa thông tin bí mật. Bạn xóa phần đó và nhập trong ô bảo mật ở Công cụ nhé. Mình chưa gửi tin này cho AI.']);
        }
        if (isset($input['clarify'])) {
            return $this->result(MamUsage::measure(static fn () => $assistant->clarifyReceipt($user, $input['clarify'], $input['question']), $user->id));
        }
        $receipt = isset($input['image']) || isset($input['intent']);
        if ($receipt) {
            AssistantTools::authorize($user, 'receipt_create');
        }
        $image = isset($input['image']) ? $this->image($input['image']) : null;
        $brief = $request->header('X-Mam-Brief') === '1';
        $thread = $input['thread'] ?? null;
        $access = ! $receipt && AssistantHistory::enabled() && $request->header('X-Mam-History') === '1'
            ? AssistantHistory::start($user, $thread) : null;
        $answer = static function (?Closure $progress = null) use ($assistant, $user, $input, $image, $receipt, $brief, $access, $thread) {
            $question = $input['question'] ?? 'Lập phiếu nhập từ ảnh này.';
            $ask = static fn () => $assistant->answer(
                $user, $question, $input['context'] ?? null, $image, $receipt, $progress, $brief, $input['page'] ?? [],
            );
            // Nội dung dán để lập phiếu thường dài và có tên riêng, không đưa vào sổ câu chưa trả lời được.
            $result = MamUsage::measure($receipt ? $ask : static fn () => MamMisses::watch($question, $ask), $user->id);

            $result = ReportPresentation::attach($user, $result);

            return $access === null ? $result : AssistantHistory::append($user, $thread, $access, $question, $result);
        };

        return $request->header('X-Mam-Stream') === '1'
            ? MamStream::make($answer, $image !== null)
            : $this->result($answer());
    }

    public function excel(Request $request): Response
    {
        $ticket = $request->validate(['ticket' => ['required', 'string', 'max:1000000']])['ticket'];
        $sheet = ReportPresentation::verify($this->user($request), $ticket);

        return response(MamWorkbook::make($sheet), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="Mam-'.MarketTime::now()->format('Ymd-Hi').'.xlsx"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function control(Request $request): JsonResponse
    {
        return $this->result(MamControl::dashboard($this->user($request)));
    }

    public function rate(Request $request): JsonResponse
    {
        $v = $request->validate(['token' => 'required|string|max:4096', 'rating' => 'required|string|max:24']);

        return $this->result(MamControl::rate($this->user($request), $v['token'], $v['rating']));
    }

    public function reject(Request $request): JsonResponse
    {
        $v = $request->validate(['id' => 'required|integer|min:1', 'signature' => 'required|string|size:64', 'confirmed' => 'required|accepted']);
        abort_unless($v['confirmed'] === true, 422);

        return $this->result(MamControl::reject($this->user($request), (int) $v['id'], $v['signature']));
    }

    public function schedules(Request $request): JsonResponse
    {
        if ($request->filled('shared') && ! $this->user($request)->isOwner()) {
            $id = $request->integer('shared');

            return $this->result(AssistantReadSession::run($this->user($request), ['shared_digest'], static fn (User $actor) => MamWatch::shared($actor, $id)));
        }
        $dashboard = AssistantReadSession::run($this->user($request), ['schedules'], AssistantSchedule::dashboard(...));

        // Đọc cache bên ngoài giao dịch chỉ đọc vì cache DB có thể dọn khóa hết hạn.
        return $this->result($dashboard + ['running' => cache()->has(AssistantSchedule::HEARTBEAT)]);
    }

    public function library(Request $request): JsonResponse
    {
        return $this->result(AssistantReadSession::run($this->user($request), ['library'], AssistantKnowledge::library(...)));
    }

    public function history(Request $request): JsonResponse
    {
        return $this->result(AssistantHistory::listing($this->user($request)));
    }

    public function reopen(Request $request, string $id): JsonResponse
    {
        return $this->result(AssistantHistory::reopen($this->user($request), $id));
    }

    public function options(Request $request): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        $user = $this->user($request);
        $receipts = CrmAccess::canAct($user, 'receipts');

        return $this->result([
            'today' => MarketTime::today()->toDateString(),
            'products' => $receipts ? $this->productOptions() : [],
            'suppliers' => $receipts ? $this->supplierOptions() : [],
            'stalls' => array_values(array_filter(CrmAccess::stalls($user), fn (array $s): bool => $s['is_active'])),
            'cost' => CrmAccess::seesCost($user),
            'tools' => array_keys(array_filter(AssistantTools::ACTIONS, fn (string $feature): bool => CrmAccess::canAct($user, $feature))),
        ]);
    }

    public function menu(Request $request): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);

        $user = $this->user($request);

        return $this->result(['operations' => AssistantOperations::menu($user), 'reads' => AssistantDirectory::menu($user), 'dated' => AssistantInsights::DATED]);
    }

    public function businessMemories(Request $request): JsonResponse
    {
        $user = $this->user($request);
        AssistantTools::authorize($user, 'business_memory');

        return $this->result(AssistantReadSession::run($user, ['memory_list'], AssistantBusinessMemory::listing(...)));
    }

    public function savedReport(Request $request, AssistantAnalysis $analysis, ReportAiSettings $settings): JsonResponse
    {
        $user = $this->user($request);
        AssistantTools::authorize($user, 'business_memory');
        $data = $request->validate(['id' => ['required', 'integer'], 'revision' => ['required', 'integer']]);

        return $this->result(AssistantReadSession::run($user, ['saved_report'], function ($actor) use ($analysis, $settings, $data) {
            AssistantTools::authorize($actor, 'business_memory');
            $item = BusinessMemory::query()->where('user_id', $actor->id)->where('kind', 'report')
                ->where('revision', $data['revision'])->whereKey($data['id'])->first();
            if (! $item) {
                throw ValidationException::withMessages(['report' => 'Báo cáo đã thay đổi. Bạn mở lại danh sách nhé.']);
            }

            return AssistantBusinessMemory::runReport($actor, $item, AssistantConversation::resume($actor, $settings->current(), null), $analysis);
        }));
    }

    public function memories(Request $request): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        $user = $this->user($request);
        AssistantTools::authorize($user, 'receipt_create');
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);

        return $this->result(AssistantReceiptMemory::listing($user, $request->integer('page', 1)));
    }

    public function forget(Request $request): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        $user = $this->user($request);
        abort_unless($user->isOwner(), 403);
        AssistantTools::authorize($user, 'receipt_create');
        abort_unless($request->isJson() && $request->expectsJson(), 406);
        $data = $request->validate([
            'id' => ['required', 'integer'], 'revision' => ['required', 'integer'],
            'token' => ['required', 'string', 'max:16384'], 'confirmed' => ['required', 'accepted'],
        ], ['token.required' => 'Bạn tải lại danh sách và xem lại mục muốn quên nhé.']);
        abort_unless($data['confirmed'] === true && array_diff(array_keys($request->all()), array_keys($data)) === [], 422);
        AssistantReceiptMemory::forget($user, (int) $data['id'], (int) $data['revision'], $data['token']);

        return $this->result(['forgotten' => true]);
    }

    public function lookup(Request $request): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        $args = $request->validate([
            'resource' => ['required', 'string'],
            'query' => ['nullable', 'string', 'max:120'],
            'stall' => ['nullable', 'string', 'max:100'],
            'slot' => ['nullable', 'string', 'in:morning,night,full,all'],
            'period' => ['nullable', 'string', 'in:today,yesterday,day_before_yesterday,this_week,last_week,this_month,last_month,range,last_days'],
            'days' => ['nullable', 'integer', 'min:1', 'max:366'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (isset($args['days'])) {
            $args['days'] = (int) $args['days'];
        }

        $user = $this->user($request);
        $args = array_filter($args, fn ($v) => $v !== null);
        $conversation = AssistantAgentTools::copilot()
            ? AssistantConversation::resume($user, app(ReportAiSettings::class)->current(), null) : null;
        $lookup = fn ($actor) => $conversation
            ? AssistantDirectory::lookup($actor, $args, $conversation)
            : AssistantDirectory::answer($actor, 'crm_lookup', $args);
        $result = config('market.mam_v2') ? AssistantReadSession::run($user, ['crm_lookup'], $lookup) : $lookup($user);

        return $this->result($result);
    }

    public function form(Request $request): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        $data = $request->validate(['tool' => ['required', 'string'], 'query' => ['nullable', 'string', 'max:120'], 'stall' => ['nullable', 'string', 'max:100'], 'target' => ['nullable', 'string', 'max:40'], 'page' => ['nullable', 'integer', 'min:1', 'max:5000']]);

        $form = AssistantOperations::form($this->user($request), $data['tool'], $data['target'] ?? null, $data['query'] ?? '', $data['stall'] ?? '', page: (int) ($data['page'] ?? 1));
        unset($form['ids']);

        return $this->result($form);
    }

    public function review(Request $request, AssistantActions $actions): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        abort_unless($request->isJson() && $request->expectsJson(), 406);
        $input = $request->validate(['tool' => ['required', 'string'], 'nonce' => ['required', 'uuid'], 'values' => ['required', 'array']]);

        return $this->result($actions->review($this->user($request), $input['tool'], $input['values'], $input['nonce']));
    }

    public function confirm(Request $request, AssistantActions $actions): JsonResponse
    {
        abort_unless(config('market.report_assistant'), 404);
        abort_unless($request->isJson() && $request->expectsJson(), 406);
        $input = $request->validate(['token' => ['required', 'string', 'max:1000000'], 'confirmed' => ['required', 'accepted']]);
        abort_unless($input['confirmed'] === true && array_diff(array_keys($request->all()), ['token', 'confirmed']) === [], 422);

        return $this->result($actions->confirm($this->user($request), $input['token']));
    }

    /** Chỉ gửi ảnh đã bỏ siêu dữ liệu. Không lưu tệp gốc. */
    private function image(UploadedFile $file): string
    {
        $size = @getimagesize($file->getPathname());
        if (! $size || $size[0] * $size[1] > 20000000 || ! function_exists('imagecreatefromstring') || ! ($raw = $file->get()) || ! ($source = @imagecreatefromstring($raw))) {
            throw ValidationException::withMessages(['image' => 'Ảnh chưa đọc được. Dùng JPG, PNG hoặc WebP tối đa 20 megapixel.']);
        }
        $scale = min(1, 2400 / max($size[0], $size[1]));
        $w = max(1, (int) round($size[0] * $scale));
        $h = max(1, (int) round($size[1] * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, 0xFFFFFF);
        imagecopyresampled($out, $source, 0, 0, 0, 0, $w, $h, $size[0], $size[1]);
        unset($source, $raw);
        $out = ProductImage::upright($out, $file);
        ob_start();
        try {
            imagejpeg($out, null, 90);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $bytes) {
            throw ValidationException::withMessages(['image' => 'Chưa xử lý được ảnh. Bạn thử ảnh khác nhé.']);
        }

        return 'data:image/jpeg;base64,'.base64_encode($bytes);
    }

    /** @param array<string,mixed> $data */
    private function result(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
