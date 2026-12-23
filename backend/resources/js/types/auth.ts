// Dữ liệu khung do HandleInertiaRequests chia sẻ cho mọi trang.

export type User = {
    id: number;
    name: string;
    phone: string | null;
    role: 'admin' | 'wholesale_staff';
    role_label: string;
    is_owner: boolean;
};

export type StallOption = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
};

/** Mức quyền của một chức năng: 0 không, 1 xem, 2 thao tác. */
export type AccessLevel = 0 | 1 | 2;

export type Auth = {
    user: User | null;
    can: Record<string, AccessLevel> | null;
    sees_cost: boolean;
    stalls: StallOption[] | null;
    /** Chức năng bật, tắt theo .env của máy chủ. */
    features: {
        wholesale_staff: boolean;
        assistant_name: string;
        report_assistant: boolean;
        mam_v2: boolean;
        mam_v21: boolean;
        mam_v3: boolean;
        mam_v4: boolean;
        mam_history: boolean;
        mam_knowledge: boolean;
        mam_schedules: boolean;
        mam_brief: boolean;
        report_ai_ready: boolean;
    };
};

export type Nav = {
    /** Số việc đang chờ theo nhóm; nhóm người dùng không được thấy thì không có khóa. */
    todo: Partial<
        Record<
            | 'waiting'
            | 'short'
            | 'over'
            | 'bao_overdue'
            | 'missing_cost'
            | 'unclosed_shifts'
            | 'unconfirmed_shifts',
            number
        >
    > | null;
    unread_notifications: number | null;
};

export type Flash = {
    success: string | null;
    error: string | null;
};

/** Bản APK app vựa đang có trên máy chủ (App\Support\AppRelease). */
export type AppRelease = {
    /** Tên phiên bản trong pubspec ("0.1.0"); null khi APK chép tay, không kèm tệp thông tin. */
    version: string | null;
    /** Số bản dựng, tăng theo mỗi lượt GitHub dựng. */
    build: number | null;
    commit: string | null;
    built_at: string | null;
    /** Dung lượng tệp, byte. */
    size: number;
    /** Đường dẫn tải APK trên chính máy chủ CRM. */
    url: string;
    /** Đổi mỗi khi có bản khác, để trình duyệt nhớ bản nào đã tải. */
    key: string;
};
