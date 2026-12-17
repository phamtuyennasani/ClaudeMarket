import { fold, money, qty } from '@/lib/format';
import {
    assistantRequest,
    linePack,
    matchedPack,
    receiptSupplier,
    sameProduct,
    supplierMatches,
    stallId,
} from './assistantDraft';
import type { Form, Options, ReceiptLine } from './assistantDraft';

export type ReceiptReply = {
    placeholder: string;
    respond: (answer: string) => Promise<void>;
};
type Field =
    | 'supplier'
    | 'product'
    | 'packaging'
    | 'quantity'
    | 'price'
    | 'stall'
    | 'receipt_date'
    | 'duplicate_handling';
type Question = {
    field: Field;
    prompt: string;
    placeholder: string;
    line?: ReceiptLine;
    index?: number;
    missingProduct?: boolean;
};
type Choice = { label: string; value: number | string };
const priceLabels = {
    default_sale_price: 'Giá bán',
    bao_price: 'Giá báo',
    cost_price: 'Giá vốn',
};
export function needsPrice(line: ReceiptLine) {
    return (
        line.source.unclear?.includes('price') &&
        !line.deferPrice &&
        line.default_sale_price === '' &&
        line.bao_price === '' &&
        line.cost_price === ''
    );
}

// Tính lại sau mỗi lần trả lời hoặc sửa tay. Ưu tiên chữ mờ trước các tên cần đối chiếu danh mục.
export function nextQuestion(
    form: Form,
    o: Options,
    duplicate: boolean,
): Question | undefined {
    const pending: Question[] = [];
    for (const [i, line] of form.lines.entries()) {
        const { source } = line;
        const product =
            o.products.find((p) => p.id === line.product_id)?.name ||
            source.product;
        const part = [
            line.expected_qty &&
                qty(Number(line.expected_qty), source.packaging),
            product,
        ]
            .filter(Boolean)
            .join(' ');
        const row = { line, index: i + 1 };
        if (!Number(line.expected_qty))
            return {
                ...row,
                field: 'quantity',
                prompt: `Bạn cho mình số lượng chính xác của ${product || 'phần hàng này'} nhé?`,
                placeholder: 'Nhập số lượng của phần này…',
            };
        if (!line.product_id && !product)
            return {
                ...row,
                field: 'product',
                prompt: source.unclear?.includes('supplier')
                    ? 'Mình chưa tách rõ tên hàng và nhà vườn. Bạn chọn riêng sản phẩm trước nhé?'
                    : 'Phần này là sản phẩm nào, thuộc loại gì bạn nhỉ?',
                placeholder: 'Tên sản phẩm kèm loại…',
            };
        if (!line.product_id) {
            const missingProduct = !o.products.some((p) =>
                sameProduct(p.name, product),
            );
            const canAdd = o.tools.includes('product_create');
            return {
                ...row,
                field: 'product',
                missingProduct,
                prompt: missingProduct
                    ? `Mình chưa thấy “${product}” trong danh mục đang dùng. ${canAdd ? 'Bạn muốn thêm mới hay chọn sản phẩm khác?' : 'Bạn chọn sản phẩm khác hoặc nhờ quản trị viên thêm giúp nhé.'}`
                    : `Mình chưa xác định được đúng sản phẩm cho “${product}”. Bạn chọn giúp mình nhé?`,
                placeholder: 'Tên sản phẩm trong danh mục…',
            };
        }
        if (!line.supplier_id && !source.supplier)
            return {
                ...row,
                field: 'supplier',
                prompt: `${part} này của nhà vườn nào bạn nhỉ?`,
                placeholder: 'Tên hoặc mã nhà cung cấp…',
            };
        if (line.product_id && !line.packaging_id && !source.packaging)
            return {
                ...row,
                field: 'packaging',
                prompt: `Quy cách của ${product} ở dòng này là gì bạn nhỉ?`,
                placeholder: 'Nhập đúng quy cách…',
            };
        if (needsPrice(line))
            return {
                ...row,
                field: 'price',
                prompt: `Với ${product}, bạn cho mình xin loại giá và số tiền mỗi ${source.packaging || 'đơn vị'} nhé?`,
                placeholder: 'Ghi loại giá và số tiền…',
            };
        if (!line.supplier_id) {
            const supplier = source.supplier;
            const multiple = supplierMatches(o, supplier).length > 1;
            pending.push({
                ...row,
                field: 'supplier',
                prompt: multiple
                    ? `Có nhiều nhà cung cấp tên “${supplier}”. Bạn chọn đúng vườn cho ${part} nhé?`
                    : `Mình đọc được ${part} của “${supplier}”. Đây là nhà cung cấp nào trong danh mục của bạn?`,
                placeholder: 'Tên hoặc mã nhà cung cấp…',
            });
        }
        if (line.product_id && !line.packaging_id)
            pending.push({
                ...row,
                field: 'packaging',
                prompt: `${product} ghi “${source.packaging}”. Bạn chọn giúp mình đúng quy cách nhé?`,
                placeholder: 'Nhập đúng quy cách…',
            });
    }
    if (pending.length) return pending[0];
    if (!form.stall_id)
        return {
            field: 'stall',
            prompt: 'Vựa nào nhận chuyến hàng này bạn nhỉ?',
            placeholder: 'Tên hoặc mã vựa nhận hàng…',
        };
    if (!form.receipt_date)
        return {
            field: 'receipt_date',
            prompt: 'Bạn muốn ghi ngày nhập là ngày nào?',
            placeholder: 'Hôm nay hoặc ngày nhập cụ thể…',
        };
    if (duplicate && !form.duplicate_handling)
        return {
            field: 'duplicate_handling',
            prompt: 'Một số phần trùng sản phẩm và nhà cung cấp. Bạn muốn gộp khi cùng quy cách và giá hay tách phiếu riêng?',
            placeholder: 'Gộp hay tách phiếu…',
        };
}

