import {
    IconAlert,
    IconBell,
    IconBuilding,
    IconChart,
    IconClock,
    IconCog,
    IconDashboard,
    IconHistory,
    IconLayers,
    IconPackage,
    IconReceipt,
    IconSend,
    IconShield,
    IconSliders,
    IconStore,
    IconTag,
    IconTrending,
    IconTruck,
    IconUndo,
    IconUser,
    IconUsers,
    IconWallet,
} from '@/lib/icons';
import type { CrmIcon } from '@/lib/icons';
import type { Auth, Nav } from '@/types';

// Danh mục chức năng của CRM: thanh bên, ô tìm chức năng (Ctrl K), menu Tạo mới và phím tắt cùng đọc từ đây.
//
// Phím tắt (lib/shortcuts.ts): G rồi phím của trang để mở trang; Ctrl + chữ (⌘ + chữ trên máy Mac) để tạo mới.
// Phím trong một nhóm không được trùng nhau.

export type NavEntry = {
    title: string;
    href: string;
    icon: CrmIcon;
    /** Dòng mô tả trong ô tìm chức năng. */
    hint: string;
    /**
     * Khóa quyền cần có mức xem; "owner" là chỉ chủ đầu mối; "team" là trang Nhân viên đầu mối (chỉ chủ đầu mối,
     * và chỉ khi máy chủ bật MARKET_WHOLESALE_STAFF); bỏ trống là ai cũng mở được.
     */
    feature?: string;
    /** Các nhóm việc đang chờ cộng lại thành số bên phải mục. */
    badge?: (keyof NonNullable<Nav['todo']>)[];
    /** Từ khóa tìm thêm ngoài tên. */
    keywords?: string;
    /** Phím bấm sau G để mở trang này: một chữ thường. */
    shortcut: string;
};

export type NavGroup = {
    title: string | null;
    items: NavEntry[];
};

export const NAV: NavGroup[] = [
    {
        title: null,
        items: [
            {
                title: 'Tổng quan',
                href: '/',
                shortcut: 't',
                icon: IconDashboard,
                hint: 'Số liệu trong kỳ và việc cần xử lý',
            },
        ],
    },
    {
        title: 'Nhập hàng',
        items: [
            {
                title: 'Phiếu nhập hàng',
                href: '/receipts',
                shortcut: 'p',
                icon: IconTruck,
                hint: 'Nhập hàng · Lập phiếu, nhận hàng, nhập giá',
                feature: 'receipts',
                badge: ['waiting', 'short', 'bao_overdue', 'missing_cost'],
                keywords: 'nhap hang phieu',
            },
        ],
    },
    {
        title: 'Kho',
        items: [
            {
                title: 'Tồn kho',
                href: '/stock',
                shortcut: 'k',
                icon: IconPackage,
                hint: 'Kho · Tồn theo sạp và theo lô',
                feature: 'stock',
            },
            {
                title: 'Điều chỉnh tồn',
                href: '/adjustments',
                shortcut: 'd',
                icon: IconSliders,
                hint: 'Kho · Sửa số tồn trên sổ',
                feature: 'adjustments',
            },
        ],
    },
    {
        title: 'Hoạt động của sạp',
        items: [
            {
                title: 'Đơn bán',
                href: '/sales',
                shortcut: 'b',
                icon: IconReceipt,
                hint: 'Hoạt động của sạp · Đơn bán của các sạp',
                feature: 'sales',
            },
            {
                title: 'Khách trả hàng',
                href: '/returns',
                shortcut: 'r',
                icon: IconUndo,
                hint: 'Hoạt động của sạp · Các lần khách trả hàng',
                feature: 'sales',
            },
            {
                title: 'Ca và chốt ca',
                href: '/shifts',
                shortcut: 'c',
                icon: IconClock,
                hint: 'Hoạt động của sạp · Ca theo ngày, chốt ca thay, xác nhận ca',
                feature: 'shifts',
                badge: ['unclosed_shifts', 'unconfirmed_shifts'],
            },
        ],
    },
    {
        title: 'Công nợ',
        items: [
            {
                title: 'Khách của sạp',
                href: '/customers',
                shortcut: 'n',
                icon: IconUsers,
                hint: 'Công nợ · Khách sỉ và sổ nợ',
                feature: 'customers',
                keywords: 'khach si cong no',
            },
            {
                title: 'Nhà cung cấp',
                href: '/payables',
                shortcut: 'e',
                icon: IconWallet,
                hint: 'Công nợ · Khoản phải trả nhà cung cấp',
                feature: 'payables',
                keywords: 'cong no ncc phai tra',
            },
        ],
    },
    {
        title: 'Báo cáo',
        items: [
            {
                title: 'Lợi nhuận đầu mối',
                href: '/reports/hub-profit',
                shortcut: 'l',
                icon: IconTrending,
                hint: 'Báo cáo · Theo ngày nhận hàng',
                feature: 'reports_hub',
            },
            {
                title: 'Doanh thu sạp',
                href: '/reports/stall-revenue',
                shortcut: 'u',
                icon: IconChart,
                hint: 'Báo cáo · Doanh thu và lợi nhuận của sạp',
                feature: 'reports_stall',
            },
            {
                title: 'Lợi nhuận theo lô',
                href: '/reports/lot-profit',
                shortcut: 'o',
                icon: IconLayers,
                hint: 'Báo cáo · Từng lô hàng',
                feature: 'reports_stall',
            },
            {
                title: 'Hao hụt',
                href: '/reports/shrinkage',
                shortcut: 'h',
                icon: IconAlert,
                hint: 'Báo cáo · Hao hụt ghi lúc chốt ca',
                feature: 'reports_stall',
            },
        ],
    },
    {
        title: 'Danh mục',
        items: [
            {
                title: 'Sạp',
                href: '/catalog/stalls',
                shortcut: 's',
                icon: IconStore,
                hint: 'Danh mục · Đại lý nhận hàng về bán',
                feature: 'cat_stalls',
            },
            {
                title: 'Nhân viên sạp',
                href: '/catalog/staff',
                shortcut: 'v',
                icon: IconUser,
                hint: 'Danh mục · Tài khoản đăng nhập ứng dụng',
                feature: 'cat_staff',
            },
            {
                title: 'Sản phẩm',
                href: '/catalog/products',
                shortcut: 'm',
                icon: IconTag,
                hint: 'Danh mục · Hàng hóa và quy cách',
                feature: 'cat_products',
            },
            {
                title: 'Nhà cung cấp',
                href: '/catalog/suppliers',
                shortcut: 'a',
                icon: IconBuilding,
                hint: 'Danh mục · Nơi giao hàng cho các sạp',
                feature: 'cat_suppliers',
                keywords: 'ncc danh muc',
            },
        ],
    },
    {
        title: 'Hệ thống',
        items: [
            {
                title: 'Thông báo',
                href: '/notifications',
                shortcut: 'i',
                icon: IconBell,
                hint: 'Hệ thống · Hộp thư và thông báo chung',
            },
            {
                title: 'Nhật ký',
                href: '/activity',
                shortcut: 'y',
                icon: IconHistory,
                hint: 'Hệ thống · Ai làm gì, lúc nào',
                feature: 'activity',
            },
            {
                title: 'Nhân viên đầu mối',
                href: '/team',
                shortcut: 'q',
                icon: IconShield,
                hint: 'Hệ thống · Tài khoản và phân quyền',
                feature: 'team',
                keywords: 'phan quyen',
            },
            {
                title: 'Cài đặt',
                href: '/settings',
                shortcut: 'x',
                icon: IconCog,
                hint: 'Hệ thống · Giờ chuyển ngày, hạn giá báo, mật khẩu',
                feature: 'owner',
            },
        ],
    },
];

