import { fold } from '@/lib/format';
import { xsrfToken } from '@/lib/push';

export const titles = {
    receipt_create: 'Lập phiếu nhập',
    product_create: 'Thêm sản phẩm',
    supplier_create: 'Thêm nhà cung cấp',
    customer_create: 'Thêm khách hàng',
    announcement_send: 'Soạn thông báo',
};
export type Action = keyof typeof titles;
type Pack = { label: string; unit_name: string; base_qty: number | string };
type RawItem = {
    unclear?: ('supplier' | 'product' | 'packaging' | 'quantity' | 'price')[];
    base_product?: string;
    variant?: string;
    marking?: string;
    source?: string;
    product?: string;
    supplier?: string;
    packaging?: string;
    quantity?: number;
    note?: string;
    default_sale_price?: number;
    bao_price?: number;
    cost_price?: number;
};
export type Fields = {
    name?: string;
    base_unit?: string;
    note?: string;
    packagings?: Pack[];
    stall?: string;
    receipt_date?: string;
    supplier?: string;
    lines?: RawItem[];
    warnings?: string;
    title?: string;
    body?: string;
    stalls?: string[];
    all_stalls?: boolean;
    phone?: string;
    address?: string;
};
export type Draft = { tool: Action; fields: Fields };
export type Options = {
    stalls: { id: number; name: string; code: string }[];
    products: {
        id: number;
        name: string;
        base_unit: string;
        packagings: (Pack & { id: number })[];
    }[];
    suppliers: { id: number; name: string; code: string }[];
    tools: Action[];
    cost: boolean;
    today: string;
};
export type Saved = {
    id: number;
    message: string;
    source: string;
    drafts?: { id: number; code: string; source: string }[];
};

export async function assistantRequest<T>(
    path: string,
    input?: unknown,
): Promise<T> {
    const url = path === 'ask' ? '/reports/ask' : '/reports/assistant/' + path;
    const response = await fetch(url, {
        method: input ? 'POST' : 'GET',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            'Content-Type': 'application/json',
        },
        credentials: 'same-origin',
        body: input ? JSON.stringify(input) : undefined,
    });
    const data = response.headers
        .get('content-type')
        ?.includes('application/json')
        ? await response.json()
        : null;
    if (!response.ok || !data || response.redirected) {
        if (response.status === 403)
            throw new Error('Bạn không có quyền thao tác này.');
        if (response.status === 429)
            throw new Error('Bạn đợi một chút rồi thử lại nhé.');
        if (data?.errors)
            throw new Error(
                Object.values(data.errors).flat().slice(0, 4).join('\n'),
            );
        if (typeof data?.message === 'string' && response.status < 500)
            throw new Error(data.message);
        throw new Error(
            'Chưa nhận được kết quả từ CRM. Kiểm tra lại trước khi thử tiếp.',
        );
    }
    return data;
}

function only<T>(items: T[]): T | undefined {
    return items.length === 1 ? items[0] : undefined;
}
function norm(s?: string) {
    return fold(s).replace(/\s+/g, ' ');
}
export function stallId(o: Options, raw?: string) {
    const key = norm(raw);
    return only(
        o.stalls.filter((s) =>
            [
                norm(s.code),
                norm(s.name),
                'vua ' + norm(s.code),
                'sap ' + norm(s.code),
            ].includes(key),
        ),
    )?.id;
}

// Tên riêng có dấu chỉ khớp đúng tên. “Ánh” và “Anh” có thể là hai nhà vườn khác nhau.
export function sameName(name?: string, other?: string) {
    const key = (s?: string) =>
        s?.normalize('NFC').trim().toLocaleLowerCase('vi').replace(/\s+/g, ' ');
    return !!key(name) && key(name) === key(other);
}

export function matchedPack(
    packs: (Pack & { id: number })[],
    packaging?: string,
) {
    if (!packaging) return null;
    return (
        only(
            packs.filter((k) =>
                [norm(k.label), norm(k.unit_name)].includes(norm(packaging)),
            ),
        )?.id ?? null
    );
}

