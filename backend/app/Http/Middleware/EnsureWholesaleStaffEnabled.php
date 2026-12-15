<?php

namespace App\Http\Middleware;

use App\Services\Crm\CrmAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trang Nhân viên thương lái chỉ mở khi chức năng này bật (MARKET_WHOLESALE_STAFF). Tắt thì trả 404
 * như trang không có, thanh bên và ô tìm chức năng cũng ẩn mục này.
 */
class EnsureWholesaleStaffEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(CrmAccess::staffEnabled(), 404);

        return $next($request);
    }
}
