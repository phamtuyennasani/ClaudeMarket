<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OfflineController;
use App\Http\Controllers\Api\V1\PaymentProofController;
use App\Http\Controllers\Api\V1\PeriodController;
use App\Http\Controllers\Api\V1\PushInstallationController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SaleController;
use App\Http\Controllers\Api\V1\SellController;
use App\Http\Controllers\Api\V1\ShiftController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Webhooks\SepayWebhookController;
use App\Http\Middleware\EnsureStallStaff;
use App\Http\Middleware\Idempotency;
use Illuminate\Support\Facades\Route;

/*
| API cho app của nhân viên vựa (điện thoại và tablet). Mọi đường dẫn bắt đầu bằng /api/v1.
| Vựa và ca lấy từ tài khoản trên máy chủ; app không gửi stall_id.
*/

// SePay báo giao dịch ngân hàng (tiền khách chuyển khoản theo mã QR). Xác thực bằng khóa tạo ở CRM.
// SePay gọi từ vài địa chỉ mạng cố định cho mọi giao dịch, nên không dùng giới hạn "api" (60 lệnh một
// phút cho địa chỉ chưa đăng nhập) mà có giới hạn riêng, xem AppServiceProvider.
Route::post('webhooks/sepay', SepayWebhookController::class)
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:sepay-webhook')
    ->name('api.webhooks.sepay');

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');

    Route::middleware(['auth:sanctum', EnsureStallStaff::class, Idempotency::class])->group(function () {
        // Tài khoản và máy
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('auth/remember', [AuthController::class, 'remember'])->name('auth.remember');
        Route::get('me', [MeController::class, 'show'])->name('me.show');
        Route::get('me/badges', [MeController::class, 'badges'])->name('me.badges');
        Route::put('me/password', [MeController::class, 'updatePassword'])->name('me.password');
        Route::delete('me/devices/{device}', [MeController::class, 'destroyDevice'])->whereNumber('device')->name('me.devices.destroy');
        Route::put('me/push-installations/{installation}', [PushInstallationController::class, 'update'])->name('me.push.update');
        Route::delete('me/push-installations/{installation}', [PushInstallationController::class, 'destroy'])->name('me.push.destroy');

        // Bán hàng
        Route::get('sell/products', [SellController::class, 'products'])->name('sell.products');
        Route::get('sell/products/{product}', [SellController::class, 'product'])->whereNumber('product')->name('sell.product');
        Route::get('products/{product}/image', [SellController::class, 'productImage'])->whereNumber('product')->name('products.image');
        Route::post('sales/quote', [SaleController::class, 'quote'])->name('sales.quote');
        Route::post('sales', [SaleController::class, 'store'])->name('sales.store');

        // Bản chụp sản phẩm, lô, khách sỉ để app bán và thu nợ khi mất mạng
        Route::get('offline/snapshot', [OfflineController::class, 'snapshot'])->middleware('throttle:heavy')->name('offline.snapshot');

        // Đơn và trả hàng
        Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
        Route::get('sales/{sale}', [SaleController::class, 'show'])->whereNumber('sale')->name('sales.show');
        Route::get('sales/{sale}/transfer', [SaleController::class, 'transfer'])->whereNumber('sale')->name('sales.transfer');
        Route::put('sales/{sale}', [SaleController::class, 'update'])->whereNumber('sale')->name('sales.update');
        Route::post('sales/{sale}/quote', [SaleController::class, 'quoteUpdate'])->whereNumber('sale')->name('sales.update.quote');
        Route::post('sales/{sale}/returns/quote', [SaleController::class, 'quoteReturn'])->whereNumber('sale')->name('sales.returns.quote');
        Route::post('sales/{sale}/returns', [SaleController::class, 'storeReturn'])->whereNumber('sale')->name('sales.returns.store');

        // Ảnh chứng minh thanh toán của đơn và lần thu nợ
        Route::post('sales/{sale}/proofs', [PaymentProofController::class, 'storeForSale'])->whereNumber('sale')->middleware('throttle:uploads')->name('sales.proofs.store');
        Route::post('collections/{collection}/proofs', [PaymentProofController::class, 'storeForCollection'])->whereNumber('collection')->middleware('throttle:uploads')->name('collections.proofs.store');
        Route::get('payment-proofs/{proof}', [PaymentProofController::class, 'show'])->whereNumber('proof')->name('payment-proofs.show');
        Route::delete('payment-proofs/{proof}', [PaymentProofController::class, 'destroy'])->whereNumber('proof')->name('payment-proofs.destroy');

        // Nhận hàng và giá cho lái
        Route::get('receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('receipts/{receipt}', [ReceiptController::class, 'show'])->whereNumber('receipt')->name('receipts.show');
        Route::post('receipts/{receipt}/receive', [ReceiptController::class, 'receive'])->whereNumber('receipt')->name('receipts.receive');
        Route::get('receipts/{receipt}/bao-prices', [ReceiptController::class, 'baoPrices'])->whereNumber('receipt')->name('receipts.bao-prices.show');
        Route::put('receipts/{receipt}/bao-prices', [ReceiptController::class, 'saveBaoPrices'])->whereNumber('receipt')->name('receipts.bao-prices.update');
        Route::post('receipts/{receipt}/lines/{line}/media', [ReceiptController::class, 'storeMedia'])->whereNumber(['receipt', 'line'])->middleware('throttle:uploads')->name('receipts.media.store');
        Route::get('receipt-media/{media}', [ReceiptController::class, 'showMedia'])->whereNumber('media')->name('receipt-media.show');
        Route::delete('receipt-media/{media}', [ReceiptController::class, 'destroyMedia'])->whereNumber('media')->name('receipt-media.destroy');

        // Tồn kho
        Route::get('stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('lots/{lot}', [StockController::class, 'show'])->whereNumber('lot')->name('lots.show');
        Route::put('lots/{lot}/default-price', [StockController::class, 'updateDefaultPrice'])->whereNumber('lot')->name('lots.default-price');
        Route::post('lots/{lot}/repack', [StockController::class, 'repack'])->whereNumber('lot')->name('lots.repack');

        // Khách sỉ và công nợ
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
        Route::post('customers/{customer}/image', [CustomerController::class, 'storeImage'])->whereNumber('customer')->middleware('throttle:uploads')->name('customers.image.store');
        Route::delete('customers/{customer}/image', [CustomerController::class, 'destroyImage'])->whereNumber('customer')->name('customers.image.destroy');
        Route::get('customers/{customer}/image', [CustomerController::class, 'image'])->whereNumber('customer')->name('customers.image');
        Route::patch('customers/{customer}', [CustomerController::class, 'update'])->whereNumber('customer')->name('customers.update');
        Route::post('customers/{customer}/collections', [CustomerController::class, 'storeCollection'])->whereNumber('customer')->name('collections.store');
        Route::get('collections/{collection}/transfer', [CustomerController::class, 'collectionTransfer'])->whereNumber('collection')->name('collections.transfer');
        Route::put('collections/{collection}', [CustomerController::class, 'updateCollection'])->whereNumber('collection')->name('collections.update');
        Route::post('collections/{collection}/reverse', [CustomerController::class, 'reverseCollection'])->whereNumber('collection')->name('collections.reverse');

        // Ca và chốt ca
        Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index');
        Route::get('shifts/current', [ShiftController::class, 'current'])->name('shifts.current');
        Route::get('shifts/current/count-sheet', [ShiftController::class, 'countSheet'])->name('shifts.count-sheet');
        Route::put('shifts/current/expense-draft', [ShiftController::class, 'saveExpenseDraft'])->name('shifts.expense-draft');
        Route::post('shifts/current/close', [ShiftController::class, 'close'])->name('shifts.close');

        // Báo cáo và thông báo
        Route::get('periods', [PeriodController::class, 'index'])->name('periods.index');
        Route::get('reports/summary', [ReportController::class, 'summary'])->middleware('throttle:heavy')->name('reports.summary');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifications/{notification}', [NotificationController::class, 'show'])->name('notifications.show');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    });
});
