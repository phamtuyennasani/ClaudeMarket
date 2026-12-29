<?php

use App\Http\Controllers\Crm\AccountController;
use App\Http\Controllers\Crm\AdjustmentController;
use App\Http\Controllers\Crm\Catalog\ProductController;
use App\Http\Controllers\Crm\Catalog\StallController;
use App\Http\Controllers\Crm\Catalog\StallStaffController;
use App\Http\Controllers\Crm\Catalog\SupplierController;
use App\Http\Controllers\Crm\CustomerController;
use App\Http\Controllers\Crm\DashboardController;
use App\Http\Controllers\Crm\ExpenseVoucherController;
use App\Http\Controllers\Crm\OverviewController;
use App\Http\Controllers\Crm\PayableController;
use App\Http\Controllers\Crm\PaymentProofController;
use App\Http\Controllers\Crm\ReceiptController;
use App\Http\Controllers\Crm\ReceiptExpenseController;
use App\Http\Controllers\Crm\ReportAssistantController;
use App\Http\Controllers\Crm\ReportController;
use App\Http\Controllers\Crm\SaleController;
use App\Http\Controllers\Crm\ShiftController;
use App\Http\Controllers\Crm\StockController;
use App\Http\Controllers\Crm\System\ActivityController;
use App\Http\Controllers\Crm\System\BrowserPushController;
use App\Http\Controllers\Crm\System\NotificationController;
use App\Http\Controllers\Crm\System\SettingsController;
use App\Http\Controllers\Crm\System\TeamController;
use App\Http\Controllers\Crm\System\TourController;
use App\Http\Controllers\Crm\System\TransferController;
use App\Http\Controllers\PwaManifestController;
use Illuminate\Support\Facades\Route;

/*
| Trang web là CRM của thương lái. Đăng nhập và đăng xuất do Fortify đăng ký (/login, /logout).
| Mọi trang bên trong đều qua "auth" rồi "crm"; quyền theo chức năng gắn thêm bằng
| crm.can:<chức năng> (xem), crm.can:<chức năng>,act (thao tác) hoặc crm.can:owner.
| Phạm vi vựa và quyền giá vốn do controller và tầng dịch vụ kiểm trên từng chứng từ.
*/

// Tệp khai báo ứng dụng web: mở được cả khi chưa đăng nhập, để cài CRM thành ứng dụng từ trang đăng nhập.
Route::get('/manifest.webmanifest', PwaManifestController::class)->name('pwa.manifest');

