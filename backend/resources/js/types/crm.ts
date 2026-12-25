// Kiểu dữ liệu dùng chung giữa các trang CRM. Tên trường theo đúng dữ liệu controller trả về.

export type StallRef = {
    id: number;
    code: string;
    name: string;
};

export type PageMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type Paged<T> = {
    data: T[];
    meta: PageMeta;
};

export type Option = {
    id: number;
    name: string;
};

export type SupplierOption = Option & {
    code: string;
    is_active: boolean;
};

export type PackagingOption = {
    id: number;
    label: string;
    unit_name: string;
    base_qty: number;
};

export type ProductOption = Option & {
    base_unit: string;
    is_active: boolean;
    packagings: PackagingOption[];
};

/** Tông màu của nhãn trạng thái. */
export type Tone =
    | 'ok'
    | 'teal'
    | 'info'
    | 'warn'
    | 'amber'
    | 'danger'
    | 'violet'
    | 'idle';

export type ReceiptStatus =
    | 'draft'
    | 'waiting'
    | 'short'
    | 'received'
    | 'completed'
    | 'cancelled';

export type ActivityRow = {
    id: number;
    action: string;
    action_label: string;
    group: string;
    kind: string | null;
    text: string | null;
    user: { id: number; name: string; is_stall_staff: boolean } | null;
    stall: StallRef | null;
    subject_type: string | null;
    subject_id: number | null;
    target: string | null;
    before: string | null;
    after: string | null;
    created_at: string;
};

/** Quy cách riêng của một lô, có sau khi phân lại hàng. */
export type LotPackaging = {
    id: number;
    label: string;
    unit_name: string;
    base_qty: number;
    sale_price: number | null;
    remaining_units: number;
};

/** Một lần phân lại hàng của lô: bỏ phần hư và (hoặc) đóng sang quy cách khác. */
export type LotRepack = {
    id: number;
    created_at: string;
    before_qty: number;
    spoiled_qty: number;
    after_qty: number;
    packaging_label: string | null;
    unit_name: string | null;
    sale_price: number | null;
    whole: boolean;
    note: string | null;
    user: string | null;
};

export type LotRow = {
    id: number;
    code: string | null;
    product_id: number;
    product_name: string;
    base_unit: string;
    receipt_id: number | null;
    receipt_code: string | null;
    receipt_status: ReceiptStatus | null;
    received_at: string;
    age_days: number;
    is_aging: boolean;
    packaging: {
        id: number | null;
        label: string;
        unit_name: string;
        base_qty: number;
    };
    stall: StallRef | null;
    supplier_id: number | null;
    supplier_name: string | null;
    received_qty: number;
    received_units: number;
    adjusted_qty: number;
    /** Tổng các lần điều chỉnh chỉ đổi tồn, không nằm trong số thực nhận. */
    stock_only_qty: number;
    net_received_qty: number;
    remaining_qty: number;
    remaining_units: number;
    default_sale_price: number | null;
    /** Quy cách đang bày bán khi phần còn lại đã phân hết sang quy cách khác; null là vẫn bán theo packaging. */
    sale_packaging: LotPackaging | null;
    bao_price: number | null;
    bao_price_locked: boolean;
    sold_qty?: number;
    sold_units?: number;
    sold_amount?: number;
    avg_sale_price?: number | null;
    stall_profit?: number | null;
    shrink_qty?: number;
    /** Phần hao hụt bỏ khi phân lại hàng, tiền của nó đã trừ vào lợi nhuận vựa. */
    spoiled_qty?: number;
    /** Chỉ có khi người xem có quyền giá vốn. */
    cost_price?: number | null;
    hub_profit?: number | null;
};

export type CountLine = {
    lot_id: number;
    lot_code: string | null;
    product_name: string | null;
    base_unit: string | null;
    packaging_label: string | null;
    received_at: string | null;
    book_qty: number;
    counted_qty: number;
    shrink_qty: number;
    note: string | null;
};

