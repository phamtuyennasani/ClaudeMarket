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
type Hint = { id: number | null; exact: boolean };
type MemoryField = 'product' | 'supplier' | 'packaging';
type LineMemory = {
    ticket: string;
    words: Partial<Record<MemoryField, string>>;
    product?: Hint;
    supplier?: Hint;
    packaging?: Record<number, Hint>;
};
type RawItem = {
    memory?: LineMemory;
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

// Giữ mã xem lại trong RAM tối đa 10 phút, không lưu vào trình duyệt hay lịch sử.
export type ReviewCopy = {
    token: string;
    summary: string[];
    learning?: string[];
    sample?: { title: string; lines: string[]; alerts: string[] };
};
export const activeReviews = new Map<string, ReviewCopy>();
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
    if (
        path === 'review' &&
        input &&
        typeof input === 'object' &&
        'nonce' in input &&
        'tool' in input &&
        data?.token &&
        !/password|account|settings|bank|team|staff|receipt_create/.test(
            String(input.tool),
        )
    ) {
        const nonce = String(input.nonce);
        activeReviews.set(nonce, data);
        window.setTimeout(() => {
            if (activeReviews.get(nonce) === data) activeReviews.delete(nonce);
        }, 600000);
    }
    if (
        path === 'confirm' &&
        input &&
        typeof input === 'object' &&
        'token' in input
    )
        for (const [id, v] of activeReviews)
            if (v.token === input.token) activeReviews.delete(id);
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

export function sameProduct(name?: string, other?: string) {
    const canonical = (s?: string) =>
        s?.trim().replace(/^su$|^susu(?=\s|$)/iu, 'Su su');
    return sameName(canonical(name), canonical(other));
}

// Nếu trùng ngữ cảnh, ưu tiên lần sửa đã xác nhận. Không tự chọn khi một cách ghi có nhiều nghĩa.
function recall<T extends { id: number }>(
    items: T[],
    current?: T,
    hint?: Hint,
) {
    if (!hint) return current;
    if (!hint.id) return undefined;
    if (!hint.exact && current) return current;
    return items.find((item) => item.id === hint.id);
}

export function matchedPack(
    packs: (Pack & { id: number })[],
    packaging?: string,
    hint?: Hint,
) {
    const current = packaging
        ? only(
              packs.filter((k) =>
                  [norm(k.label), norm(k.unit_name)].includes(norm(packaging)),
              ),
          )
        : undefined;
    return recall(packs, current, hint)?.id ?? null;
}

// Ưu tiên mã riêng có cả dấu sơn khi danh mục có đúng tên.
function catalogProduct(o: Options, item: RawItem) {
    if (!item.product) return undefined;
    if (item.marking) {
        const marked = only(
            o.products.filter((p) =>
                sameProduct(p.name, item.product + ' ' + item.marking),
            ),
        );
        if (marked) return marked;
    }
    return only(o.products.filter((p) => sameProduct(p.name, item.product)));
}

export function receiptProduct(o: Options, item: RawItem) {
    return recall(o.products, catalogProduct(o, item), item.memory?.product);
}

export function linePack(
    o: Options,
    productId: number | null,
    source: RawItem,
) {
    if (!productId) return null;
    const packs = o.products.find((p) => p.id === productId)?.packagings ?? [];
    return matchedPack(
        packs,
        source.packaging,
        source.memory?.packaging?.[productId],
    );
}

export function supplierMatches(o: Options, name?: string) {
    if (!name?.trim()) return [];
    const code = o.suppliers.filter((s) => sameName(s.code, name));
    if (code.length) return code;
    // Chỉ bỏ tiền tố, không dùng một phần tên hoặc tên không dấu để tự chọn vườn.
    const short = (s: string) =>
        s
            .normalize('NFC')
            .trim()
            .replace(/\s+/g, ' ')
            .replace(/^(?:nhà vườn|vườn|nhà cung cấp|ncc) /iu, '');
    const exact = o.suppliers.filter((s) => sameName(s.name, name));
    if (!sameName(short(name), name) && exact.length) return exact;
    return o.suppliers.filter((s) => sameName(short(s.name), short(name)));
}

export function receiptSupplier(o: Options, name?: string) {
    return only(supplierMatches(o, name));
}

export function receiptLine(o: Options, item: RawItem = {}, supplier?: string) {
    const source = { ...item, supplier: item.supplier || supplier };
    const product = receiptProduct(o, source);
    const matches = supplierMatches(o, source.supplier);
    const hint = source.memory?.supplier;
    const provider =
        matches.length > 1 && !hint?.exact
            ? undefined
            : recall(o.suppliers, only(matches), hint);
    const packaging = linePack(o, product?.id ?? null, source);
    return {
        key: crypto.randomUUID(),
        source,
        product_id: product?.id ?? null,
        supplier_id: provider?.id ?? null,
        packaging_id: packaging,
        initial: {
            product: product?.id ?? null,
            supplier: provider?.id ?? null,
            packaging,
        },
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
        remember: true,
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

export function payload(tool: Action, form: Form, options: Options) {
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
        case 'receipt_create': {
            const changes = form.remember
                ? learningChoices(form, options)
                : new Map();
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
                    ...(changes.has(l.key)
                        ? { learn: changes.get(l.key) }
                        : {}),
                    expected_qty: l.expected_qty,
                    default_sale_price: l.default_sale_price,
                    bao_price: l.bao_price,
                    ...(options.cost ? { cost_price: l.cost_price } : {}),
                    note: l.note,
                })),
            };
        }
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

