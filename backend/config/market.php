<?php

return [

    // Múi giờ nghiệp vụ: ngày của ca, hạn giá cho lái và tuổi lô tính theo giờ này.
    'timezone' => env('MARKET_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    // Số ngày sau ngày nhận hàng mà vựa còn được về giá cho lái.
    'bao_price_due_days' => (int) env('MARKET_BAO_PRICE_DUE_DAYS', 2),

    // Lô tồn quá số ngày này thì bị đánh dấu tồn lâu.
    'aging_days' => (int) env('MARKET_AGING_DAYS', 2),

    // Phiên đăng nhập không tích "ghi nhớ" hết hạn sau số giờ này.
    'session_hours' => (int) env('MARKET_SESSION_HOURS', 16),

    // Phiên có tích "ghi nhớ" hoặc bật vân tay hết hạn sau số ngày này không dùng app; mỗi lần dùng thì lùi hạn.
    'remember_days' => (int) env('MARKET_REMEMBER_DAYS', 30),

    // Phiên của khách chưa đăng nhập CRM (bot, máy quét, người mở trang đăng nhập rồi bỏ đó) bị
    // lệnh market:prune-sessions xóa sau số phút này không dùng. Để 0 thì sống như phiên thường.
    'guest_session_minutes' => (int) env('MARKET_GUEST_SESSION_MINUTES', 30),

    // Nhân viên thương lái: tài khoản CRM có phân quyền theo chức năng, do thương lái tạo ở trang Nhân viên
    // thương lái. Chưa dùng nên mặc định tắt: ẩn trang đó, tài khoản loại này không đăng nhập CRM được (phiên
    // đang mở bị đăng xuất ở lần bấm kế tiếp) và không nhận thông báo. Bật lại bằng MARKET_WHOLESALE_STAFF=true;
    // tài khoản và bảng quyền cũ vẫn giữ nguyên.
    'wholesale_staff' => (bool) env('MARKET_WHOLESALE_STAFF', false),

    // Công tắc chung của chatbot Mầm. Tắt thì nút Mầm biến mất khỏi CRM, mọi đường dẫn của Mầm trả 404, mục
    // Trợ lý AI ở Cài đặt ẩn, lịch báo cáo và thẻ hiểu biết thôi chạy; dữ liệu đã có vẫn giữ nguyên. Các
    // công tắc MARKET_MAM_* bên dưới chỉ có tác dụng khi công tắc này bật. Tên cũ MARKET_REPORT_ASSISTANT
    // vẫn được đọc khi chưa đặt MARKET_CHATBOT. Không đặt cả hai thì chỉ bật ở máy phát triển (APP_ENV=local).
    'report_assistant' => (bool) env('MARKET_CHATBOT', env('MARKET_REPORT_ASSISTANT', env('APP_ENV') === 'local')),
    'mam_v2' => (bool) env('MARKET_MAM_V2', true),
    'mam_v4' => (bool) env('MARKET_MAM_V4', true),
    'mam_schedules' => (bool) env('MARKET_MAM_SCHEDULES', true),
    'mam_usage' => (bool) env('MARKET_MAM_USAGE', true),
    'mam_input_rate' => env('MAM_INPUT_VND_PER_MILLION'),
    'mam_output_rate' => env('MAM_OUTPUT_VND_PER_MILLION'),
    'mam_knowledge' => (bool) env('MARKET_MAM_KNOWLEDGE', true),
    'mam_history' => (bool) env('MARKET_MAM_HISTORY', true),
    'mam_v21' => (bool) env('MARKET_MAM_V21', true),
    'mam_stream' => (bool) env('MARKET_MAM_STREAM', true),
    'mam_brief' => (bool) env('MARKET_MAM_BRIEF', true),
    // AI trả sai tên công cụ hoặc tham số thì gọi lại đúng một lần kèm lý do, thay vì báo “chưa hiểu”.
    'mam_retry' => (bool) env('MARKET_MAM_RETRY', true),
    // Cho AI đọc bảng kết quả thật (tên, số liệu trong quyền người hỏi) rồi tra tiếp và tự viết câu trả lời.
    'mam_reason' => (bool) env('MARKET_MAM_REASON', true),
    // Sau khi CRM dựng bản tin định kỳ, AI đọc đúng bản tin đó và viết thêm vài câu nhận định. Một lượt gọi AI cho mỗi bản tin được gửi.
    'mam_digest_ai' => (bool) env('MARKET_MAM_DIGEST_AI', true),
    // Thẻ hiểu biết về mặt hàng, khách, nhà cung cấp do CRM tổng hợp mỗi đêm, và cách gọi Mầm đã học.
    // Vài thẻ liên quan nhất được kèm vào câu hỏi gửi AI. Chỉ chạy khi mam_reason bật.
    'mam_cards' => (bool) env('MARKET_MAM_CARDS', true),
    // Sổ tay của vựa: đoạn tài liệu nội bộ và ghi nhớ của chủ CRM liên quan tới câu hỏi được kèm cho AI, kể cả câu hỏi số liệu.
    'mam_handbook' => (bool) env('MARKET_MAM_HANDBOOK', true),
    // Câu hỏi mẫu: câu người dùng bấm "Hữu ích" được giữ cùng cách tra, chỉ dùng lại cho chính người đó.
    'mam_examples' => (bool) env('MARKET_MAM_EXAMPLES', true),
    // Tìm theo ngữ nghĩa. Để trống thì chỉ so tên và từ khóa. Điền tên mô hình embedding của dịch vụ AI đang kết nối.
    'mam_embed_model' => env('MAM_EMBED_MODEL', ''),
    // Độ giống nhau tối thiểu (0 đến 1) để coi một mục là liên quan. Tùy mô hình.
    'mam_embed_min' => (float) env('MAM_EMBED_MIN', 0.45),
    // Ghi lại câu Mầm chưa trả lời được: không gắn tài khoản, mã hóa, tự xóa sau 30 ngày.
    'mam_misses' => (bool) env('MARKET_MAM_MISSES', true),
    'mam_db_username' => env('MAM_DB_USERNAME'),
    'mam_db_password' => env('MAM_DB_PASSWORD'),

    // Mật khẩu của các tài khoản mẫu do MarketDemoSeeder tạo, chỉ dùng ở máy phát triển.
    'demo_password' => env('MARKET_DEMO_PASSWORD'),

    // Dung lượng video tối đa không đặt ở đây: thương lái đặt ở trang Cài đặt của CRM (video_max_mb).
    'media' => [
        'disk' => env('MARKET_MEDIA_DISK', 'local'),
        'image_max_kb' => 15 * 1024,
        // Số ảnh tối đa trên một dòng hàng của phiếu nhận, để ổ đĩa không bị lấp đầy.
        'max_images_per_line' => (int) env('MARKET_MAX_IMAGES_PER_LINE', 30),
        // Ảnh sản phẩm tải lên ở CRM (N03). Máy chủ thu nhỏ sau khi nhận nên ảnh lưu nhỏ hơn nhiều.
        'product_image_max_kb' => 5 * 1024,
        // Ảnh khách sỉ vựa tải lên ở app. App đã thu nhỏ trước khi gửi, máy chủ thu nhỏ thêm như ảnh sản phẩm.
        'customer_image_max_kb' => 5 * 1024,
        // Ảnh chứng từ của phiếu chi tải lên ở CRM, mỗi phiếu một ảnh. Máy chủ thu nhỏ còn cạnh dài 1600 điểm ảnh.
        'expense_image_max_kb' => 5 * 1024,
        // Ảnh chứng minh thanh toán vựa thêm ở app sau khi bán, thu nợ. Máy chủ thu nhỏ còn cạnh dài 1600 điểm ảnh và
        // giữ mãi để đối chiếu (thời gian lưu ảnh ở trang Cài đặt chỉ áp dụng cho ảnh, video nhận hàng).
        'payment_proof_max_kb' => 10 * 1024,
    ],

    // Bản APK app vựa để tải từ CRM (App\Support\AppRelease). Bỏ trống thì đọc ở public_html/downloads, nơi
    // GitHub Actions chép app-sap.apk và app-sap.json lên.
    'app_release' => [
        'dir' => env('MARKET_APP_RELEASE_DIR'),
    ],

    // Báo cáo dạng danh sách (lợi nhuận theo lô, hao hụt) tải tối đa số dòng này; vượt thì trang báo rõ là chưa đủ.
    'report_row_limit' => (int) env('MARKET_REPORT_ROW_LIMIT', 2000),

];