function packs(o: Options, q: Question) {
    return (
        o.products.find((p) => p.id === q.line?.product_id)?.packagings ?? []
    );
}

export function replyChoices(q: Question, o: Options): Choice[] {
    switch (q.field) {
        case 'packaging':
            return packs(o, q).map((k) => ({ label: k.label, value: k.id }));
        case 'supplier':
        case 'stall': {
            const matches = supplierMatches(o, q.line?.source.supplier);
            const list =
                q.field === 'stall'
                    ? o.stalls
                    : [
                          ...matches,
                          ...o.suppliers.filter((s) => !matches.includes(s)),
                      ];
            return list.map((s) => ({
                label: s.code + ' · ' + s.name,
                value: s.id,
            }));
        }
        case 'product':
            return o.products.map((p) => ({
                label: p.name + ' · ' + p.base_unit,
                value: p.id,
            }));
        case 'receipt_date':
            return [
                {
                    label:
                        'Hôm nay · ' + o.today.split('-').reverse().join('/'),
                    value: o.today,
                },
            ];
        case 'price':
            return [{ label: 'Bổ sung giá sau', value: 'later' }];
        case 'duplicate_handling':
            return [
                {
                    label: 'Gộp khi cùng quy cách và giá',
                    value: 'combine_equal',
                },
                { label: 'Tách phiếu riêng', value: 'separate' },
            ];
        default:
            return [];
    }
}

// Chỉ đối chiếu với danh sách đang được phép xem. Không chấp nhận ID do AI cung cấp.
function resolve(q: Question, o: Options, text: string) {
    switch (q.field) {
        case 'supplier':
            return receiptSupplier(o, text)?.id;
        case 'stall':
            return stallId(o, text);
        case 'packaging':
            return matchedPack(packs(o, q), text);
        case 'product': {
            const matches = o.products.filter((p) => sameProduct(p.name, text));
            return matches.length === 1 ? matches[0].id : null;
        }
        case 'quantity':
            return /^\d{1,7}([.,]\d{1,3})?$/.test(text)
                ? Number(text.replace(',', '.'))
                : null;
        case 'receipt_date':
            return fold(text) === 'hom nay' ? o.today : null;
    }
}
export type Answer = {
    value: string | number;
    label: string;
    price?: keyof typeof priceLabels;
};
export async function readReply(
    q: Question,
    o: Options,
    text: string,
): Promise<Answer | { unmatched: string } | { openProduct: true } | undefined> {
    let value = resolve(q, o, text);
    if (value == null) {
        const response = await assistantRequest<{
            kind: string;
            fields: Record<string, string | number | boolean>;
        }>('ask', { question: text, clarify: q.field });
        if (
            response.kind !== 'receipt_answer' ||
            Object.keys(response.fields).length !== 1
        )
            return;
        const [key, field] = Object.entries(response.fields)[0];
        if (
            key === 'open_product_draft' &&
            field === true &&
            q.field === 'product' &&
            o.tools.includes('product_create')
        )
            return { openProduct: true };
        if (typeof field === 'boolean') return;
        if (
            q.field === 'price' &&
            Object.hasOwn(priceLabels, key) &&
            typeof field === 'number' &&
            (key !== 'cost_price' || o.cost)
        ) {
            const price = key as keyof typeof priceLabels;
            return {
                price,
                value: field,
                label: priceLabels[price] + ' ' + money(field),
            };
        }
        if (key !== q.field) return;
        if (
            q.field === 'quantity' ||
            q.field === 'receipt_date' ||
            q.field === 'duplicate_handling'
        )
            value = field;
        else if (typeof field === 'string') {
            value = resolve(q, o, field);
            if (
                value == null &&
                (q.field === 'supplier' || q.field === 'product') &&
                field.trim()
            ) {
                const exists =
                    q.field === 'supplier'
                        ? supplierMatches(o, field).length > 0
                        : o.products.some((p) => sameProduct(p.name, field));
                if (!exists) return { unmatched: field.trim() };
            }
        }
    }
    if (q.field === 'quantity') {
        if (
            typeof value !== 'number' ||
            value < 0.001 ||
            value > 1000000 ||
            Number(value.toFixed(3)) !== value
        )
            return;
        return { value, label: qty(value, q.line?.source.packaging) };
    }
    if (q.field === 'receipt_date' && typeof value === 'string') {
        return { value, label: value.split('-').reverse().join('/') };
    }
    return replyChoices(q, o).find((x) => x.value === value);
}

// Chỉ cập nhật mục đang hỏi trong bản soạn.
export function fillReply(form: Form, o: Options, q: Question, answer: Answer) {
    const { line, field } = q;
    const { value } = answer;
    if (field === 'stall') form.stall_id = Number(value);
    else if (field === 'receipt_date' || field === 'duplicate_handling')
        form[field] = String(value);
    else if (line) {
        if (field === 'product') {
            line.product_id = Number(value);
            line.packaging_id = linePack(o, line.product_id, line.source);
        } else if (field === 'supplier') line.supplier_id = Number(value);
        else if (field === 'packaging') line.packaging_id = Number(value);
        else if (field === 'quantity') line.expected_qty = Number(value);
        else if (answer.price) line[answer.price] = Number(value);
        else if (field === 'price' && value === 'later') line.deferPrice = true;
    }
}