type Learning = { ticket: string; fields: MemoryField[] };

// Giữ các dòng cùng nhóm để phát hiện một cách gọi được sửa thành nhiều đích khác nhau.
export function learningChoices(form: Form, o: Options) {
    const groups = new Map<
        string,
        { changed: boolean; lines: ReceiptLine[]; field: MemoryField }
    >();
    for (const line of form.lines) {
        const words = line.source.memory?.words;
        if (!words) continue;
        for (const field of ['product', 'supplier', 'packaging'] as const) {
            if (!words[field] || !line[`${field}_id`]) continue;
            const context =
                field === 'supplier' ? words.product : words.supplier;
            const key = JSON.stringify([
                field,
                words[field],
                context,
                field === 'packaging' ? line.product_id : null,
            ])
                .normalize('NFC')
                .toLocaleLowerCase('vi');
            const group = groups.get(key) ?? {
                changed: false,
                lines: [] as ReceiptLine[],
                field,
            };
            const initial =
                field === 'packaging' &&
                line.product_id !== line.initial.product
                    ? linePack(o, line.product_id, line.source)
                    : line.initial[field];
            if (line[`${field}_id`] !== initial) group.changed = true;
            group.lines.push(line);
            groups.set(key, group);
        }
    }
    const changes = new Map<string, Learning>();
    for (const group of groups.values()) {
        if (!group.changed) continue;
        for (const line of group.lines) {
            const ticket = line.source.memory?.ticket;
            if (!ticket) continue;
            const change = changes.get(line.key) ?? {
                ticket,
                fields: [] as MemoryField[],
            };
            change.fields.push(group.field);
            changes.set(line.key, change);
        }
    }
    return changes;
}

export function recalledItems(form: Form, o: Options) {
    const result: string[] = [];
    form.lines.forEach((line, i) => {
        const memory = line.source.memory;
        if (!memory) return;
        const product = o.products.find((p) => p.id === line.product_id);
        const supplier = o.suppliers.find((s) => s.id === line.supplier_id);
        const pack = product?.packagings.find(
            (p) => p.id === line.packaging_id,
        );
        const add = (field: MemoryField, label?: string) => {
            if (label)
                result.push(
                    `Dòng ${i + 1} · “${memory.words[field]}” → ${label}`,
                );
        };
        if (product && memory.product?.id === product.id)
            add('product', product.name);
        if (supplier && memory.supplier?.id === supplier.id)
            add('supplier', supplier.code + ' · ' + supplier.name);
        if (pack && product && memory.packaging?.[product.id]?.id === pack.id)
            add('packaging', pack.label + ' · ' + product.name);
    });
    return result;
}
