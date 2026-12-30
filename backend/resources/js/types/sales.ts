import type { StallRef } from './crm';

// Đơn bán ở trang Đơn bán, ngăn Sửa đơn và ngăn Khách trả hàng.

export type PaymentMethod = 'cash' | 'transfer';

/** Ảnh chứng minh thanh toán vựa thêm ở app cho một đơn hoặc một lần thu nợ. */
export type PaymentProof = {
    id: number;
    url: string;
    width: number | null;
    height: number | null;
    created_at: string;
    uploaded_by: string | null;
};

export type SaleRow = {
    id: number;
    code: string;
    shift_id: number;
    created_at: string;
    edited_at: string | null;
    /** Tăng mỗi lần sửa; gửi lại khi lưu để không ghi đè lần sửa ở máy khác. */
    revision: number;
    /** Giờ máy lúc vựa bán khi mất mạng (đơn gửi bù); null là gửi ngay lúc bán. */
    offline_at: string | null;
    /** Ghi chú vựa nhập lúc tạo đơn. */
    note: string | null;
    seller: { id: number; name: string } | null;
    customer_id: number | null;
    customer_label: string;
    lines_count: number;
    total_amount: number;
    paid_amount: number;
    debt_amount: number;
    cash_given: number | null;
    change_amount: number | null;
    payment_status: string;
    payment_status_label: string;
    payment_method: PaymentMethod;
    payment_method_label: string;
    returned_amount: number;
    has_returns: boolean;
    /** Số món chưa chốt giá (0đ); lớn hơn 0 thì phải nhập giá trước khi chốt ca. */
    unpriced_lines_count: number;
    /** Số ảnh chứng minh thanh toán vựa đã thêm. */
    proofs_count: number;
    stall: StallRef | null;
    work_date: string | null;
    /** "Ca ngày 15/12", "Ca sáng 15/12"; chỉ có ở chi tiết đơn. */
    shift_label?: string;
};

export type SaleLine = {
    id: number;
    lot_id: number;
    lot_received_at: string | null;
    /** Tồn của lô theo đơn vị gốc, chưa cộng phần đơn này đang giữ. */
    lot_remaining_qty: number | null;
    product_name: string;
    supplier_name: string | null;
    packaging_label: string;
    unit_name: string;
    /** Một đơn vị bán bằng bao nhiêu đơn vị gốc. */
    unit_base_qty: number;
    quantity: number;
    unit_price: number;
    amount: number;
    returned_quantity: number;
    returned_amount: number;
    returnable_quantity: number;
};

export type SaleReturn = {
    id: number;
    shift_id: number;
    created_at: string;
    total_amount: number;
    debt_offset_amount: number;
    cash_refund_amount: number;
    note: string | null;
    user_name: string | null;
    shift_label: string;
};

export type SaleAmounts = {
    total_amount: number;
    paid_amount: number;
    debt_amount: number;
    cash_given: number | null;
    payment_method: string | null;
};

/** Một món đổi trong lần sửa đơn: món thêm mới không có số trước, món bị bỏ không có số sau. */
export type SaleLineChange = {
    product_name: string;
    packaging_label: string;
    unit_name: string;
    quantity_before: number | null;
    quantity_after: number | null;
    price_before: number | null;
    price_after: number | null;
};

/** Một lần sửa đơn: ai sửa, lúc nào, món nào đổi, số tiền của đơn trước và sau. */
export type SaleEdit = {
    id: number;
    at: string;
    user_name: string | null;
    before: SaleAmounts | null;
    after: SaleAmounts | null;
    lines_added: number;
    lines_removed: number;
    line_changes: SaleLineChange[];
    /** Lý do thương lái nhập khi sửa trên CRM; vựa sửa trên app thì không có. */
    reason: string | null;
    payment_corrected: boolean;
    extra_cash: number;
    cash_refund: number;
    debt_offset: number;
};

export type SaleDetail = SaleRow & {
    proofs: PaymentProof[];
    customer: {
        id: number;
        name: string;
        initials: string;
        phone: string | null;
        debt_balance: number;
    } | null;
    shift_status: string;
    /** Người xem là thương lái và vựa còn hoạt động. */
    can_act: boolean;
    /** Ca còn mở và đơn chưa có trả hàng. */
    can_edit: boolean;
    /** Còn hàng chưa trả, ở mọi ca. */
    can_return: boolean;
    lines: SaleLine[];
    returns: SaleReturn[];
    edits: SaleEdit[];
};

/** Một cách bán của lô: theo quy cách nhập, theo quy cách khác, hoặc theo đơn vị gốc. */
export type SaleOption = {
    packaging_id: number | null;
    label: string;
    unit_name: string;
    base_qty: number;
    suggested_price: number | null;
    max_quantity: number;
    is_lot_packaging: boolean;
    /** Cách bán chọn sẵn: quy cách nhập, hoặc quy cách mới khi lô đã phân lại hết. */
    is_default: boolean;
    is_base_unit: boolean;
};

/** Lô còn hàng của vựa, để thêm món vào đơn. */
export type SaleLot = {
    id: number;
    product_name: string;
    supplier_name: string | null;
    received_at: string | null;
    sale_options: SaleOption[];
};
