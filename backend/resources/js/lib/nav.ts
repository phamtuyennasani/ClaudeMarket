import {
    IconAlert,
    IconBanknote,
    IconBell,
    IconBuilding,
    IconChart,
    IconClock,
    IconCoins,
    IconCog,
    IconDashboard,
    IconFactory,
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
     * Khóa quyền cần có mức xem; danh sách nhiều khóa là có một trong các quyền đó là mở được; "owner" là chỉ thương
     * lái; "team" là trang Nhân viên thương lái (chỉ thương lái, và chỉ khi máy chủ bật MARKET_WHOLESALE_STAFF); bỏ
     * trống là ai cũng mở được.
     */
    feature?: string | string[];
    /** Các nhóm việc đang chờ cộng lại thành số bên phải mục. */
    badge?: (keyof NonNullable<Nav['todo']>)[];
    /** Từ khóa tìm thêm ngoài tên. */
    keywords?: string;
    /** Phím bấm sau G để mở trang này: một chữ thường. */
    shortcut: string;
    /** Câu giới thiệu chức năng trong phần hướng dẫn cho người mới (lib/tours.ts). */
    guide: string;
};

export type NavGroup = {
    /** Tên ngắn không dấu, dùng cho data-tour="nav-<key>" của hướng dẫn từng bước. */
    key: string;
    title: string | null;
    items: NavEntry[];
};