export type CreateEntry = {
    title: string;
    hint: string;
    href: string;
    icon: CrmIcon;
    /** Khóa quyền cần có mức thao tác. */
    feature: string;
    /**
     * Chữ bấm cùng Ctrl (⌘ trên máy Mac) để tạo loại này. Chỉ dùng chữ trình duyệt cho trang web dùng lại và không
     * đụng việc gõ chữ: B, D, E, G, I, J, O, U. Không dùng T, W, N (trình duyệt không nhường), R, P, F, L, S, A, C,
     * V, X, Z (tải lại, in, tìm, thanh địa chỉ, lưu, sao chép, dán...), Y (làm lại trên Windows), H, M, Q (máy Mac).
     */
    shortcut: string;
};

/** Tám loại của menu Tạo mới. Trang đích tự mở hộp thêm mới khi đường dẫn có "?new=1". */
export const CREATE: CreateEntry[] = [
    {
        title: 'Phiếu nhập hàng',
        hint: 'Chọn sạp trong biểu mẫu',
        href: '/receipts/create',
        shortcut: 'i',
        icon: IconTruck,
        feature: 'receipts',
    },
    {
        title: 'Điều chỉnh tồn',
        hint: 'Sửa số tồn của một lô',
        href: '/adjustments?new=1',
        shortcut: 'd',
        icon: IconSliders,
        feature: 'adjustments',
    },
    {
        title: 'Sản phẩm',
        hint: 'Danh mục hàng hóa và quy cách',
        href: '/catalog/products?new=1',
        shortcut: 'g',
        icon: IconTag,
        feature: 'cat_products',
    },
    {
        title: 'Nhà cung cấp',
        hint: 'Nơi giao hàng cho các sạp',
        href: '/catalog/suppliers?new=1',
        shortcut: 'u',
        icon: IconBuilding,
        feature: 'cat_suppliers',
    },
    {
        title: 'Khách sỉ',
        hint: 'Tạo thay sạp, hiện trên ứng dụng',
        href: '/customers?new=1',
        shortcut: 'j',
        icon: IconUsers,
        feature: 'customers',
    },
    {
        title: 'Sạp',
        hint: 'Đại lý nhận hàng về bán',
        href: '/catalog/stalls?new=1',
        shortcut: 'o',
        icon: IconStore,
        feature: 'cat_stalls',
    },
    {
        title: 'Nhân viên sạp',
        hint: 'Tài khoản đăng nhập ứng dụng',
        href: '/catalog/staff?new=1',
        shortcut: 'e',
        icon: IconUser,
        feature: 'cat_staff',
    },
    {
        title: 'Thông báo chung',
        hint: 'Gửi tới các sạp',
        href: '/notifications?new=1',
        shortcut: 'b',
        icon: IconSend,
        feature: 'notifications',
    },
];

/** Người dùng có mở được mục này không, theo bảng quyền máy chủ chia sẻ. */
export function canOpen(auth: Auth, feature: string | undefined): boolean {
    if (feature === undefined) {
        return true;
    }

    if (feature === 'owner') {
        return auth.user?.is_owner === true;
    }

    if (feature === 'team') {
        return auth.user?.is_owner === true && auth.features?.wholesale_staff === true;
    }

    return (auth.can?.[feature] ?? 0) >= 1;
}

export function canAct(auth: Auth, feature: string): boolean {
    return (auth.can?.[feature] ?? 0) >= 2;
}