Route::middleware(['auth', 'crm'])->name('crm.')->group(function () {
    // Tổng quan vựa (trang chủ, nhóm Tổng quan): ai dùng CRM cũng mở được, mỗi khối tự ẩn theo quyền.
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    // Tổng quan thương lái: cần quyền xem Lợi nhuận thương lái hoặc Phiếu nhập hàng (controller kiểm).
    Route::get('/overview/hub', [OverviewController::class, 'hub'])->name('overview.hub');
    // Tổng quan NCC: tiền hàng, đã trả, còn nợ nhà cung cấp; cần quyền Công nợ nhà cung cấp.
    Route::get('/overview/suppliers', [OverviewController::class, 'suppliers'])->middleware('crm.can:payables')->name('overview.suppliers');

    // Ảnh sản phẩm: danh mục dùng chung nên ai vào CRM cũng xem được.
    Route::get('/product-images/{product}', [ProductController::class, 'image'])->name('product-images.show');

    // Ảnh chứng minh thanh toán vựa thêm ở app. Quyền theo chứng từ (đơn bán hoặc lần thu nợ), controller kiểm.
    Route::get('/payment-proofs/{proof}', [PaymentProofController::class, 'show'])->whereNumber('proof')->name('payment-proofs.show');

    // Nhập hàng
    Route::middleware('crm.can:receipts')->group(function () {
        Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('/receipt-media/{media}', [ReceiptController::class, 'media'])->name('receipt-media.show');

        Route::middleware('crm.can:receipts,act')->group(function () {
            Route::get('/receipts/create', [ReceiptController::class, 'create'])->name('receipts.create');
            Route::post('/receipts', [ReceiptController::class, 'store'])->name('receipts.store');
            Route::get('/receipts/{receipt}/edit', [ReceiptController::class, 'edit'])->name('receipts.edit');
            Route::put('/receipts/{receipt}', [ReceiptController::class, 'update'])->name('receipts.update');
            Route::post('/receipts/{receipt}/cancel', [ReceiptController::class, 'cancel'])->name('receipts.cancel');
            Route::post('/receipts/{receipt}/receive', [ReceiptController::class, 'receive'])->name('receipts.receive');
            Route::post('/receipts/{receipt}/confirm-short', [ReceiptController::class, 'confirmShort'])->name('receipts.confirm-short');
            Route::post('/receipts/{receipt}/over-receipt', [ReceiptController::class, 'overReceipt'])->name('receipts.over-receipt');
            Route::post('/receipts/{receipt}/over-dismiss', [ReceiptController::class, 'dismissOver'])->name('receipts.over-dismiss');
            Route::put('/receipts/{receipt}/prices', [ReceiptController::class, 'prices'])->name('receipts.prices');
            Route::post('/receipts/{receipt}/complete', [ReceiptController::class, 'complete'])->name('receipts.complete');
            Route::delete('/receipts/{receipt}/lines/{line}', [ReceiptController::class, 'destroyLine'])->name('receipts.lines.destroy');
            // Chi phí phát sinh của phiếu: cần thêm quyền giá vốn, dịch vụ kiểm.
            Route::post('/receipts/{receipt}/expenses', [ReceiptExpenseController::class, 'store'])->name('receipts.expenses.store');
            Route::put('/receipts/{receipt}/expenses/{expense}', [ReceiptExpenseController::class, 'update'])->name('receipts.expenses.update');
            Route::delete('/receipts/{receipt}/expenses/{expense}', [ReceiptExpenseController::class, 'destroy'])->name('receipts.expenses.destroy');
        });

        // Xác nhận vựa đã trả tiền lấy hàng: chỉ thương lái, không cấp cho nhân viên thương lái.
        Route::middleware('crm.can:owner')->group(function () {
            Route::post('/receipts/{receipt}/stall-paid', [ReceiptController::class, 'markStallPaid'])->name('receipts.stall-paid');
            Route::delete('/receipts/{receipt}/stall-paid', [ReceiptController::class, 'unmarkStallPaid'])->name('receipts.stall-paid.destroy');
        });

        Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
    });

    // Kho
    Route::middleware('crm.can:stock')->group(function () {
        Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('/stock/closed', [StockController::class, 'closed'])->name('stock.closed');
        Route::put('/stock/lots/{lot}/default-price', [StockController::class, 'updateDefaultPrice'])
            ->middleware('crm.can:stock,act')->name('stock.default-price');
        // Phân lại hàng làm giảm tồn nên cần quyền Điều chỉnh tồn.
        Route::post('/stock/lots/{lot}/repack', [StockController::class, 'repack'])
            ->middleware('crm.can:adjustments,act')->name('stock.repack');
    });
    Route::get('/adjustments', [AdjustmentController::class, 'index'])->middleware('crm.can:adjustments')->name('adjustments.index');
    Route::post('/adjustments', [AdjustmentController::class, 'store'])->middleware('crm.can:adjustments,act')->name('adjustments.store');

    // Hoạt động của vựa. Đơn bán và khách trả hàng: nhân viên thương lái chỉ xem.
    Route::middleware('crm.can:sales')->group(function () {
        Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
        Route::get('/returns', [SaleController::class, 'returns'])->name('returns.index');

        // Sửa đơn (ca còn mở) và ghi khách trả hàng (mọi ca): chỉ thương lái. Hai lệnh quote tính thử, không ghi gì.
        Route::middleware('crm.can:owner')->group(function () {
            Route::get('/sales/{sale}/lots', [SaleController::class, 'lots'])->whereNumber('sale')->name('sales.lots');
            Route::post('/sales/{sale}/quote', [SaleController::class, 'quoteUpdate'])->whereNumber('sale')->name('sales.quote');
            Route::put('/sales/{sale}', [SaleController::class, 'update'])->whereNumber('sale')->name('sales.update');
            Route::post('/sales/{sale}/returns/quote', [SaleController::class, 'quoteReturn'])->whereNumber('sale')->name('sales.returns.quote');
            Route::post('/sales/{sale}/returns', [SaleController::class, 'storeReturn'])->whereNumber('sale')->name('sales.returns.store');
        });
    });
    Route::middleware('crm.can:shifts')->group(function () {
        Route::get('/shifts', [ShiftController::class, 'index'])->name('shifts.index');
        Route::get('/shifts/{shift}', [ShiftController::class, 'show'])->name('shifts.show');
        Route::post('/shifts/{shift}/close', [ShiftController::class, 'close'])->middleware('crm.can:shifts,act')->name('shifts.close');
        Route::post('/shifts/{shift}/confirm', [ShiftController::class, 'confirm'])->middleware('crm.can:shifts,act')->name('shifts.confirm');
    });

    // Công nợ
    Route::middleware('crm.can:customers')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/customer-images/{customer}', [CustomerController::class, 'image'])->name('customer-images.show');
        Route::post('/customers', [CustomerController::class, 'store'])->middleware('crm.can:customers,act')->name('customers.store');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->middleware('crm.can:customers,act')->name('customers.update');

        // Thu nợ, điều chỉnh sổ nợ và đảo lần thu: chỉ thương lái, không cấp cho nhân viên thương lái.
        Route::middleware('crm.can:owner')->group(function () {
            Route::post('/customers/{customer}/collections', [CustomerController::class, 'collect'])->name('customers.collect');
            Route::post('/customers/{customer}/adjustments', [CustomerController::class, 'adjust'])->name('customers.adjust');
            Route::post('/collections/{collection}/reverse', [CustomerController::class, 'reverse'])->name('collections.reverse');
        });
    });
    Route::middleware('crm.can:payables')->group(function () {
        Route::get('/payables', [PayableController::class, 'index'])->name('payables.index');
        Route::post('/payables/pay', [PayableController::class, 'pay'])->middleware('crm.can:payables,act')->name('payables.pay');
        Route::post('/payables/{payment}/unmark', [PayableController::class, 'unmark'])->middleware('crm.can:payables,act')->name('payables.unmark');
    });
    // Phiếu chi: các khoản thương lái đã chi. Sửa kèm ảnh gửi bằng POST có _method=put như ảnh sản phẩm.
    Route::middleware('crm.can:expenses')->group(function () {
        Route::get('/expenses', [ExpenseVoucherController::class, 'index'])->name('expenses.index');
        Route::get('/expense-images/{image}', [ExpenseVoucherController::class, 'image'])->whereNumber('image')->name('expense-images.show');
        Route::middleware('crm.can:expenses,act')->group(function () {
            Route::post('/expenses', [ExpenseVoucherController::class, 'store'])->name('expenses.store');
            Route::post('/expense-kinds', [ExpenseVoucherController::class, 'storeKind'])->name('expense-kinds.store');
            Route::put('/expenses/{voucher}', [ExpenseVoucherController::class, 'update'])->whereNumber('voucher')->name('expenses.update');
            Route::delete('/expenses/{voucher}', [ExpenseVoucherController::class, 'destroy'])->whereNumber('voucher')->name('expenses.destroy');
        });
    });

    // Báo cáo. Mỗi trang quét nhiều bảng nên có giới hạn riêng, chặt hơn mức chung của CRM.
    Route::prefix('reports')->name('reports.')->middleware('throttle:heavy')->group(function () {
        Route::get('/hub-profit', [ReportController::class, 'hubProfit'])->middleware('crm.can:reports_hub')->name('hub-profit');
        Route::middleware('crm.can:reports_stall')->group(function () {
            // Chatbot Mầm: tắt bằng MARKET_CHATBOT=false thì mọi đường dẫn dưới đây trả 404 (config/market.php).
            Route::middleware('crm.chatbot')->group(function () {
                Route::post('/ask', ReportAssistantController::class)->name('ask');
                Route::get('/assistant/control', [ReportAssistantController::class, 'control'])->name('assistant.control');
                Route::post('/assistant/rate', [ReportAssistantController::class, 'rate'])->name('assistant.rate');
                Route::post('/assistant/reject', [ReportAssistantController::class, 'reject'])->name('assistant.reject');
                Route::get('/assistant/schedules', [ReportAssistantController::class, 'schedules'])->name('assistant.schedules');
                Route::get('/assistant/library', [ReportAssistantController::class, 'library'])->name('assistant.library');
                Route::post('/assistant/excel', [ReportAssistantController::class, 'excel'])->name('assistant.excel');
                Route::get('/assistant/history', [ReportAssistantController::class, 'history'])->name('assistant.history');
                Route::get('/assistant/history/{id}', [ReportAssistantController::class, 'reopen'])->whereUuid('id')->name('assistant.reopen');
                Route::get('/assistant/options', [ReportAssistantController::class, 'options'])->name('assistant.options');
                Route::get('/assistant/menu', [ReportAssistantController::class, 'menu'])->name('assistant.menu');
                Route::get('/assistant/memories', [ReportAssistantController::class, 'memories'])->name('assistant.memories');
                Route::get('/assistant/business-memories', [ReportAssistantController::class, 'businessMemories'])->name('assistant.business-memories');
                Route::post('/assistant/business-memories/run', [ReportAssistantController::class, 'savedReport'])->name('assistant.saved-report');
                Route::post('/assistant/forget', [ReportAssistantController::class, 'forget'])->name('assistant.forget');
                Route::post('/assistant/lookup', [ReportAssistantController::class, 'lookup'])->name('assistant.lookup');
                Route::post('/assistant/form', [ReportAssistantController::class, 'form'])->name('assistant.form');
                Route::post('/assistant/review', [ReportAssistantController::class, 'review'])->name('assistant.review');
                Route::post('/assistant/confirm', [ReportAssistantController::class, 'confirm'])->middleware('throttle:10,1')->name('assistant.confirm');
            });
            Route::get('/stall-revenue', [ReportController::class, 'stallRevenue'])->name('stall-revenue');
            Route::get('/lot-profit', [ReportController::class, 'lotProfit'])->name('lot-profit');
            Route::get('/shrinkage', [ReportController::class, 'shrinkage'])->name('shrinkage');
        });
    });

    // Danh mục
    Route::prefix('catalog')->name('catalog.')->group(function () {
        Route::middleware('crm.can:cat_stalls')->group(function () {
            Route::get('/stalls', [StallController::class, 'index'])->name('stalls.index');
            Route::middleware('crm.can:cat_stalls,act')->group(function () {
                Route::post('/stalls', [StallController::class, 'store'])->name('stalls.store');
                Route::put('/stalls/{stall}', [StallController::class, 'update'])->name('stalls.update');
                Route::post('/stalls/{stall}/stop', [StallController::class, 'stop'])->name('stalls.stop');
                Route::post('/stalls/{stall}/reopen', [StallController::class, 'reopen'])->name('stalls.reopen');
            });
        });

        Route::middleware('crm.can:cat_staff')->group(function () {
            Route::get('/staff', [StallStaffController::class, 'index'])->name('staff.index');
            Route::middleware('crm.can:cat_staff,act')->group(function () {
                Route::post('/staff', [StallStaffController::class, 'store'])->name('staff.store');
                Route::put('/staff/{staff}', [StallStaffController::class, 'update'])->name('staff.update');
                Route::post('/staff/{staff}/password', [StallStaffController::class, 'password'])->name('staff.password');
                Route::post('/staff/{staff}/lock', [StallStaffController::class, 'lock'])->name('staff.lock');
                Route::post('/staff/{staff}/unlock', [StallStaffController::class, 'unlock'])->name('staff.unlock');
            });
        });

        Route::middleware('crm.can:cat_products')->group(function () {
            Route::get('/products', [ProductController::class, 'index'])->name('products.index');
            Route::middleware('crm.can:cat_products,act')->group(function () {
                Route::post('/products', [ProductController::class, 'store'])->name('products.store');
                Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
                Route::post('/products/{product}/stop', [ProductController::class, 'stop'])->name('products.stop');
                Route::post('/products/{product}/reopen', [ProductController::class, 'reopen'])->name('products.reopen');
                Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
            });
        });

        Route::middleware('crm.can:cat_suppliers')->group(function () {
            Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
            Route::middleware('crm.can:cat_suppliers,act')->group(function () {
                Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
                Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
                Route::post('/suppliers/{supplier}/stop', [SupplierController::class, 'stop'])->name('suppliers.stop');
                Route::post('/suppliers/{supplier}/reopen', [SupplierController::class, 'reopen'])->name('suppliers.reopen');
            });
        });
    });

    // Hệ thống. Hộp thư thông báo của chính mình thì không cần quyền riêng.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/recent', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    // Bấm vào thông báo đẩy của trình duyệt: đánh dấu đã đọc rồi chuyển tới chứng từ.
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    // Trình duyệt đăng ký, gỡ đăng ký nhận thông báo đẩy (nút ở chuông trên thanh trên).
    Route::put('/push-installations/{installation}', [BrowserPushController::class, 'update'])
        ->middleware('throttle:30,1')->name('push-installations.update');
    Route::delete('/push-installations/{installation}', [BrowserPushController::class, 'destroy'])
        ->middleware('throttle:30,1')->name('push-installations.destroy');
    // Thông báo gửi hàng loạt tới nhân viên các vựa: giới hạn để một tài khoản không dội thông báo liên tục.
    Route::post('/announcements', [NotificationController::class, 'announce'])
        ->middleware(['crm.can:notifications,act', 'throttle:10,1'])->name('announcements.store');

    Route::get('/activity', [ActivityController::class, 'index'])->middleware('crm.can:activity')->name('activity.index');

    // Tài khoản của tôi: ai dùng CRM cũng tự sửa thông tin và đổi mật khẩu của mình.
    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    // Hai lệnh dưới đều kiểm mật khẩu hiện tại và số điện thoại: giới hạn để phiên bị chiếm không dò được.
    Route::put('/account', [AccountController::class, 'update'])->middleware('throttle:20,1')->name('account.update');
    Route::put('/account/password', [AccountController::class, 'password'])->middleware('throttle:10,1')->name('account.password');
    // Kiểm số điện thoại lúc đang gõ; giới hạn số lần để không dò được danh sách số đang dùng.
    Route::post('/account/phone-check', [AccountController::class, 'checkPhone'])->middleware('throttle:30,1')->name('account.phone-check');

    // Hướng dẫn từng bước: ghi hướng dẫn đã xem, bật hoặc tắt tự mở ở trang mới (components/crm/shell/TourHost.vue).
    Route::post('/tours/seen', [TourController::class, 'seen'])->middleware('throttle:60,1')->name('tours.seen');
    Route::put('/tours/auto', [TourController::class, 'auto'])->middleware('throttle:30,1')->name('tours.auto');

    Route::middleware('crm.can:owner')->group(function () {
        Route::get('/settings', [SettingsController::class, 'show'])->name('settings.show');
        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/ai', [SettingsController::class, 'ai'])->middleware('throttle:10,1')->name('settings.ai');
        Route::delete('/settings/ai', [SettingsController::class, 'disconnectAi'])->name('settings.ai.disconnect');

        // Chuyển khoản: thiết lập webhook SePay và nhật ký tiền ngân hàng báo về.
        Route::get('/transfers', [TransferController::class, 'index'])->name('transfers.index');
        Route::post('/transfers/key', [TransferController::class, 'generateKey'])->middleware('throttle:10,1')->name('transfers.key');
        Route::delete('/transfers/key', [TransferController::class, 'disable'])->name('transfers.key.destroy');

        // Nhân viên thương lái: chỉ mở khi MARKET_WHOLESALE_STAFF bật, tắt thì 404 (config/market.php).
        Route::middleware('crm.staff')->group(function () {
            Route::get('/team', [TeamController::class, 'index'])->name('team.index');
            Route::post('/team', [TeamController::class, 'store'])->name('team.store');
            Route::put('/team/{member}', [TeamController::class, 'update'])->name('team.update');
            Route::post('/team/{member}/password', [TeamController::class, 'password'])->name('team.password');
            Route::post('/team/{member}/lock', [TeamController::class, 'lock'])->name('team.lock');
            Route::post('/team/{member}/unlock', [TeamController::class, 'unlock'])->name('team.unlock');
            Route::get('/team/{member}/permissions', [TeamController::class, 'permissions'])->name('team.permissions.edit');
            Route::put('/team/{member}/permissions', [TeamController::class, 'updatePermissions'])->name('team.permissions.update');
        });
    });
});
