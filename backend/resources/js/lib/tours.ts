import type { Alignment, Side } from 'driver.js';
import { keys } from '@/lib/keys';
import { NAV, canAct, canOpen } from '@/lib/nav';
import { shortcutCaps } from '@/lib/shortcuts';
import type { Auth } from '@/types';

// Nội dung hướng dẫn từng bước cho người mới dùng CRM. Bộ chạy ở lib/tourRunner.ts, chỗ tự mở ở
// components/crm/shell/TourHost.vue, nút xem lại ở menu Trợ giúp.
//
// - Phần giới thiệu (khóa "main"): thanh bên theo từng nhóm chức năng, thanh trên, ô tài khoản. Tự mở lần đầu đăng nhập.
// - Hướng dẫn từng trang (khóa là tên trang Inertia, như crm/receipts/Index): các vùng chính của trang. Tự mở lần đầu
//   vào trang, sau khi đã qua phần giới thiệu.
//
// Phần tử được chiếu sáng tìm theo thuộc tính data-tour hoặc lớp dùng chung (crm-stats, crm-filters, crm-table).
// Bước nào không thấy phần tử (không có quyền, không có dữ liệu, màn hình hẹp) thì bỏ qua, trừ bước giữ khi ẩn.

export type TourStep = {
    /** Bộ chọn CSS của phần tử được chiếu sáng; bỏ trống thì khung hướng dẫn nằm giữa màn hình. */
    element?: string;
    title: string;
    /** HTML soạn sẵn. Chữ do người dùng nhập (tên, ghi chú) phải qua escapeHtml. */
    body: string;
    side?: Side;
    align?: Alignment;
    /** Phần tử không hiện (thanh bên ẩn trên màn hình hẹp) thì vẫn giữ bước và đặt khung ở giữa. Mặc định là bỏ bước. */
    keepWhenHidden?: boolean;
    /** Chỉ giữ bước khi người dùng có quyền tương ứng. */
    when?: (auth: Auth) => boolean;
};

export type PageTour = {
    /** Tên trang trong menu Trợ giúp: "Hướng dẫn trang …". */
    title: string;
    steps: TourStep[];
};

export const MAIN_TOUR = 'main';

export function escapeHtml(text: string): string {
    return text.replace(
        /[&<>"']/g,
        (ch) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            })[ch] ?? ch,
    );
}

function kbd(caps: string[]): string {
    return caps.map((cap) => `<kbd>${escapeHtml(cap)}</kbd>`).join(' ');
}

const ACTIONS = '[data-tour="page-actions"]';
const STATS = 'main .crm-stats';
const TABS = 'main [data-tour="tabs"]';
const FILTERS = 'main [data-tour="filters"], main .crm-filters';
const TABLE = 'main .crm-table';

const actsOn =
    (feature: string) =>
    (auth: Auth): boolean =>
        canAct(auth, feature);

/** Phần giới thiệu: đi qua thanh bên theo nhóm (chỉ các mục người dùng mở được), thanh trên và ô tài khoản. */
export function mainTour(auth: Auth): TourStep[] {
    const name = auth.user?.name?.trim() ?? '';
    const groups = NAV.map((group) => ({
        ...group,
        items: group.items.filter((item) => canOpen(auth, item.feature)),
    })).filter((group) => group.items.length > 0);

    const navSteps: TourStep[] = groups.map((group) => ({
        element: `[data-tour="nav-${group.key}"]`,
        title: group.title ?? 'Tổng quan',
        side: 'right',
        align: 'start',
        keepWhenHidden: true,
        body: `<ul class="crm-tour-list">${group.items
            .map(
                (item) =>
                    `<li><span class="crm-tour-item"><b>${escapeHtml(item.title)}</b><span>${kbd(shortcutCaps('go', item.shortcut))}</span></span>${escapeHtml(item.guide)}</li>`,
            )
            .join('')}</ul>`,
    }));

    return [
        {
            title: name
                ? `Chào ${escapeHtml(name)}, chào mừng tới CRM`
                : 'Chào mừng tới CRM',
            body:
                'Phần giới thiệu này đi qua các chức năng của CRM, mất khoảng hai phút. ' +
                `Bấm <b>Tiếp</b> hoặc phím ${kbd(['→'])} để đi tiếp, ${kbd(['Esc'])} để dừng. ` +
                'Muốn xem lại thì bấm nút <b>?</b> ở góc trên bên phải.',
        },
        {
            element: '[data-tour="sidebar"]',
            title: 'Thanh bên',
            side: 'right',
            align: 'start',
            body:
                'Các chức năng xếp theo nhóm. Số màu cam bên phải một mục là việc đang chờ xử lý. ' +
                'Chỉ hiện những mục được cấp quyền.',
        },
        ...navSteps,
        {
            element: '[data-tour="search"]',
            title: 'Tìm chức năng',
            side: 'bottom',
            body: `Gõ tên trang, có dấu hay không dấu đều được, rồi bấm ${kbd([keys.enter])} để mở. Phím tắt: ${kbd([keys.search])}.`,
        },
        {
            element: '[data-tour="create"]',
            title: 'Tạo mới',
            side: 'bottom',
            body: `Lập phiếu nhập hàng, thêm sản phẩm, khách sỉ, vựa… từ bất kỳ trang nào. Mỗi loại có phím tắt riêng, ví dụ ${kbd(shortcutCaps('create', 'i'))} để lập phiếu nhập hàng.`,
        },
        {
            element: '[data-tour="bell"]',
            title: 'Thông báo',
            side: 'bottom',
            body:
                'Báo khi vựa nhận hàng, nhận thiếu, chốt ca, quá hạn giá cho lái… Số đỏ là thông báo chưa đọc. ' +
                'Bật thông báo đẩy để nhận cả khi không mở CRM.',
        },
        {
            element: '[data-tour="install"], [data-tour="more"]',
            title: 'Cài thành ứng dụng',
            side: 'bottom',
            body: 'Cài CRM lên máy tính hoặc điện thoại để mở nhanh như một ứng dụng riêng.',
        },
        {
            element: '[data-tour="help"], [data-tour="more"]',
            title: 'Trợ giúp',
            side: 'bottom',
            align: 'end',
            body: `Bảng phím tắt và nút xem lại các hướng dẫn này. Bấm ${kbd(['?'])} ở bất kỳ đâu để mở. Đi tới một trang nhanh: bấm ${kbd(['G'])}, nhả ra rồi bấm phím của trang.`,
        },
        {
            element: '[data-tour="theme"], [data-tour="more"]',
            title: 'Giao diện sáng, tối',
            side: 'bottom',
            align: 'end',
            body: 'Đổi giữa giao diện sáng và tối cho dễ nhìn.',
        },
        {
            element: '[data-tour="account"]',
            title: 'Tài khoản của tôi',
            side: 'right',
            align: 'end',
            body: 'Bấm vào tên để sửa thông tin và đổi mật khẩu. Nút bên cạnh để đăng xuất.',
        },
        {
            title: 'Xong phần giới thiệu',
            body:
                'Mỗi trang khi mở lần đầu sẽ có hướng dẫn ngắn về các vùng và nút trên trang đó. ' +
                'Xem lại bất cứ lúc nào ở nút <b>?</b> trên thanh trên, mục <b>Hướng dẫn</b>.',
        },
    ];
}

