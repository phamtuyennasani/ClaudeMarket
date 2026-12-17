<?php

namespace App\Services\Crm;

use App\Models\MamConversation;
use App\Models\User;
use App\Support\MarketTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Chỉ lưu câu hỏi và lời đáp ngắn. Không lưu ảnh, biểu mẫu, bản duyệt, token hay bảng kết quả. */
final class AssistantHistory
{
    public const DAYS = 90;

    private const TURNS = 40;

    public static function enabled(): bool
    {
        return AssistantAgentTools::copilot() && config('market.mam_history');
    }

    public static function access(User $user): string
    {
        abort_unless(self::enabled(), 404);

        return self::fingerprint($user);
    }

    public static function fingerprint(User $user): string
    {
        abort_unless(CrmAccess::canView($user, 'reports_stall'), 403);
        $scope = CrmAccess::stallIds($user);
        if ($scope !== null) {
            sort($scope);
        }

        return hash_hmac('sha256', json_encode([
            $user->id, $user->role->value, CrmAccess::levels($user), CrmAccess::seesCost($user), $scope,
            app(ReportAiSettings::class)->current(),
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    /** @return Builder<MamConversation> */
    private static function visible(User $user, string $access): Builder
    {
        return MamConversation::query()->where('user_id', $user->id)->where('access_hash', $access)
            ->where('updated_at', '>=', now()->subDays(self::DAYS));
    }

    public static function start(User $user, ?string $id): string
    {
        $access = self::access($user);
        if ($id) {
            abort_unless(self::visible($user, $access)->whereKey($id)->exists(), 404);
        }

        return $access;
    }

    /**
     * @param  array<string,mixed>  $answer
     * @return array<string,mixed>
     */
    public static function append(User $user, ?string $id, string $access, string $question, array $answer): array
    {
        if (isset($answer['references']) || ! empty($answer['copyable']) || ! in_array($answer['kind'], ['chat', 'report', 'analysis', 'batch', 'lookup'], true)) {
            return $answer;
        }
        $actor = User::query()->findOrFail($user->id);
        abort_unless(hash_equals($access, self::access($actor)), 403);
        $state = AssistantConversation::resume($actor, app(ReportAiSettings::class)->current(), $answer['context']);
        $turn = [
            'question' => mb_substr($question, 0, 900),
            'message' => mb_substr(self::summary($answer), 0, 1200),
            'at' => MarketTime::now()->format('H:i d/m/Y'),
        ];
        try {
            $thread = DB::transaction(function () use ($actor, $id, $access, $state, $turn) {
                $thread = $id ? self::visible($actor, $access)->lockForUpdate()->whereKey($id)->firstOrFail() : new MamConversation;
                $turns = $thread->payload['turns'] ?? [];
                $turns[] = $turn;
                $thread->user_id = $actor->id;
                $thread->access_hash = $access;
                $thread->payload = [
                    'turns' => array_slice($turns, -self::TURNS),
                    'filters' => $state->filters,
                    'messages' => self::storedMessages($turns, $state->messages),
                ];
                $thread->save();

                return $thread->id;
            });
        } catch (Throwable $e) {
            logger()->notice('mam.history.skipped', ['type' => $e::class]);

            return $answer + ['history_error' => true];
        }

        return $answer + ['thread' => $thread];
    }

    /**
     * Chỉ phục hồi đoạn hội thoại đã lưu liên tục trong chính cuộc trò chuyện này.
     * Bỏ nội dung soạn để sao chép hoặc lượt chat riêng có thể còn trong token phiên.
     *
     * @param  list<array{question:string,message:string,at:string}>  $turns
     * @param  list<array{role:string,content:string}>  $messages
     * @return list<array{role:string,content:string}>
     */
    private static function storedMessages(array $turns, array $messages): array
    {
        $keep = 0;
        for ($i = count($messages) - 2,$j = count($turns) - 1; $i >= 0 && $j >= 0; $i -= 2, $j--) {
            // Lượt trả bảng số chỉ để lại ghi chú loại kết quả, nên so theo câu hỏi.
            $reply = $messages[$i + 1]['content'];
            if ($turns[$j]['question'] !== $messages[$i]['content']
                || (mb_substr($turns[$j]['message'], 0, 900) !== $reply && ! str_starts_with($reply, AssistantConversation::NOTE))) {
                break;
            }
            $keep += 2;
        }

        return $keep ? array_slice($messages, -$keep) : [];
    }

    /** @param array<string,mixed> $answer */
    private static function summary(array $answer): string
    {
        if (isset($answer['brief']['text'])) {
            return $answer['brief']['text'];
        }
        if ($answer['kind'] === 'batch') {
            return implode("\n", array_map(self::summary(...), $answer['results']));
        }
        $message = $answer['message'] ?? $answer['title'] ?? $answer['metric'] ?? 'Đã tra cứu CRM';
        if (($answer['resource'] ?? '') === 'query_analytics' && ! empty($answer['rows']) && $message === $answer['title']) {
            $message .= ' · '.implode(' · ', array_map(static fn ($r) => $r[0].' '.str_replace("\n", ', ', $r[1]), array_slice($answer['rows'], 0, 2)));
        }
        if (isset($answer['scope']) && $answer['scope'] !== '') {
            $scope = array_filter(explode(' · ', $answer['scope']), static fn ($part) => ! str_contains(mb_strtolower($message), mb_strtolower($part)));
            if ($scope) {
                $message .= "\n".implode(' · ', $scope);
            }
        }
        if ($answer['kind'] === 'lookup' && ! isset($answer['message'])) {
            $message .= ' · '.count($answer['rows']).' dòng hiển thị';
        }

        return $message;
    }

    /** @return array<string,mixed> */
    public static function listing(User $user): array
    {
        $items = self::visible($user, self::access($user))->latest('updated_at')->latest('id')->limit(50)->get();
        $rows = [];
        foreach ($items as $item) {
            $turns = $item->payload['turns'];
            $last = $turns[array_key_last($turns)];
            $rows[] = ['id' => $item->id, 'title' => mb_substr($turns[0]['question'], 0, 140),
                'preview' => mb_substr($last['message'], 0, 160), 'at' => $last['at'], 'count' => count($turns)];
        }

        return compact('rows');
    }

    /** @return array<string,mixed> */
    public static function reopen(User $user, string $id): array
    {
        $thread = self::visible($user, self::access($user))->whereKey($id)->firstOrFail();
        $data = $thread->payload;
        $conversation = AssistantConversation::resume($user, app(ReportAiSettings::class)->current(), null);

        return ['thread' => $id, 'turns' => $data['turns'], 'context' => $conversation->continued($data['filters'], $data['messages'])];
    }
}
