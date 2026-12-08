<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Lỗi nghiệp vụ trả về cho app kèm mã để app xử lý theo từng trường hợp.
 */
class DomainException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        string $message,
        public readonly string $errorCode = 'DOMAIN_ERROR',
        public readonly int $status = 422,
        public readonly array $meta = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function conflict(string $message, string $code, array $meta = []): self
    {
        return new self($message, $code, 409, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function invalid(string $message, string $code, array $meta = []): self
    {
        return new self($message, $code, 422, $meta);
    }

    public static function forbidden(string $message, string $code = 'FORBIDDEN'): self
    {
        return new self($message, $code, 403);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        // Trang CRM gửi form qua Inertia: quay lại trang kèm câu báo lỗi thay vì trả JSON.
        if ($request->hasHeader('X-Inertia') && ! $request->is('api/*')) {
            return back()->withErrors(['domain' => $this->getMessage()])->with('error', $this->getMessage());
        }

        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'meta' => $this->meta === [] ? null : $this->meta,
        ], fn ($v) => $v !== null), $this->status);
    }
}