const RECEIPT_FLOW =
    '<b>Lưu nháp</b> → <b>Chờ vựa nhận hàng</b> → vựa nhận trên ứng dụng (thiếu hàng thì sang <b>Nhận thiếu hàng</b>, ' +
    'chờ thương lái xác nhận) → <b>Đã nhận hàng</b> → <b>Hoàn tất</b> khi đủ giá cho lái và giá vốn. ' +
    'Vựa nhận nhiều hơn phiếu thì phiếu có thêm nhãn <b>Nhận dư hàng</b>: mở phiếu để tạo phiếu mới cho phần dư.';

export const PAGE_TOURS: Record<string, PageTour> = {
    'crm/Dashboard': {
        title: 'Tổng quan vựa',
        steps: [
            {
                element: '[data-tour="dash-filters"]',
                title: 'Chọn kỳ và vựa',
                side: 'bottom',
                align: 'start',
                body:
                    'Chọn nhanh Hôm nay, 7 ngày, 30 ngày… hoặc một khoảng ngày, rồi chọn một vựa hay tất cả vựa. ' +
                    'Mọi số trên trang tính theo lựa chọn này và so với kỳ trước dài bằng kỳ này.',
            },
            {
                element: STATS,
                title: 'Chỉ số chính',
                side: 'bottom',
                body:
                    'Doanh thu, lợi nhuận và tiền thực tế của các vựa, chi phí phát sinh, khách nợ. ' +
                    'Ô màu dưới số cho biết tăng hay giảm so với kỳ trước. ' +
                    'Lợi nhuận thương lái và phiếu nhập xem ở Tổng quan thương lái, nợ nhà cung cấp ở Tổng quan NCC.',
            },
            {
                element: '[data-tour="dash-chart"]',
                title: 'Diễn biến theo ngày',
                side: 'top',
                body: 'Chọn chỉ số ở góc trên để xem từng ngày. Bấm vào tên một đường bên dưới biểu đồ để ẩn hoặc hiện đường đó.',
            },
            {
                element: '[data-tour="dash-todo"]',
                title: 'Việc cần xử lý',
                side: 'left',
                body:
                    'Phiếu chờ vựa nhận, nhận thiếu chờ xác nhận, quá hạn giá cho lái, thiếu giá vốn, vựa chưa chốt ca, ca chờ xác nhận. ' +
                    'Bấm vào một dòng để mở đúng danh sách cần làm.',
            },
            {
                element: '[data-tour="dash-cashflow"]',
                title: 'Chi tiết dòng tiền',
                side: 'top',
                body:
                    'Tiền các vựa đã thu trong kỳ chia theo nguồn (bán mới, thu nợ cũ, trả lại khách) và hình thức ' +
                    '(tiền mặt, chuyển khoản), rồi trừ chi phí phát sinh ra tiền thực tế. Nợ thương lái tự thu trên CRM ghi riêng ở cuối khung.',
            },
            {
                element: '[data-tour="dash-stalls"]',
                title: 'Hiệu quả theo vựa',
                side: 'top',
                body:
                    'So doanh thu và lợi nhuận giữa các vựa trong kỳ. Kéo xuống còn doanh thu theo sản phẩm, chi phí phát sinh, ' +
                    'khách nợ nhiều nhất và hoạt động gần đây.',
            },
            {
                element: '[data-tour="dash-refresh"]',
                title: 'Tải lại số liệu',
                side: 'bottom',
                align: 'end',
                body: 'Bấm để lấy số mới nhất mà không phải tải lại cả trang.',
            },
        ],
    },

    'crm/overview/Hub': {
        title: 'Tổng quan thương lái',
        steps: [
            {
                element: '[data-tour="dash-filters"]',
                title: 'Chọn kỳ và vựa',
                side: 'bottom',
                align: 'start',
                body:
                    'Lợi nhuận tính theo ngày vựa nhận hàng trong kỳ, so với kỳ trước dài bằng kỳ này. ' +
                    'Chọn một vựa để chỉ xem hàng giao cho vựa đó.',
            },
            {
                element: STATS,
                title: 'Chỉ số chính',
                side: 'bottom',
                body:
                    'Lợi nhuận thương lái là tiền hàng đã giao vựa (tính theo giá cho lái) trừ giá vốn, chỉ tính dòng đủ cả hai giá. ' +
                    'Dòng thiếu giá chưa được tính, nhập giá ở phiếu nhập để có số đủ.',
            },
            {
                element: '[data-tour="hub-chart"]',
                title: 'Lợi nhuận theo ngày',
                side: 'top',
                body: 'Đường liền là kỳ này, đường đứt là kỳ trước. Bấm “Mở báo cáo lợi nhuận thương lái” để xem từng lô.',
            },
            {
                element: '[data-tour="hub-receipts"]',
                title: 'Phiếu nhập hàng',
                side: 'left',
                body: `Số phiếu đang ở từng bước: ${RECEIPT_FLOW} Bấm một dòng để mở danh sách phiếu ở bước đó.`,
            },
            {
                element: '[data-tour="hub-stalls"]',
                title: 'Theo vựa, nhà cung cấp, sản phẩm',
                side: 'top',
                body: 'Lợi nhuận của từng vựa, rồi các nhà cung cấp và sản phẩm lãi nhiều nhất. Bấm một tên để mở báo cáo lọc sẵn.',
            },
            {
                element: '[data-tour="hub-expenses"]',
                title: 'Chi phí phát sinh',
                side: 'top',
                body:
                    'Tổng các khoản chi ghi trên phiếu nhập trong kỳ (theo ngày phiếu, không tính phiếu đã hủy), ' +
                    'gộp theo loại chi. Ghi chi phí ở chi tiết từng phiếu nhập.',
            },
        ],
    },

    'crm/overview/Suppliers': {
        title: 'Tổng quan NCC',
        steps: [
            {
                element: '[data-tour="dash-filters"]',
                title: 'Chọn kỳ và nhà cung cấp',
                side: 'bottom',
                align: 'start',
                body:
                    'Tiền hàng nhập tính theo ngày vựa nhận hàng, tiền đã trả theo ngày trả, so với kỳ trước dài bằng kỳ này. ' +
                    'Số còn nợ là số hiện tại, không theo kỳ. Chọn một nhà cung cấp để chỉ xem các khoản của nhà cung cấp đó.',
            },
            {
                element: STATS,
                title: 'Chỉ số chính',
                side: 'bottom',
                body:
                    'Còn nợ, tiền hàng nhập theo giá vốn, đã trả, khoản chờ giá vốn và khoản nợ lâu nhất. ' +
                    'Khoản còn dòng thiếu giá vốn chưa tính được tiền nên chưa cộng vào số nợ.',
            },
            {
                element: '[data-tour="ncc-chart"]',
                title: 'Nhập hàng và trả tiền theo ngày',
                side: 'top',
                body: 'Hai đường tiền hàng nhập và tiền đã trả của từng ngày trong kỳ.',
            },
            {
                element: '[data-tour="ncc-suppliers"]',
                title: 'Theo nhà cung cấp',
                side: 'top',
                body: 'Nợ nhiều đứng trước. Bấm tên nhà cung cấp để mở các khoản phải trả và đánh dấu đã trả.',
            },
            {
                element: '[data-tour="ncc-products"]',
                title: 'Sản phẩm đã giao',
                side: 'top',
                body:
                    'Các sản phẩm nhà cung cấp đã giao trong kỳ (theo ngày vựa nhận): số lượng thực nhận và tổng tiền nhập theo giá vốn. ' +
                    'Lô chưa có giá vốn chưa được cộng tiền.',
            },
        ],
    },

    'crm/receipts/Index': {
        title: 'Phiếu nhập hàng',
        steps: [
            {
                element: TABS,
                title: 'Phiếu theo trạng thái',
                side: 'bottom',
                align: 'start',
                body: `Một phiếu đi qua các bước: ${RECEIPT_FLOW} Bấm một thẻ để lọc.`,
            },
            {
                element: FILTERS,
                title: 'Tìm và lọc',
                side: 'bottom',
                align: 'start',
                body:
                    'Tìm theo mã phiếu, lọc theo nhà cung cấp, vựa và khoảng ngày. ' +
                    'Bộ lọc ghi lên thanh địa chỉ nên gửi đường dẫn cho người khác vẫn giữ nguyên.',
            },
            {
                element: TABLE,
                title: 'Danh sách phiếu',
                side: 'top',
                body:
                    'Bấm mã phiếu để mở chi tiết và làm bước tiếp theo: nhận hàng thay, xác nhận phiếu thiếu, nhập giá, hoàn tất. ' +
                    'Phiếu đủ giá cho lái thì cột <b>Thanh toán</b> hiện số tiền vựa cần trả; thương lái bấm Xác nhận khi vựa đã trả.',
            },
            {
                element: '[data-tour="create"]',
                title: 'Lập phiếu mới',
                side: 'bottom',
                when: actsOn('receipts'),
                body: `Bấm <b>Tạo mới</b> rồi chọn Phiếu nhập hàng, hoặc bấm ${kbd(shortcutCaps('create', 'i'))} ở bất kỳ trang nào.`,
            },
        ],
    },

    'crm/receipts/Form': {
        title: 'Lập phiếu nhập hàng',
        steps: [
            {
                element: '[data-tour="receipt-info"]',
                title: 'Thông tin phiếu',
                side: 'bottom',
                align: 'start',
                body: 'Chọn vựa nhận hàng, ngày nhập và ghi chú cho vựa. Phiếu đã gửi cho vựa thì không đổi được vựa nhận.',
            },
            {
                element: '[data-tour="receipt-lines"]',
                title: 'Hàng trong phiếu',
                side: 'top',
                body:
                    'Mỗi dòng là một sản phẩm của một nhà cung cấp: chọn sản phẩm, nhà cung cấp, quy cách và số lượng. ' +
                    `Bấm ${kbd([keys.enter])} để xuống ô kế tiếp. Giá cho lái và giá vốn nhập ngay hoặc nhập sau khi vựa nhận hàng.`,
            },
            {
                element: STATS,
                title: 'Tóm tắt phiếu',
                side: 'bottom',
                body: 'Số dòng, số nhà cung cấp, tổng quy đổi và giá vốn tạm tính, cập nhật ngay khi nhập.',
            },
            {
                element: ACTIONS,
                title: 'Lưu hoặc gửi',
                side: 'bottom',
                align: 'end',
                body:
                    '<b>Lưu nháp</b> để làm tiếp sau, vựa chưa thấy phiếu. <b>Gửi cho vựa</b> để vựa thấy phiếu trên ứng dụng ' +
                    'và nhận hàng; vựa nhận xong thì tồn kho mới tăng.',
            },
        ],
    },

    'crm/receipts/Show': {
        title: 'Chi tiết phiếu nhập',
        steps: [
            {
                element: ACTIONS,
                title: 'Việc làm được với phiếu',
                side: 'bottom',
                align: 'end',
                body:
                    'Nút hiện theo trạng thái phiếu và quyền: sửa phiếu, hủy phiếu, nhận hàng thay khi vựa không tự nhận được, ' +
                    'xác nhận phiếu thiếu hàng, hoàn tất phiếu.',
            },
            {
                element: STATS,
                title: 'Tóm tắt phiếu',
                side: 'bottom',
                body: `Vựa nhận, số dòng, dòng đủ và dòng thiếu, tình trạng giá cho lái và giá vốn. Thứ tự các bước: ${RECEIPT_FLOW}`,
            },
            {
                element: '[data-tour="receipt-lines"]',
                title: 'Hàng trong phiếu',
                side: 'top',
                body:
                    'Số gửi và số vựa thực nhận của từng dòng, ảnh và video lúc nhận, giá cho lái và giá vốn. ' +
                    'Phiếu đã nhận hàng thì nhập giá ngay trên bảng này.',
            },
            {
                element: '[data-tour="receipt-expenses"]',
                title: 'Chi phí phát sinh',
                side: 'top',
                body:
                    'Ghi tiền xe, bốc xếp, bao bì… của phiếu: loại chi, số tiền, ghi chú. ' +
                    'Tổng chi được cộng vào Tổng quan thương lái theo ngày phiếu.',
            },
            {
                element: '[data-tour="receipt-history"]',
                title: 'Lịch sử',
                side: 'top',
                body: 'Mọi thay đổi của phiếu: ai làm, lúc nào, giá trị trước và sau.',
            },
        ],
    },

    'crm/stock/Index': {
        title: 'Tồn kho',
        steps: [
            {
                element: TABS,
                title: 'Hai cách xem tồn',
                side: 'bottom',
                align: 'start',
                body: '<b>Tồn hiện tại</b> là số trên sổ lúc này. <b>Tồn đã chốt theo ngày</b> là số vựa đếm lúc chốt ca của một ngày đã qua.',
            },
            {
                element: STATS,
                title: 'Tổng quan kho',
                side: 'bottom',
                body: 'Tổng tồn quy đổi, số lô, và giá trị theo giá vốn nếu được xem giá vốn.',
            },
            {
                element: FILTERS,
                title: 'Lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm sản phẩm, lọc theo vựa và nhà cung cấp.',
            },
            {
                element: TABLE,
                title: 'Tồn theo sản phẩm và lô',
                side: 'top',
                body:
                    'Bấm một sản phẩm để mở các lô. Bấm mã lô để xem chi tiết lô, phiếu nhập gốc và đổi giá bán mặc định thay vựa. ' +
                    'Lô tồn lâu được ghi chú riêng. Lô có hàng hư thì mở chi tiết lô, bấm <b>Phân lại hàng</b> để bỏ phần hư và đóng sang quy cách khác cho riêng lô đó.',
            },
            {
                element: ACTIONS,
                title: 'Điều chỉnh tồn',
                side: 'bottom',
                align: 'end',
                body: 'Đếm thấy lệch so với sổ thì bấm đây để sửa số tồn của một lô.',
            },
        ],
    },

    'crm/stock/Closed': {
        title: 'Tồn đã chốt',
        steps: [
            {
                element: FILTERS,
                title: 'Chọn ngày và vựa',
                side: 'bottom',
                align: 'start',
                body: 'Chọn ngày và vựa để xem số tồn vựa đếm lúc chốt ca.',
            },
            {
                element: STATS,
                title: 'Tóm tắt',
                side: 'bottom',
                body: 'Số lô có tồn chốt, tổng tồn chốt và hao hụt ghi lúc chốt.',
            },
            {
                element: TABLE,
                title: 'Tồn chốt theo lô',
                side: 'top',
                body: 'Số trên sổ, số đếm thực tế và chênh lệch của từng lô.',
            },
        ],
    },

    'crm/adjustments/Index': {
        title: 'Điều chỉnh tồn',
        steps: [
            {
                element: ACTIONS,
                title: 'Tạo điều chỉnh',
                side: 'bottom',
                align: 'end',
                body:
                    'Chọn lô, nhập số tăng hoặc giảm và lý do. Chưa trả nhà cung cấp thì chọn tính lại tiền nhà cung cấp ' +
                    'hoặc <b>Chỉ đổi tồn</b>; đã trả rồi thì chỉ đổi tồn. Phiếu đã hoàn tất vẫn điều chỉnh được.',
            },
            {
                element: FILTERS,
                title: 'Lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm theo mã lô hoặc sản phẩm, lọc theo vựa, khoảng ngày, hướng tăng hay giảm.',
            },
            {
                element: TABLE,
                title: 'Các lần điều chỉnh',
                side: 'top',
                body: 'Ai làm, lúc nào, tồn trước và sau, lý do, và lần đó tính lại tiền nhà cung cấp hay chỉ đổi tồn.',
            },
        ],
    },

    'crm/sales/Index': {
        title: 'Đơn bán',
        steps: [
            {
                element: STATS,
                title: 'Tóm tắt',
                side: 'bottom',
                body: 'Doanh thu, tiền khách đã trả lúc mua và nợ mới trong khoảng đang lọc.',
            },
            {
                element: TABS,
                title: 'Theo cách trả tiền',
                side: 'bottom',
                align: 'start',
                body: 'Lọc nhanh đơn trả đủ, trả một phần hay ghi nợ.',
            },
            {
                element: FILTERS,
                title: 'Tìm và lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm theo mã đơn hoặc tên khách, lọc theo vựa, khoảng ngày, tiền mặt hay chuyển khoản.',
            },
            {
                element: TABLE,
                title: 'Danh sách đơn',
                side: 'top',
                body:
                    'Bấm một đơn để xem chi tiết ở ngăn bên phải: hàng theo lô, tiền, lịch sử sửa đơn; từ đó mở ca của đơn ' +
                    'hoặc sổ nợ của khách. Đơn không hủy được: sai sót thì bấm <b>Sửa đơn</b> khi ca còn mở, ca đã chốt thì bấm ' +
                    '<b>Khách trả hàng</b>. Tiền tính vào ca đang mở của vựa và vựa nhận thông báo.',
            },
        ],
    },

    'crm/returns/Index': {
        title: 'Khách trả hàng',
        steps: [
            {
                element: FILTERS,
                title: 'Tìm và lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm theo mã đơn hoặc tên khách, lọc theo vựa và khoảng ngày.',
            },
            {
                element: TABLE,
                title: 'Các lần trả hàng',
                side: 'top',
                body:
                    'Mỗi dòng là một lần khách trả: đơn gốc, hàng trả, người ghi. Hàng trả nhập lại đúng lô cũ; ' +
                    'tiền xử lý theo cách trả của đơn gốc. Bấm mã đơn để mở đơn gốc.',
            },
        ],
    },

    'crm/shifts/Index': {
        title: 'Ca và chốt ca',
        steps: [
            {
                element: STATS,
                title: 'Tóm tắt ca',
                side: 'bottom',
                body: 'Số ca đang mở, ca đã chốt hôm nay và ca đã chốt đang chờ thương lái xác nhận.',
            },
            {
                element: FILTERS,
                title: 'Lọc',
                side: 'bottom',
                align: 'start',
                body: 'Lọc theo vựa, trạng thái và khoảng ngày.',
            },
            {
                element: TABLE,
                title: 'Danh sách ca',
                side: 'top',
                body:
                    'Vựa chốt ca vào buổi sáng, vựa bán 2 ca chốt thêm ca sáng vào cuối buổi chiều. Vựa chưa chốt thì bấm <b>Chốt thay</b>; ca đã chốt thì nhận tiền rồi bấm ' +
                    '<b>Xác nhận</b>. Bấm vào ca để xem đối chiếu tiền, chi phí và tồn theo lô.',
            },
        ],
    },

    'crm/shifts/Show': {
        title: 'Chi tiết ca',
        steps: [
            {
                element: ACTIONS,
                title: 'Việc làm được với ca',
                side: 'bottom',
                align: 'end',
                body: 'Xem các đơn bán trong ca, hoặc chốt ca thay khi vựa chưa chốt.',
            },
            {
                element: STATS,
                title: 'Số liệu của ca',
                side: 'bottom',
                body: 'Số đơn, doanh thu, tiền đã thu và lợi nhuận của vựa trong ca.',
            },
            {
                element: '[data-tour="shift-confirm"]',
                title: 'Đối chiếu và xác nhận',
                side: 'top',
                body: 'Tiền bán hàng, tiền thu nợ cũ, tiền trả lại khách và khoản vựa chi trong ca. Nhận đủ tiền thì bấm xác nhận ca.',
            },
            {
                element: TABLE,
                title: 'Chi tiết theo lô',
                side: 'top',
                body: 'Chi của vựa trong ca, tồn chốt và hàng bán của từng lô.',
            },
        ],
    },

    'crm/customers/Index': {
        title: 'Khách của vựa',
        steps: [
            {
                element: ACTIONS,
                title: 'Thêm khách sỉ',
                side: 'bottom',
                align: 'end',
                body: 'Tạo khách thay vựa; khách hiện ngay trên ứng dụng của vựa.',
            },
            {
                element: STATS,
                title: 'Nợ theo vựa',
                side: 'bottom',
                body: 'Tổng nợ và số khách đang nợ của từng vựa. Bấm một vựa để lọc.',
            },
            {
                element: FILTERS,
                title: 'Tìm khách',
                side: 'bottom',
                align: 'start',
                body: 'Tìm theo tên hoặc số điện thoại, lọc theo vựa.',
            },
            {
                element: TABLE,
                title: 'Danh sách khách',
                side: 'top',
                body: 'Bấm <b>Sổ nợ</b> để xem các lần mua nợ và trả nợ. Khách trả tiền cho thương lái thì bấm <b>Thu nợ</b>.',
            },
        ],
    },

    'crm/customers/Show': {
        title: 'Sổ nợ của khách',
        steps: [
            {
                element: STATS,
                title: 'Tóm tắt',
                side: 'bottom',
                body: 'Nợ hiện tại, tiền ghi nợ, tiền đã thu, trả hàng cấn nợ và điều chỉnh nợ nếu có.',
            },
            {
                element: ACTIONS,
                title: 'Thu nợ và điều chỉnh nợ',
                side: 'bottom',
                align: 'end',
                body: 'Khách trả tiền cho thương lái thì bấm <b>Thu nợ</b>. Số nợ sai thì bấm <b>Điều chỉnh nợ</b>, có lý do. Hai nút này chỉ thương lái thấy.',
            },
            {
                element: TABLE,
                title: 'Sổ nợ',
                side: 'top',
                body: 'Các lần mua nợ, trả nợ, trả hàng và điều chỉnh. Nợ cộng dồn theo khách, không theo từng đơn. Thu nhầm thì bấm <b>Đảo</b> ở dòng đó.',
            },
        ],
    },

    'crm/payables/Index': {
        title: 'Công nợ nhà cung cấp',
        steps: [
            {
                element: STATS,
                title: 'Tóm tắt',
                side: 'bottom',
                body: 'Tiền còn phải trả, số khoản chờ đủ giá vốn và khoản chưa trả lâu nhất.',
            },
            {
                element: TABS,
                title: 'Chưa trả, đã trả',
                side: 'bottom',
                align: 'start',
                body: 'Chuyển giữa các khoản chưa trả, đã trả và tất cả.',
            },
            {
                element: FILTERS,
                title: 'Tìm và lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm theo mã phiếu, lọc theo nhà cung cấp và vựa.',
            },
            {
                element: TABLE,
                title: 'Các khoản phải trả',
                side: 'top',
                body:
                    'Mỗi khoản là toàn bộ hàng của một nhà cung cấp trên một phiếu. Chọn các khoản đã chuyển tiền rồi bấm ' +
                    '<b>Đánh dấu đã trả</b>; nhà cung cấp bớt tiền thì sửa Số thực trả. Khoản thiếu giá vốn thì nhập giá vốn trước. Đánh dấu nhầm thì <b>Bỏ đánh dấu</b> kèm lý do.',
            },
        ],
    },

    'crm/expenses/Index': {
        title: 'Phiếu chi',
        steps: [
            {
                element: ACTIONS,
                title: 'Tạo phiếu chi',
                side: 'bottom',
                align: 'end',
                body:
                    'Mỗi phiếu là một khoản đã chi. Mã chi tự sinh, ngày tạo là lúc lưu phiếu. Chọn <b>loại chi</b> có sẵn ' +
                    'hoặc bấm <b>Thêm</b> để thêm loại mới, nhập số tiền, ghi chú và kèm một ảnh chứng từ nếu có.',
            },
            {
                element: STATS,
                title: 'Tổng chi',
                side: 'bottom',
                body: 'Tổng tiền của các phiếu đang lọc, cùng số đã chi hôm nay và trong tháng này.',
            },
            {
                element: FILTERS,
                title: 'Tìm và lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm theo mã chi, loại chi hoặc ghi chú (gõ không dấu cũng được), lọc theo loại chi và khoảng ngày tạo.',
            },
            {
                element: TABLE,
                title: 'Các phiếu đã tạo',
                side: 'top',
                body:
                    'Bấm ảnh ở cột <b>Chứng từ</b> để xem lớn. Phiếu ghi sai thì <b>Sửa</b> hoặc <b>Xóa</b>, mọi thay đổi ' +
                    'đều có trong Nhật ký.',
            },
        ],
    },

    'crm/reports/HubProfit': {
        title: 'Lợi nhuận thương lái',
        steps: [
            {
                element: FILTERS,
                title: 'Chọn kỳ báo cáo',
                side: 'bottom',
                align: 'start',
                body: 'Chọn khoảng ngày nhận hàng, vựa, nhà cung cấp và sản phẩm.',
            },
            {
                element: STATS,
                title: 'Tổng lợi nhuận',
                side: 'bottom',
                body: 'Lợi nhuận thương lái bằng giá cho lái trừ giá vốn, nhân số lượng vựa thực nhận sau điều chỉnh.',
            },
            {
                element: TABLE,
                title: 'Chi tiết',
                side: 'top',
                body: 'Theo vựa, theo sản phẩm, theo nhà cung cấp. Lô thiếu giá cho lái hoặc giá vốn ghi “thiếu giá” và chưa cộng vào tổng.',
            },
        ],
    },

    'crm/reports/StallRevenue': {
        title: 'Doanh thu vựa',
        steps: [
            {
                element: FILTERS,
                title: 'Chọn kỳ báo cáo',
                side: 'bottom',
                align: 'start',
                body: 'Chọn khoảng ngày và vựa.',
            },
            {
                element: STATS,
                title: 'Tổng của kỳ',
                side: 'bottom',
                body:
                    'Doanh thu, chi phí phát sinh, tiền thực tế và lợi nhuận vựa. Lợi nhuận vựa bằng doanh thu trừ giá cho lái ' +
                    'của hàng đã bán, trừ chi phí phát sinh.',
            },
            {
                element: TABLE,
                title: 'Chi tiết',
                side: 'top',
                body: 'Theo ca, theo sản phẩm và theo khách. Bấm vào một ca để mở ca đó.',
            },
        ],
    },

    'crm/reports/LotProfit': {
        title: 'Lợi nhuận theo lô',
        steps: [
            {
                element: FILTERS,
                title: 'Chọn kỳ báo cáo',
                side: 'bottom',
                align: 'start',
                body: 'Chọn khoảng ngày, vựa và nhà cung cấp.',
            },
            {
                element: TABLE,
                title: 'Từng lô hàng',
                side: 'top',
                body: 'Lợi nhuận vựa tính trên phần đã bán, trừ tiền hàng hư khi phân lại hàng; lợi nhuận thương lái tính trên số thực nhận. Bấm mã lô để xem chi tiết lô.',
            },
        ],
    },

    'crm/reports/Shrinkage': {
        title: 'Hao hụt',
        steps: [
            {
                element: FILTERS,
                title: 'Chọn kỳ báo cáo',
                side: 'bottom',
                align: 'start',
                body: 'Chọn khoảng ngày, vựa và sản phẩm.',
            },
            {
                element: STATS,
                title: 'Tổng hao hụt',
                side: 'bottom',
                body: 'Ghi khi vựa chốt ca (tồn đếm được ít hơn tồn trên sổ) và khi phân lại hàng (phần hư bỏ đi).',
            },
            {
                element: TABLE,
                title: 'Từng lần hao hụt',
                side: 'top',
                body: 'Ngày, lô, số hao hụt và ghi chú lý do của vựa.',
            },
        ],
    },

    'crm/catalog/Stalls': {
        title: 'Vựa',
        steps: [
            {
                element: ACTIONS,
                title: 'Thêm vựa',
                side: 'bottom',
                align: 'end',
                body: 'Mỗi vựa là một đại lý riêng, hàng không chuyển qua lại giữa các vựa.',
            },
            {
                element: TABLE,
                title: 'Danh sách vựa',
                side: 'top',
                body: 'Nhân viên, số lô đang có, nợ của khách và ca gần nhất của từng vựa. Bấm <b>Sửa</b> để đổi thông tin hoặc chọn bán 1 hay 2 ca mỗi ngày, <b>Ngừng</b> khi vựa thôi hoạt động.',
            },
        ],
    },

    'crm/catalog/Staff': {
        title: 'Nhân viên vựa',
        steps: [
            {
                element: ACTIONS,
                title: 'Thêm nhân viên',
                side: 'bottom',
                align: 'end',
                body: 'Chọn vựa, nhập số điện thoại đăng nhập và mật khẩu từ 8 ký tự. Nhân viên dùng số và mật khẩu này để vào ứng dụng bán hàng.',
            },
            {
                element: FILTERS,
                title: 'Lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm nhân viên, lọc theo vựa và trạng thái đang dùng hay đã khóa.',
            },
            {
                element: TABLE,
                title: 'Danh sách nhân viên',
                side: 'top',
                body: '<b>Đặt lại mật khẩu</b> khi nhân viên quên. <b>Khóa</b> khi nghỉ việc: ứng dụng trên máy của họ bị đăng xuất ngay.',
            },
        ],
    },

    'crm/catalog/Products': {
        title: 'Sản phẩm',
        steps: [
            {
                element: ACTIONS,
                title: 'Thêm sản phẩm',
                side: 'bottom',
                align: 'end',
                body: 'Nhập tên, đơn vị gốc, ảnh và các quy cách (bao, thùng…) kèm hệ số quy đổi ra đơn vị gốc.',
            },
            {
                element: FILTERS,
                title: 'Lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm sản phẩm theo tên, lọc theo trạng thái đang bán hay đã ngừng.',
            },
            {
                element: TABLE,
                title: 'Danh sách sản phẩm',
                side: 'top',
                body: 'Bấm <b>Sửa</b> để đổi thông tin hoặc thêm quy cách. Hệ số trên từng dòng phiếu vẫn sửa được. <b>Ngừng</b> khi không bán nữa.',
            },
        ],
    },

    'crm/catalog/Suppliers': {
        title: 'Nhà cung cấp',
        steps: [
            {
                element: ACTIONS,
                title: 'Thêm nhà cung cấp',
                side: 'bottom',
                align: 'end',
                body: 'Mã nhà cung cấp tự đánh số; nhập tên, số điện thoại, địa chỉ.',
            },
            {
                element: TABLE,
                title: 'Danh sách nhà cung cấp',
                side: 'top',
                body: 'Kèm số tiền còn phải trả của từng nhà cung cấp. Bấm <b>Sửa</b> để đổi thông tin hoặc ngừng nhà cung cấp.',
            },
        ],
    },

    'crm/notifications/Index': {
        title: 'Thông báo',
        steps: [
            {
                element: TABS,
                title: 'Hộp thư và thông báo đã gửi',
                side: 'bottom',
                align: 'start',
                body: '<b>Gửi tới thương lái</b> là hộp thư thông báo của thương lái. <b>Thông báo chung đã gửi</b> là những gì thương lái đã gửi cho các vựa.',
            },
            {
                element: ACTIONS,
                title: 'Đọc hết, soạn thông báo',
                side: 'bottom',
                align: 'end',
                body: 'Đánh dấu đã đọc hết, hoặc soạn thông báo chung gửi tới nhân viên các vựa, có thể kèm thông báo đẩy lên điện thoại.',
            },
            {
                element: 'main [data-tour="list"], main .crm-table',
                title: 'Danh sách thông báo',
                side: 'top',
                body: 'Bấm một thông báo để mở đúng phiếu hay ca liên quan.',
            },
        ],
    },

    'crm/activity/Index': {
        title: 'Nhật ký',
        steps: [
            {
                element: FILTERS,
                title: 'Tìm và lọc',
                side: 'bottom',
                align: 'start',
                body: 'Tìm theo nội dung, lọc theo vựa, người làm, loại thao tác và khoảng ngày.',
            },
            {
                element: TABLE,
                title: 'Ai làm gì, lúc nào',
                side: 'top',
                body: 'Mỗi dòng là một thao tác kèm giá trị trước và sau. Nhật ký chỉ xem, không ai sửa hay xóa được.',
            },
        ],
    },

    'crm/team/Index': {
        title: 'Nhân viên thương lái',
        steps: [
            {
                element: ACTIONS,
                title: 'Thêm nhân viên',
                side: 'bottom',
                align: 'end',
                body: 'Tạo tài khoản CRM cho nhân viên thương lái rồi phân quyền ngay.',
            },
            {
                element: TABLE,
                title: 'Danh sách nhân viên',
                side: 'top',
                body: '<b>Phân quyền</b> để chọn chức năng và vựa được thấy. <b>Đặt lại mật khẩu</b> khi quên, <b>Khóa</b> khi nghỉ việc.',
            },
        ],
    },

    'crm/team/Permissions': {
        title: 'Phân quyền',
        steps: [
            {
                element: '[data-tour="perm-account"]',
                title: 'Tài khoản',
                side: 'right',
                body: 'Tên, số điện thoại đăng nhập và lần đăng nhập gần nhất.',
            },
            {
                element: '[data-tour="perm-scope"]',
                title: 'Phạm vi vựa',
                side: 'right',
                body: 'Chọn tất cả vựa hay chỉ một số vựa. Nhân viên chỉ thấy số liệu của các vựa được chọn.',
            },
            {
                element: '[data-tour="perm-features"]',
                title: 'Quyền theo chức năng',
                side: 'left',
                body:
                    'Mỗi chức năng chọn Không, Chỉ xem hoặc Được thao tác. Chọn mẫu Thủ kho, Kế toán, Chỉ xem để điền nhanh rồi sửa từng dòng. ' +
                    'Giá vốn và lợi nhuận thương lái bật riêng.',
            },
            {
                element: ACTIONS,
                title: 'Lưu quyền',
                side: 'bottom',
                align: 'end',
                body: 'Quyền mới áp dụng ngay sau khi lưu.',
            },
        ],
    },

    'crm/settings/Index': {
        title: 'Cài đặt',
        steps: [
            {
                element: '[data-tour="settings-sections"]',
                title: 'Cài đặt chung',
                side: 'right',
                align: 'start',
                body:
                    'Giờ chuyển ngày, giờ nhắc vựa chốt ca, giờ báo vựa chưa chốt, hạn và giờ nhắc về giá cho lái, ' +
                    'thời hạn lưu ảnh và video nhận hàng. Áp dụng cho toàn bộ thương lái và các vựa.',
            },
            {
                element: '[data-tour="settings-owner"]',
                title: 'Tài khoản thương lái',
                side: 'top',
                body: 'Đổi mật khẩu của thương lái.',
            },
            {
                element: ACTIONS,
                title: 'Lưu cài đặt',
                side: 'bottom',
                align: 'end',
                body: 'Sửa xong bấm Lưu cài đặt; Hoàn lại để bỏ các thay đổi chưa lưu.',
            },
        ],
    },

    'crm/account/Index': {
        title: 'Tài khoản của tôi',
        steps: [
            {
                element: '[data-tour="account-info"]',
                title: 'Thông tin',
                side: 'right',
                align: 'start',
                body: 'Họ tên và số điện thoại dùng để đăng nhập CRM.',
            },
            {
                element: '[data-tour="account-password"]',
                title: 'Đăng nhập và mật khẩu',
                side: 'top',
                body: 'Đổi mật khẩu. Nên đổi ngay mật khẩu được cấp lúc đầu.',
            },
            {
                element: ACTIONS,
                title: 'Lưu thay đổi',
                side: 'bottom',
                align: 'end',
                body: 'Sửa thông tin xong bấm Lưu thay đổi.',
            },
        ],
    },
};