/** Hàng hư bỏ khi phân lại hàng, cùng dạng dòng đếm: tồn trước, tồn sau, phần hao hụt. */
export type SpoilLine = CountLine & {
    repack_id: number;
    repacked_to: string | null;
    repacked_at: string;
    repacked_by: string | null;
};

/** Loại ca: cả ngày (vựa 1 ca), ca sáng, ca tối. */
export type ShiftSlot = 'full' | 'morning' | 'night';

export type ShiftRow = {
    id: number;
    work_date: string;
    /** "Ca ngày 15/12", "Ca sáng 15/12", "Ca tối 15/12". Vựa 2 ca có hai ca cùng work_date nên luôn hiện tên này. */
    label: string;
    /** Như label, riêng ca cả ngày ghi gọn "Ca 15/12". Dùng trong bảng. */
    short_label: string;
    slot: ShiftSlot;
    /** Giờ bắt đầu, kết thúc theo lịch; ca cả ngày là null. */
    starts_at: string | null;
    ends_at: string | null;
    /** Từ lúc này thì chốt được. */
    due_at: string;
    status: 'open' | 'closed';
    opened_at: string | null;
    closed_at: string | null;
    closed_by: string | null;
    orders_count: number | null;
    revenue: number | null;
    collected: number | null;
    shrink_qty: number | null;
    /** Hao hụt của ca (đếm thiếu lúc chốt và hàng hư khi phân lại) cộng theo đơn vị gốc; chỉ có ở danh sách ca. */
    shrink_units?: UnitQty[];
    stall: StallRef | null;
    is_due: boolean;
    can_close: boolean;
    /** Thương lái xác nhận ca: null khi ca còn mở, "pending" khi đã chốt và chờ xác nhận. */
    confirm_status: 'pending' | 'confirmed' | null;
    /** Tiền vựa phải nộp về thương lái (tiền báo cáo): tiền đã thu trừ tổng chi của vựa, chụp lúc chốt. */
    due_amount: number | null;
    /** Tổng các khoản vựa chi trong ca, ghi lúc chốt; ca đang mở là 0. */
    expenses_total: number;
    /** Các khoản chi của ca; chỉ có ở trang chi tiết ca. */
    expenses: ShiftExpense[] | null;
    /** Ghi chú của vựa cho cả ca, gửi lúc chốt trên app; ca đang mở là null. */
    close_note: string | null;
    received_amount: number | null;
    /** Thực nhận trừ phải nộp; âm là thiếu. */
    confirm_diff: number | null;
    confirm_note: string | null;
    confirmed_at: string | null;
    confirmed_by: string | null;
    can_confirm: boolean;
};

export type UnitQty = { unit: string; qty: number };

/** Một khoản vựa chi trong ca: bốc xếp, cước xe, lương hoặc khoản khác do vựa đặt tên. */
export type ShiftExpense = {
    id: number;
    kind: 'loading' | 'freight' | 'wage' | 'other';
    name: string;
    amount: number;
    note: string | null;
};

export type CustomerRow = {
    id: number;
    name: string;
    initials: string;
    phone: string | null;
    note: string | null;
    debt_balance: number;
    /** Nợ trước khi dùng CRM, nhập lúc thêm khách; 0 khi không nhập. */
    opening_debt: number;
    /** Khách đã có đơn hoặc lần thu: nợ ban đầu không sửa được nữa. */
    opening_locked?: boolean;
    last_collected_at: string | null;
    is_active: boolean;
    stall: StallRef | null;
};

export type AccountRow = {
    id: number;
    name: string;
    initials: string;
    phone: string | null;
    role: 'admin' | 'wholesale_staff' | 'stall_staff';
    is_active: boolean;
    last_login_at: string | null;
    last_login_device: string | null;
    password_changed_at: string | null;
    created_at: string | null;
    stall?: StallRef | null;
    devices_count?: number;
    is_owner?: boolean;
    template?: string;
    template_label?: string;
    can_view_cost?: boolean;
    stall_scope?: 'all' | 'selected';
    stall_ids?: number[] | null;
    summary?: { act: number; view: number; none: number };
};
