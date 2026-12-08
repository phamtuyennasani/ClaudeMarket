<?php

namespace App\Http\Middleware;

use App\Exceptions\DomainException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chống ghi trùng khi app gửi lại lệnh vì mất phản hồi.
 *
 * App gửi kèm header Idempotency-Key cho mỗi lần bấm lưu. Gửi lại cùng mã thì
 * máy chủ trả đúng kết quả lần trước thay vì tạo thêm đơn hay lần thu mới.
 */
class Idempotency
{
    private const STALE_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');
        $user = $request->user();

        if (! is_string($key) || $key === '' || $user === null || $request->isMethodSafe()) {
            return $next($request);
        }

        if (strlen($key) > 100) {
            throw DomainException::invalid('Mã yêu cầu dài quá 100 ký tự.', 'IDEMPOTENCY_KEY_INVALID');
        }

        $hash = hash('sha256', $request->method().'|'.$request->path().'|'.json_encode($request->except([])));

        IdempotencyKey::query()
            ->where('user_id', $user->getAuthIdentifier())
            ->where('key', $key)
            ->whereNull('response_status')
            ->where('created_at', '<', now()->subSeconds(self::STALE_SECONDS))
            ->delete();

        try {
            $record = IdempotencyKey::create([
                'user_id' => $user->getAuthIdentifier(),
                'key' => $key,
                'method' => $request->method(),
                'path' => $request->path(),
                'request_hash' => $hash,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->replay($user->getAuthIdentifier(), $key, $hash);
        }

        $response = $next($request);

        if ($response->isSuccessful()) {
            $record->forceFill([
                'response_status' => $response->getStatusCode(),
                'response_body' => (string) $response->getContent(),
            ])->save();
        } else {
            // Lệnh bị từ chối thì không giữ mã, để app sửa rồi gửi lại được.
            $record->delete();
        }

        return $response;
    }

    private function replay(mixed $userId, string $key, string $hash): Response
    {
        $existing = IdempotencyKey::query()->where('user_id', $userId)->where('key', $key)->first();

        if ($existing === null || $existing->response_status === null) {
            throw DomainException::conflict('Lệnh này đang được xử lý, chờ một chút rồi thử lại.', 'REQUEST_IN_PROGRESS');
        }

        if ($existing->request_hash !== $hash) {
            throw DomainException::invalid('Mã yêu cầu này đã dùng cho một lệnh khác.', 'IDEMPOTENCY_KEY_REUSED');
        }

        return response((string) $existing->response_body, $existing->response_status)
            ->header('Content-Type', 'application/json')
            ->header('Idempotent-Replayed', 'true');
    }
}