export const NAV: NavGroup[] = [
    {
        // Nhóm Tổng quan: Tổng quan vựa (trang chủ của CRM), Tổng quan thương lái, Tổng quan NCC.
        key: 'overview',
        title: 'Tổng quan',
        items: [
            {
                title: 'Tổng quan vựa',
                href: '/',
                shortcut: 't',
                icon: IconDashboard,
                hint: 'Tổng quan · Bán hàng, lợi nhuận của các vựa và việc cần xử lý',
                guide: 'Số liệu bán hàng, lợi nhuận của các vựa trong kỳ và danh sách việc đang chờ xử lý. Nên mở đầu tiên mỗi ngày.',
                keywords: 'tong quan dashboard trang chu',
            },
            {
                title: 'Tổng quan thương lái',
                href: '/overview/hub',
                shortcut: 'f',
                icon: IconCoins,
                hint: 'Tổng quan · Lợi nhuận thương lái và phiếu nhập hàng',
                guide: 'Lợi nhuận thương lái theo ngày vựa nhận hàng, theo vựa, nhà cung cấp, sản phẩm, và phiếu nhập theo trạng thái.',
                feature: ['reports_hub', 'receipts'],
                keywords: 'tong quan thuong lai loi nhuan',
            },
            {
                title: 'Tổng quan NCC',
                href: '/overview/suppliers',
                shortcut: 'j',
                icon: IconFactory,
                hint: 'Tổng quan · Tiền hàng, đã trả, còn nợ nhà cung cấp',
                guide: 'Tiền hàng nhập theo giá vốn, tiền đã trả và còn nợ của từng nhà cung cấp.',
                feature: 'payables',
                keywords: 'tong quan ncc nha cung cap cong no',
            },
        ],
    },
    {
        key: 'receipts',
        title: 'Nhập hàng',
        items: [
            {
                title: 'Phiếu nhập hàng',
                href: '/receipts',
                shortcut: 'p',
                icon: IconTruck,
                hint: 'Nhập hàng · Lập phiếu, nhận hàng, nhập giá',
                guide: 'Lập phiếu giao hàng từ nhà cung cấp về vựa, theo dõi vựa nhận hàng, về giá cho lái và giá vốn tới khi phiếu hoàn tất.',
                feature: 'receipts',
                badge: [
                    'waiting',
                    'short',
                    'over',
                    'bao_overdue',
                    'missing_cost',
                ],
                keywords: 'nhap hang phieu',
            },
        ],
    },
    {
        key: 'stock',
        title: 'Kho',
        items: [
            {
                title: 'Tồn kho',
                href: '/stock',
                shortcut: 'k',
                icon: IconPackage,
                hint: 'Kho · Tồn theo vựa và theo lô',
                guide: 'Số tồn trên sổ của từng vựa, theo sản phẩm và theo lô; xem lại tồn đã chốt của các ngày trước.',
                feature: 'stock',
            },
            {
                title: 'Điều chỉnh tồn',
                href: '/adjustments',
                shortcut: 'd',
                icon: IconSliders,
                hint: 'Kho · Sửa số tồn trên sổ',
                guide: 'Sửa số tồn của một lô khi đếm thấy lệch so với sổ. Mỗi lần sửa đều ghi lý do.',
                feature: 'adjustments',
            },
        ],
    },
    {
        key: 'stalls',
        title: 'Hoạt động của vựa',
        items: [
            {
                title: 'Đơn bán',
                href: '/sales',
                shortcut: 'b',
                icon: IconReceipt,
                hint: 'Hoạt động của vựa · Đơn bán của các vựa',
                guide: 'Đơn vựa bán trên ứng dụng: khách, hàng, tiền mặt, chuyển khoản, ghi nợ. Chỉ xem.',
                feature: 'sales',
            },
            {
                title: 'Khách trả hàng',
                href: '/returns',
                shortcut: 'r',
                icon: IconUndo,
                hint: 'Hoạt động của vựa · Các lần khách trả hàng',
                guide: 'Các lần khách trả lại hàng; hàng trả nhập lại đúng lô cũ.',
                feature: 'sales',
            },
            {
                title: 'Ca và chốt ca',
                href: '/shifts',
                shortcut: 'c',
                icon: IconClock,
                hint: 'Hoạt động của vựa · Ca theo ngày, chốt ca thay, xác nhận ca',
                guide: 'Ca bán theo ngày của từng vựa. Chốt ca thay khi vựa chưa chốt, nhận tiền và xác nhận ca đã chốt.',
                feature: 'shifts',
                badge: ['unclosed_shifts', 'unconfirmed_shifts'],
            },
        ],
    },
    {
        key: 'debts',
        title: 'Công nợ',
        items: [
            {
                title: 'Khách của vựa',
                href: '/customers',
                shortcut: 'n',
                icon: IconUsers,
                hint: 'Công nợ · Khách sỉ và sổ nợ',
                guide: 'Khách sỉ của các vựa và sổ nợ từng khách. Thêm hoặc sửa khách thay vựa.',
                feature: 'customers',
                keywords: 'khach si cong no',
            },
            {
                title: 'Nhà cung cấp',
                href: '/payables',
                shortcut: 'e',
                icon: IconWallet,
                hint: 'Công nợ · Khoản phải trả nhà cung cấp',
                guide: 'Khoản phải trả nhà cung cấp theo từng phiếu. Đánh dấu đã trả khi chuyển tiền xong.',
                feature: 'payables',
                keywords: 'cong no ncc phai tra',
            },
            {
                title: 'Phiếu chi',
                href: '/expenses',
                shortcut: 'z',
                icon: IconBanknote,
                hint: 'Công nợ · Các khoản thương lái đã chi',
                guide: 'Ghi lại từng khoản đã chi: loại chi, số tiền, ghi chú và ảnh chứng từ. Tổng chi hiện ở Tổng quan thương lái.',
                feature: 'expenses',
                keywords: 'phieu chi chi tieu khoan chi tong chi chung tu',
            },
        ],
    },
    {
        key: 'reports',
        title: 'Báo cáo',
        items: [
            {
                title: 'Lợi nhuận thương lái',
                href: '/reports/hub-profit',
                shortcut: 'l',
                icon: IconTrending,
                hint: 'Báo cáo · Theo ngày nhận hàng',
                guide: 'Lãi của thương lái: giá cho lái trừ giá vốn, nhân số lượng vựa thực nhận.',
                feature: 'reports_hub',
            },
            {
                title: 'Doanh thu vựa',
                href: '/reports/stall-revenue',
                shortcut: 'u',
                icon: IconChart,
                hint: 'Báo cáo · Doanh thu và lợi nhuận của vựa',
                guide: 'Doanh thu, chi phí phát sinh, tiền thực tế và lợi nhuận của từng vựa theo ca.',
                feature: 'reports_stall',
            },
            {
                title: 'Lợi nhuận theo lô',
                href: '/reports/lot-profit',
                shortcut: 'o',
                icon: IconLayers,
                hint: 'Báo cáo · Từng lô hàng',
                guide: 'Lãi của từng lô hàng: phần vựa đã bán và phần của thương lái.',
                feature: 'reports_stall',
            },
            {
                title: 'Hao hụt',
                href: '/reports/shrinkage',
                shortcut: 'h',
                icon: IconAlert,
                hint: 'Báo cáo · Hao hụt lúc chốt ca, phân lại hàng',
                guide: 'Hàng hao hụt ghi lúc chốt ca và khi phân lại hàng, kèm lý do.',
                feature: 'reports_stall',
            },
        ],
    },
    {
        key: 'catalog',
        title: 'Danh mục',
        items: [
            {
                title: 'Vựa',
                href: '/catalog/stalls',
                shortcut: 's',
                icon: IconStore,
                hint: 'Danh mục · Đại lý nhận hàng về bán',
                guide: 'Các vựa (đại lý) nhận hàng về bán. Thêm vựa mới, ngừng hoặc mở lại vựa.',
                feature: 'cat_stalls',
            },
            {
                title: 'Nhân viên vựa',
                href: '/catalog/staff',
                shortcut: 'v',
                icon: IconUser,
                hint: 'Danh mục · Tài khoản đăng nhập ứng dụng',
                guide: 'Tài khoản đăng nhập ứng dụng bán hàng của nhân viên vựa: thêm, đặt lại mật khẩu, khóa.',
                feature: 'cat_staff',
            },
            {
                title: 'Sản phẩm',
                href: '/catalog/products',
                shortcut: 'm',
                icon: IconTag,
                hint: 'Danh mục · Hàng hóa và quy cách',
                guide: 'Hàng hóa, đơn vị gốc và quy cách đóng gói (bao, thùng...) kèm hệ số quy đổi.',
                feature: 'cat_products',
            },
            {
                title: 'Nhà cung cấp',
                href: '/catalog/suppliers',
                shortcut: 'a',
                icon: IconBuilding,
                hint: 'Danh mục · Nơi giao hàng cho các vựa',
                guide: 'Danh sách nhà cung cấp giao hàng cho các vựa theo phiếu nhập.',
                feature: 'cat_suppliers',
                keywords: 'ncc danh muc',
            },
        ],
    },
    {
        key: 'system',
        title: 'Hệ thống',
        items: [
            {
                title: 'Thông báo',
                href: '/notifications',
                shortcut: 'i',
                icon: IconBell,
                hint: 'Hệ thống · Hộp thư và thông báo chung',
                guide: 'Hộp thư thông báo và nơi soạn thông báo chung gửi tới nhân viên các vựa.',
            },
            {
                title: 'Nhật ký',
                href: '/activity',
                shortcut: 'y',
                icon: IconHistory,
                hint: 'Hệ thống · Ai làm gì, lúc nào',
                guide: 'Ghi lại ai làm gì, lúc nào, giá trị trước và sau. Chỉ xem, không sửa được.',
                feature: 'activity',
            },
            {
                title: 'Nhân viên thương lái',
                href: '/team',
                shortcut: 'q',
                icon: IconShield,
                hint: 'Hệ thống · Tài khoản và phân quyền',
                guide: 'Tài khoản CRM của nhân viên thương lái và quyền của từng người.',
                feature: 'team',
                keywords: 'phan quyen',
            },
            {
                title: 'Chuyển khoản',
                href: '/transfers',
                shortcut: 'w',
                icon: IconWallet,
                hint: 'Hệ thống · Webhook SePay, tiền khách chuyển về',
                guide: 'Thiết lập webhook SePay để app vựa biết khách đã chuyển tiền, và xem các giao dịch ngân hàng báo về.',
                feature: 'owner',
                keywords: 'sepay webhook ngan hang qr chuyen khoan',
            },
            {
                title: 'Cài đặt',
                href: '/settings',
                shortcut: 'x',
                icon: IconCog,
                hint: 'Hệ thống · Giờ chuyển ngày, hạn giá cho lái, mật khẩu',
                guide: 'Giờ chuyển ngày, giờ nhắc chốt ca, hạn về giá cho lái, thời hạn lưu ảnh và video.',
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
        hint: 'Chọn vựa trong biểu mẫu',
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
        hint: 'Nơi giao hàng cho các vựa',
        href: '/catalog/suppliers?new=1',
        shortcut: 'u',
        icon: IconBuilding,
        feature: 'cat_suppliers',
    },
    {
        title: 'Khách sỉ',
        hint: 'Tạo thay vựa, hiện trên ứng dụng',
        href: '/customers?new=1',
        shortcut: 'j',
        icon: IconUsers,
        feature: 'customers',
    },
    {
        title: 'Vựa',
        hint: 'Đại lý nhận hàng về bán',
        href: '/catalog/stalls?new=1',
        shortcut: 'o',
        icon: IconStore,
        feature: 'cat_stalls',
    },
    {
        title: 'Nhân viên vựa',
        hint: 'Tài khoản đăng nhập ứng dụng',
        href: '/catalog/staff?new=1',
        shortcut: 'e',
        icon: IconUser,
        feature: 'cat_staff',
    },
    {
        title: 'Thông báo chung',
        hint: 'Gửi tới các vựa',
        href: '/notifications?new=1',
        shortcut: 'b',
        icon: IconSend,
        feature: 'notifications',
    },
];

/** Người dùng có mở được mục này không, theo bảng quyền máy chủ chia sẻ. */
export function canOpen(
    auth: Auth,
    feature: string | string[] | undefined,
): boolean {
    if (feature === undefined) {
        return true;
    }

    if (Array.isArray(feature)) {
        return feature.some((one) => canOpen(auth, one));
    }

    if (feature === 'owner') {
        return auth.user?.is_owner === true;
    }

    if (feature === 'team') {
        return (
            auth.user?.is_owner === true &&
            auth.features?.wholesale_staff === true
        );
    }

    return (auth.can?.[feature] ?? 0) >= 1;
}

export function canAct(auth: Auth, feature: string): boolean {
    return (auth.can?.[feature] ?? 0) >= 2;
}