// Ưu tiên mã riêng có cả dấu sơn khi danh mục có đúng tên.
export function receiptProduct(o: Options, item: RawItem) {
    if (!item.product) return undefined;
    if (item.marking) {
        const marked = only(
            o.products.filter((p) =>
                sameName(p.name, item.product + ' ' + item.marking),
            ),
        );
        if (marked) return marked;
    }
    return only(
        o.products.filter((p) =>
            item.variant
                ? sameName(p.name, item.product)
                : norm(p.name) === norm(item.product),
        ),
    );
}

export function receiptSupplier(o: Options, name?: string) {
    return only(
        o.suppliers.filter(
            (s) => sameName(s.name, name) || sameName(s.code, name),
        ),
    );
}

export function receiptLine(o: Options, item: RawItem = {}, supplier?: string) {
    const source = { ...item, supplier: item.supplier || supplier };
    const product = receiptProduct(o, source);
    const provider = receiptSupplier(o, source.supplier);
    return {
        key: crypto.randomUUID(),
        source,
        product_id: product?.id ?? null,
        supplier_id: provider?.id ?? null,
        packaging_id: matchedPack(product?.packagings ?? [], source.packaging),
        expected_qty: item.quantity ?? '',
        note: item.note ?? '',
        deferPrice: false,
        default_sale_price: item.default_sale_price ?? '',
        bao_price: item.bao_price ?? '',
        cost_price: o.cost ? (item.cost_price ?? '') : '',
    };
}
export type ReceiptLine = ReturnType<typeof receiptLine>;

export function makeForm(o: Options, f: Fields) {
    const ids = f.stalls?.map((s) => stallId(o, s)) ?? [];
    const unmatched = ids.some((id) => !id) || (f.all_stalls && ids.length > 0);
    const lines = f.lines?.length ? f.lines : [{}];
    return {
        name: f.name ?? '',
        base_unit: f.base_unit ?? '',
        note: f.note ?? '',
        phone: f.phone ?? '',
        address: f.address ?? '',
        packagings: f.packagings?.length
            ? f.packagings.map((p) => ({ ...p }))
            : [
                  {
                      label: f.base_unit ?? '',
                      unit_name: f.base_unit ?? '',
                      base_qty: 1,
                  },
              ],
        stall_id: stallId(o, f.stall) ?? null,
        receipt_date: f.receipt_date || (f.lines?.length ? '' : o.today),
        duplicate_handling: '',
        lines: lines.map((item) => receiptLine(o, item, f.supplier)),
        title: f.title ?? '',
        body: f.body ?? '',
        stall_ids: unmatched
            ? []
            : f.all_stalls
              ? o.stalls.map((s) => s.id)
              : [...new Set(ids.filter((id): id is number => !!id))],
        unmatched,
    };
}
export type Form = ReturnType<typeof makeForm>;

export function payload(tool: Action, form: Form, cost: boolean) {
    const {
        name,
        base_unit,
        note,
        phone,
        address,
        packagings,
        stall_id,
        receipt_date,
        lines,
        title,
        body,
        stall_ids,
    } = form;
    switch (tool) {
        case 'receipt_create':
            return {
                stall_id,
                receipt_date,
                ...(form.duplicate_handling
                    ? { duplicate_handling: form.duplicate_handling }
                    : {}),
                note,
                lines: lines.map((l) => ({
                    product_id: l.product_id,
                    supplier_id: l.supplier_id,
                    packaging_id: l.packaging_id,
                    expected_qty: l.expected_qty,
                    default_sale_price: l.default_sale_price,
                    bao_price: l.bao_price,
                    ...(cost ? { cost_price: l.cost_price } : {}),
                    note: l.note,
                })),
            };
        case 'product_create':
            return { name, base_unit, note, packagings };
        case 'announcement_send':
            return { title, body, stall_ids };
        case 'customer_create':
            return { name, phone, note, stall_id };
        case 'supplier_create':
            return { name, phone, address, note };
    }
}
