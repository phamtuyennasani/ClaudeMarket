<?php

namespace App\Http\Responses;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Trình duyệt chỉ nhận tiến độ do CRM đặt tên và một kết quả đã kiểm quyền. */
final class MamStream
{
    private const LABELS = [
        'image' => 'đang đọc ảnh phiếu',
        'checking' => 'đang kiểm tra yêu cầu',
        'guide' => 'đang tìm hướng dẫn trong tài liệu',
        'skills' => 'đang đối chiếu quy tắc nghiệp vụ',
        'memory' => 'đang đối chiếu trí nhớ',
        'matching' => 'đang dò mặt hàng và nhà vườn',
        'draft' => 'đang soạn để bạn xem lại',
        'brief' => 'đang đọc số liệu và viết nhận xét',
        'reading' => 'đang tra dữ liệu CRM',
        'reason' => 'đang đọc kết quả và cân nhắc câu trả lời',
        'baseline' => 'đang so sánh hai kỳ',
        'inspect_stalls' => 'đang so sánh các vựa',
        'inspect_products' => 'đang xem từng mặt hàng',
        'inspect_stock' => 'đang đối chiếu tồn kho',
        'inspect_customers' => 'đang so sánh sức mua của khách',
        'inspect_debts' => 'đang kiểm tra công nợ',
        'inspect_days' => 'đang so sánh từng ngày',
        'inspect_shifts' => 'đang kiểm tra các ca bán',
        'inspect_expenses' => 'đang đối chiếu chi phí',
    ];

    /** @param  Closure(Closure):array<string,mixed>  $work */
    public static function make(Closure $work, bool $image): StreamedResponse
    {
        return response()->stream(static function () use ($work, $image) {
            $progress = static function (string $stage, ?int $step = null) {
                if (isset(self::LABELS[$stage])) {
                    self::send(['progress' => self::LABELS[$stage], 'step' => $step]);
                }
            };
            try {
                if ($image) {
                    $progress('image');
                }
                $answer = $work($progress);
                self::send(['status' => 200, 'answer' => $answer]);
            } catch (ValidationException $e) {
                self::send(['status' => 422, 'answer' => ['errors' => array_intersect_key($e->errors(), array_flip(['question', 'context', 'base_url', 'image']))]]);
            } catch (HttpResponseException $e) {
                $response = $e->getResponse();
                $message = $response instanceof JsonResponse ? $response->getData(true)['message'] ?? null : null;
                self::send(['status' => $response->getStatusCode(), 'answer' => ['message' => $message]]);
            } catch (HttpExceptionInterface $e) {
                self::send(['status' => $e->getStatusCode(), 'answer' => []]);
            } catch (Throwable $e) {
                // Không ghi ngoại lệ thô vì có thể chứa chuỗi yêu cầu gửi đến dịch vụ AI.
                logger()->error('mam.stream.failed', ['exception' => $e::class, 'file' => basename($e->getFile()), 'line' => $e->getLine()]);
                self::send(['status' => 503, 'answer' => ['message' => 'Mình chưa hoàn tất được yêu cầu. Bạn thử lại nhé.']]);
            }
        }, headers: [
            'Content-Type' => 'application/x-ndjson; charset=UTF-8',
            'Cache-Control' => 'private, no-store, no-transform',
            'X-Accel-Buffering' => 'no',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param  array<string,mixed>  $frame */
    private static function send(array $frame): void
    {
        echo json_encode($frame, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
        if (! app()->runningUnitTests() && ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }
}
