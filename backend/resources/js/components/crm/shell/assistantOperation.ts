import { fold } from '@/lib/format';

type Scalar = string | number | boolean | null;
export type Row = Record<string, Scalar | Scalar[]>;
export type Values = Record<string, Scalar | Scalar[] | Row[]>;
export type Column = {
    key: string;
    label: string;
    type: string;
    required?: boolean;
    options: Record<string, string>;
    packs?: Record<string, [number, number, string, string]>;
    units?: string[];
    lineUnits?: Record<string, string[]>;
};
export type Field = Column & {
    columns?: Column[];
    empty?: Row;
    max?: number;
    min?: number;
};
export type Task = {
    operation: string;
    query?: string;
    stall?: string;
    target?: string;
    fields?: Row;
    lines?: Row[];
};
export type Form = {
    title: string;
    target: string | null;
    choose: boolean;
    label: string;
    revision: string;
    fields: Field[];
    defaults: Values;
    info: string[];
};
export type List = {
    title: string;
    candidates: { id: string; label: string }[];
    more: boolean;
};
export type Done = { message: string; status?: string; secret?: string };

function match(name: string, options: Record<string, string>) {
    const matches = Object.keys(options).filter((key) =>
        options[key].split(' · ').some((s) => fold(s) === fold(name)),
    );
    return matches.length === 1 ? matches[0] : undefined;
}

// Chỉ điền gợi ý ở ô thường. Mật khẩu, khóa, tài khoản nhận tiền và phân quyền do admin tự nhập.
export function suggest(task: Task, form: Form): string[] {
    const values = form.defaults;
    const warnings: string[] = [];
    if (task.operation === 'team_authorize' || task.operation.startsWith('ai_'))
        return warnings;
    for (const [key, raw] of Object.entries(task.fields ?? {})) {
        const field = form.fields.find((f) => f.key === key);
        if (key === 'reason' && task.operation === 'adjust_stock') {
            values.note = raw;
            continue;
        }
        if (
            !field ||
            ['table', 'multi', 'fixed', 'password'].includes(field.type) ||
            key.startsWith('bank_')
        )
            continue;
        if (
            field.type === 'select' &&
            !Object.hasOwn(field.options, String(raw))
        )
            continue;
        if (
            field.units &&
            task.fields?.unit &&
            !field.units.some(
                (u) => fold(u) === fold(String(task.fields?.unit)),
            )
        ) {
            warnings.push(
                'Đơn vị trong tin nhắn khác quy cách lô. Mình chưa điền số, bạn kiểm tra lại nhé.',
            );
            values[key] = null;
            continue;
        }
        values[key] = raw;
    }
    if (task.operation === 'sale_create') {
        const customers =
            form.fields.find((f) => f.key === 'customer_id')?.options ?? {};
        if (task.fields?.customer) {
            const customer = match(String(task.fields.customer), customers);
            if (customer) values.customer_id = customer;
            else
                warnings.push(
                    'Mình chưa xác định đúng khách. Bạn chọn lại trước khi ghi sổ nhé.',
                );
        }
        const table = form.fields.find((f) => f.key === 'lines');
        const options =
            table?.columns?.find((c) => c.key === 'pick')?.options ?? {};
        if (task.lines?.length)
            values.lines = task.lines.map((item) => {
                const pairs = Object.entries(options).filter(([, v]) => {
                    const [name, supplier, unit] = v.split(' · ');
                    return (
                        item.product &&
                        fold(String(item.product)) === fold(name) &&
                        (!item.supplier ||
                            fold(String(item.supplier)) === fold(supplier)) &&
                        item.packaging &&
                        fold(String(item.packaging)) === fold(unit)
                    );
                });
                if (pairs.length !== 1)
                    warnings.push(
                        'Bạn chọn đúng lô và đơn vị của ' +
                            String(item.product ?? 'mặt hàng') +
                            ' nhé.',
                    );
                return {
                    pick: pairs.length === 1 ? pairs[0][0] : null,
                    quantity: item.quantity ?? null,
                    unit_price: item.unit_price ?? null,
                };
            });
        return warnings;
    }
    const place = form.fields.find((f) => f.key === 'stall_id');
    if (place && task.stall && !form.target) {
        const id = match(task.stall, place.options);
        if (id) values.stall_id = id;
        else warnings.push('Chọn lại vựa ' + task.stall + '.');
    }
    const lines = form.fields.find((f) => f.key === 'lines');
    const rows = values.lines as Row[] | undefined;
    if (!lines?.columns || !rows) return warnings;
    const cols = lines.columns;
    const field = cols.find((c) =>
        ['line_id', 'lot_id', 'product_id'].includes(c.key),
    );
    const assigned = new Set<Row>();
    for (const item of task.lines ?? []) {
        const product = String(item.product ?? '');
        const supplier = String(item.supplier ?? '');
        const found = rows.filter((row) => {
            if (!field) return false;
            const label = field.options[String(row[field.key])];
            const name = label?.split(' · ')[0];
            const provider =
                cols.find((c) => c.key === 'supplier_id')?.options[
                    String(row.supplier_id)
                ] ?? label?.split(' · ')[1];
            return (
                (product ? fold(name) === fold(product) : rows.length === 1) &&
                (!supplier || fold(provider) === fold(supplier))
            );
        });
        if (found.length !== 1 || assigned.has(found[0])) {
            warnings.push(
                'Chưa ghép được dòng ' +
                    (product || 'không rõ tên') +
                    ' với dữ liệu CRM. Bạn đối chiếu và điền tay nhé.',
            );
            continue;
        }
        const row = found[0];
        assigned.add(row);
        const pack = cols.find((c) => c.packs)?.packs?.[
            String(row.packaging_id)
        ];
        const units =
            field?.lineUnits?.[String(row[field.key])] ?? pack?.slice(2);
        if (
            item.packaging &&
            units &&
            !units.some((u) => fold(String(u)) === fold(String(item.packaging)))
        ) {
            warnings.push(
                'Đơn vị của ' +
                    product +
                    ' khác quy cách trong CRM. Mình giữ số cũ để bạn kiểm tra lại.',
            );
            continue;
        }
        for (const c of cols) {
            if (!['qty', 'money', 'text'].includes(c.type)) continue;
            const value =
                item[c.key] ??
                (['expected_qty', 'received_qty', 'counted_qty'].includes(c.key)
                    ? item.quantity
                    : undefined);
            if (value !== undefined) row[c.key] = value;
        }
    }
    return warnings;
}
