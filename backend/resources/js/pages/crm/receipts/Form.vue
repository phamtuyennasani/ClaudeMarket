<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import Banner from '@/components/crm/Banner.vue';
import Combobox from '@/components/crm/Combobox.vue';
import DateField from '@/components/crm/DateField.vue';
import DetailList from '@/components/crm/DetailList.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { confirm, confirmChoice } from '@/composables/useConfirm';
import { useCrumbs } from '@/composables/useCrumbs';
import { date, dateTime, isoDay, money, qty, time, today } from '@/lib/format';
import {
    IconAlert,
    IconInfo,
    IconPlus,
    IconSend,
    IconTrash,
} from '@/lib/icons';
import { keys } from '@/lib/keys';
import { RECEIPT_STATUS } from '@/lib/status';
import type { ProductOption, ReceiptStatus, SupplierOption } from '@/types';

// T04 Tạo và sửa phiếu nhập hàng. Gõ được hết bằng bàn phím: Tab sang ô kế, Enter thêm dòng mới.

type SavedLine = {
    id: number;
    product_id: number;
    supplier_id: number | null;
    packaging_id: number | null;
    unit_base_qty: number;
    expected_qty: number;
    default_sale_price: number | null;
    bao_price: number | null;
    note: string | null;
    cost_price?: number | null;
};

type Line = {
    key: number;
    id: number | null;
    product_id: number | null;
    supplier_id: number | null;
    packaging_id: number | null;
    unit_base_qty: number | null;
    expected_qty: number | null;
    default_sale_price: number | null;
    bao_price: number | null;
    cost_price: number | null;
    note: string;
};

const props = defineProps<{
    receipt: {
        id: number;
        code: string;
        status: ReceiptStatus;
        status_label: string;
        stall_id: number;
        receipt_date: string;
        note: string | null;
        sent_at: string | null;
        updated_at: string | null;
        lines: SavedLine[];
    } | null;
    products: ProductOption[];
    suppliers: SupplierOption[];
}>();

const page = usePage();
const seesCost = computed(() => page.props.auth.sees_cost);
const isWaiting = computed(() => props.receipt?.status === 'waiting');

useCrumbs(() => [
    { title: 'Nhập hàng' },
    { title: 'Phiếu nhập hàng', href: '/receipts' },
    {
        title:
            props.receipt && isWaiting.value
                ? `Sửa ${props.receipt.code}`
                : 'Tạo phiếu',
    },
]);

let nextKey = 1;

function blank(): Line {
    return {
        key: nextKey++,
        id: null,
        product_id: null,
        supplier_id: null,
        packaging_id: null,
        unit_base_qty: null,
        expected_qty: null,
        default_sale_price: null,
        bao_price: null,
        cost_price: null,
        note: '',
    };
}

/** Giá trị của biểu mẫu lấy từ phiếu đã lưu; luôn có sẵn một dòng trống ở cuối để gõ tiếp. */
function initial() {
    return {
        stall_id: (props.receipt?.stall_id ?? null) as number | null,
        receipt_date: props.receipt?.receipt_date ?? today(),
        note: props.receipt?.note ?? '',
        lines: [
            ...(props.receipt?.lines ?? []).map((line): Line => ({
                key: nextKey++,
                id: line.id,
                product_id: line.product_id,
                supplier_id: line.supplier_id,
                packaging_id: line.packaging_id,
                unit_base_qty: line.unit_base_qty,
                expected_qty: line.expected_qty,
                default_sale_price: line.default_sale_price,
                bao_price: line.bao_price,
                cost_price: line.cost_price ?? null,
                note: line.note ?? '',
            })),
            blank(),
        ],
    };
}

const form = reactive(initial());

const errors = ref<Record<string, string>>({});
const sentKeys = ref<number[]>([]);
const busy = ref(false);
/** Lần bấm gần nhất là gửi cho vựa hay chỉ lưu nháp, để câu báo lỗi nói đúng việc chưa làm được. */
const lastSend = ref(false);
const dirty = ref(false);
const table = ref<HTMLElement | null>(null);

watch(form, () => (dirty.value = true), { deep: true });

const productById = computed(
    () => new Map(props.products.map((p) => [p.id, p])),
);
const supplierById = computed(
    () => new Map(props.suppliers.map((s) => [s.id, s])),
);

const productOptions = computed(() =>
    props.products.map((p) => ({
        id: p.id,
        name: p.name,
        hint: p.is_active
            ? p.packagings.map((k) => k.label).join(', ') || 'Chưa có quy cách'
            : 'Đã ngừng',
        disabled: !p.is_active,
    })),
);

const supplierOptions = computed(() =>
    props.suppliers.map((s) => ({
        id: s.id,
        name: s.name,
        hint: s.is_active ? s.code : `${s.code}, đã ngừng`,
        disabled: !s.is_active,
    })),
);

const filled = computed(() => form.lines.filter((l) => l.product_id !== null));

/** Dòng trùng cặp sản phẩm và nhà cung cấp với một dòng phía trên: trả về số thứ tự dòng đã có. */
function duplicateOf(line: Line): number | null {
    if (line.product_id === null || line.supplier_id === null) {
        return null;
    }

    const index = form.lines.findIndex(
        (other) =>
            other.product_id === line.product_id &&
            other.supplier_id === line.supplier_id,
    );

    return form.lines[index] === line ? null : index + 1;
}

function lineError(line: Line, field: string): string | undefined {
    const index = sentKeys.value.indexOf(line.key);

    return index === -1 ? undefined : errors.value[`lines.${index}.${field}`];
}

function rowMessage(line: Line): string | null {
    const duplicate = duplicateOf(line);

    if (duplicate !== null) {
        return `Trùng sản phẩm và nhà cung cấp với dòng ${duplicate}. Gộp số lượng vào dòng ${duplicate} hoặc đổi nhà cung cấp.`;
    }

    return (
        lineError(line, 'product_id') ??
        lineError(line, 'supplier_id') ??
        lineError(line, 'packaging_id') ??
        lineError(line, 'unit_base_qty') ??
        lineError(line, 'expected_qty') ??
        null
    );
}

function focusCell(row: number, cell: string) {
    void nextTick(() => {
        const el = table.value?.querySelector<HTMLElement>(
            `[data-row="${row}"] [data-cell="${cell}"]`,
        );

        // Ô chọn có tìm kiếm là một nút nằm trong khung; các ô còn lại là input hoặc select.
        (el?.matches('input, select')
            ? el
            : el?.querySelector<HTMLElement>(
                  'button[role="combobox"], input, select',
              )
        )?.focus();
    });
}

function onProduct(line: Line, row: number) {
    const product = productById.value.get(line.product_id ?? 0);
    const only =
        product?.packagings.length === 1 ? product.packagings[0] : null;

    line.packaging_id = only?.id ?? null;
    line.unit_base_qty = only?.base_qty ?? null;

    // Chọn xong sản phẩm ở dòng cuối thì thêm sẵn một dòng trống phía dưới.
    if (row === form.lines.length - 1) {
        form.lines.push(blank());
    }

    focusCell(row, 'supplier');
}

/** Quy cách của sản phẩm trên dòng, cho ô chọn có tìm kiếm; gợi ý là hệ số theo đơn vị gốc. */
function packagingOptions(line: Line) {
    const product = productById.value.get(line.product_id ?? 0);

    return (product?.packagings ?? []).map((k) => ({
        id: k.id,
        name: k.label,
        hint: `${qty(k.base_qty)} ${product?.base_unit ?? ''}`.trim(),
    }));
}

/** Đổi quy cách thì nạp lại hệ số; chọn lại đúng quy cách cũ thì giữ hệ số đã sửa tay. */
function setPackaging(line: Line, id: number | null) {
    if (id === line.packaging_id) {
        return;
    }

    const packaging = productById.value
        .get(line.product_id ?? 0)
        ?.packagings.find((k) => k.id === id);

    line.packaging_id = id;
    line.unit_base_qty = packaging?.base_qty ?? null;
}

function addLine() {
    form.lines.push(blank());
    focusCell(form.lines.length - 1, 'product');
}

function removeLine(row: number) {
    form.lines.splice(row, 1);

    if (form.lines.length === 0) {
        form.lines.push(blank());
    }
}

/** Enter trong một dòng: xuống ô sản phẩm của dòng kế, chưa có thì thêm dòng. */
function onEnter(event: KeyboardEvent, row: number) {
    // Enter trên nút (ô chọn, nút bỏ dòng) là bấm nút đó, không phải xuống dòng.
    if (
        event.defaultPrevented ||
        event.isComposing ||
        (event.target as HTMLElement).closest('button')
    ) {
        return;
    }

    event.preventDefault();

    if (row === form.lines.length - 1) {
        if (form.lines[row].product_id === null) {
            return;
        }

        form.lines.push(blank());
    }

    focusCell(row + 1, 'product');
}

const totals = computed(() => {
    const lines = filled.value;
    const suppliers = new Set(
        lines.map((l) => l.supplier_id).filter((id) => id !== null),
    );
    const withCost = lines.filter((l) => l.cost_price !== null);

    return {
        lines: lines.length,
        products: new Set(lines.map((l) => l.product_id)).size,
        suppliers: [...suppliers].map(
            (id) => supplierById.value.get(id as number)?.name ?? '',
        ),
        base: lines.reduce(
            (sum, l) => sum + (l.expected_qty ?? 0) * (l.unit_base_qty ?? 0),
            0,
        ),
        cost: withCost.reduce(
            (sum, l) => sum + (l.expected_qty ?? 0) * (l.cost_price ?? 0),
            0,
        ),
        withCost: withCost.length,
    };
});

const stats = computed(() => [
    {
        label: 'Số dòng hàng',
        value: `${totals.value.lines} dòng`,
        sub: `${totals.value.products} sản phẩm khác nhau`,
    },
    {
        label: 'Nhà cung cấp',
        value: String(totals.value.suppliers.length),
        sub: totals.value.suppliers.join(', ') || 'Chưa chọn',
    },
    {
        label: 'Tổng quy đổi',
        value: qty(totals.value.base, baseUnit.value ?? undefined),
        sub: 'theo hệ số của từng dòng',
    },
    ...(seesCost.value
        ? [
              {
                  label: 'Giá vốn tạm tính',
                  value: money(totals.value.cost),
                  sub: `${totals.value.withCost} trên ${totals.value.lines} dòng đã có giá vốn`,
              },
          ]
        : []),
]);

/** Đơn vị gốc chung của các dòng đã nhập (chưa có dòng nào thì của cả danh mục); lẫn nhiều đơn vị thì không ghi. */
const baseUnit = computed(() => {
    const used = filled.value
        .map((l) => productById.value.get(l.product_id ?? 0)?.base_unit)
        .filter((unit): unit is string => !!unit);
    const units = new Set(
        used.length > 0 ? used : props.products.map((p) => p.base_unit),
    );

    return units.size === 1 ? [...units][0] : null;
});

/** Các cột của lưới nhập liệu theo bộ mẫu; người không có quyền giá vốn thì bớt một cột giá. */
const cols = computed(
    () =>
        `28px minmax(130px,1.3fr) minmax(140px,1.5fr) minmax(124px,1.2fr) 72px 76px 104px 104px ${seesCost.value ? '104px ' : ''}minmax(90px,1fr) 32px`,
);

/** Dòng đã đủ sản phẩm, nhà cung cấp, quy cách và số lượng. */
function isDone(line: Line): boolean {
    return (
        line.product_id !== null &&
        line.supplier_id !== null &&
        line.packaging_id !== null &&
        (line.expected_qty ?? 0) > 0
    );
}

const progress = computed(() => {
    const done = filled.value.filter(isDone).length;
    const typing = filled.value.length - done;

    return typing > 0
        ? `${done} dòng đã nhập, ${typing} dòng đang nhập`
        : `${done} dòng đã nhập`;
});

/** Các chỗ cần sửa sau một lần lưu không thành, gom lại cho dải báo lỗi ở đầu trang. */
const problems = computed(() => {
    const bag = errors.value;

    if (Object.keys(bag).length === 0) {
        return [];
    }

    const list = [bag.domain, bag.stall_id, bag.receipt_date, bag.lines].filter(
        (text): text is string => !!text,
    );

    form.lines.forEach((line, row) => {
        const message = rowMessage(line);

        if (message) {
            list.push(`Dòng ${row + 1}: ${message}`);
        }
    });

    return list;
});

const subline = computed(() => {
    const receipt = props.receipt;

    if (!receipt) {
        return 'Phiếu mới, chưa lưu. Vựa chỉ thấy phiếu sau khi bấm Gửi cho vựa.';
    }

    if (isWaiting.value) {
        const at = receipt.sent_at
            ? ` lúc ${isoDay(receipt.sent_at) === today() ? time(receipt.sent_at) : dateTime(receipt.sent_at)}`
            : '';

        return `${receipt.code}, đã gửi cho ${stallName.value}${at}, vựa chưa nhận hàng`;
    }

    return receipt.updated_at
        ? `${receipt.code}, lưu lúc ${time(receipt.updated_at)}`
        : receipt.code;
});

const stallName = computed(
    () =>
        (page.props.auth.stalls ?? []).find((s) => s.id === form.stall_id)
            ?.name ?? 'vựa',
);

function payload(send: boolean) {
    const lines = filled.value;
    sentKeys.value = lines.map((l) => l.key);

    return {
        stall_id: form.stall_id,
        receipt_date: form.receipt_date,
        note: form.note.trim() === '' ? null : form.note.trim(),
        send,
        lines: lines.map((l) => ({
            id: l.id,
            product_id: l.product_id,
            supplier_id: l.supplier_id,
            packaging_id: l.packaging_id,
            unit_base_qty: l.unit_base_qty,
            expected_qty: l.expected_qty,
            default_sale_price: l.default_sale_price,
            bao_price: l.bao_price,
            ...(seesCost.value ? { cost_price: l.cost_price } : {}),
            note: l.note.trim() === '' ? null : l.note.trim(),
        })),
    };
}

// Đang gửi hoặc đã quyết định rời trang thì không hỏi lại "Rời trang mà chưa lưu?".
// Phải đặt trước khi gọi router: Inertia phát sự kiện 'before' trước onStart, đặt trong onStart thì
// chính lệnh lưu hoặc gửi phiếu bị hỏi "Rời trang" và bị chặn lại.
let passing = false;

function save(send: boolean, then?: string) {
    const data = payload(send);
    lastSend.value = send;
    passing = true;
    const options = {
        preserveScroll: true,
        onStart: () => {
            busy.value = true;
        },
        onError: (bag: Record<string, string>) => {
            errors.value = bag;
        },
        onSuccess: () => {
            errors.value = {};
            dirty.value = false;

            if (then) {
                router.visit(then);
            }
        },
        onFinish: () => {
            busy.value = false;
            // Lưu xong vẫn ở lại trang (hoặc lỗi): sửa tiếp rồi rời trang thì lại được hỏi.
            passing = false;
        },
    };

    if (props.receipt) {
        router.put(`/receipts/${props.receipt.id}`, data, options);
    } else {
        router.post('/receipts', data, options);
    }
}

/**
 * X02: các thay đổi so với phiếu đã lưu. Mỗi ô đã đổi là một dòng "trước thành sau";
 * dòng hàng mới thêm và dòng bị bỏ gom thành hai dòng riêng.
 */
function receiptChanges(): { label: string; value: string }[] {
    const receipt = props.receipt;

    if (!receipt) {
        return [];
    }

    const rows: { label: string; value: string }[] = [];
    const push = (label: string, before: string, after: string) => {
        if (before !== after) {
            rows.push({ label, value: `${before} thành ${after}` });
        }
    };
    const productName = (id: number | null) =>
        productById.value.get(id ?? 0)?.name ?? 'chưa chọn sản phẩm';
    const supplierName = (id: number | null) =>
        supplierById.value.get(id ?? 0)?.name ?? 'chưa chọn';
    const packaging = (productId: number | null, id: number | null) =>
        productById.value
            .get(productId ?? 0)
            ?.packagings.find((k) => k.id === id);
    const price = (value: number | null | undefined) =>
        value === null || value === undefined ? 'chưa có' : money(value);
    const text = (value: string | null | undefined) =>
        (value ?? '').trim() || 'trống';

    push('Ngày nhập', date(receipt.receipt_date), date(form.receipt_date));
    push('Ghi chú phiếu', text(receipt.note), text(form.note));

    const saved = new Map(receipt.lines.map((line) => [line.id, line]));
    const kept = new Set<number>();
    const added: string[] = [];

    for (const line of filled.value) {
        const old = line.id === null ? undefined : saved.get(line.id);
        const pack = packaging(line.product_id, line.packaging_id);

        if (!old) {
            added.push(
                `${productName(line.product_id)}, ${qty(line.expected_qty, pack?.unit_name)}`,
            );

            continue;
        }

        kept.add(old.id);

        const name = productName(old.product_id);
        const oldPack = packaging(old.product_id, old.packaging_id);

        push(`${name}, sản phẩm`, name, productName(line.product_id));
        push(
            `${name}, nhà cung cấp`,
            supplierName(old.supplier_id),
            supplierName(line.supplier_id),
        );
        push(
            `${name}, quy cách`,
            oldPack?.label ?? 'chưa chọn',
            pack?.label ?? 'chưa chọn',
        );
        push(`${name}, hệ số`, qty(old.unit_base_qty), qty(line.unit_base_qty));

        if (old.expected_qty !== line.expected_qty) {
            push(
                `${name}, SL nhập`,
                qty(old.expected_qty),
                qty(line.expected_qty, pack?.unit_name),
            );
        }

        push(
            `${name}, giá bán mặc định`,
            price(old.default_sale_price),
            price(line.default_sale_price),
        );
        push(
            `${name}, giá cho lái`,
            price(old.bao_price),
            price(line.bao_price),
        );

        if (seesCost.value) {
            push(
                `${name}, giá vốn`,
                price(old.cost_price),
                price(line.cost_price),
            );
        }

        push(`${name}, ghi chú`, text(old.note), text(line.note));
    }

    const removed = receipt.lines
        .filter((line) => !kept.has(line.id))
        .map(
            (line) =>
                `${productName(line.product_id)}, ${qty(line.expected_qty, packaging(line.product_id, line.packaging_id)?.unit_name)}`,
        );

    if (added.length > 0) {
        rows.push({ label: 'Thêm dòng', value: added.join('; ') });
    }

    if (removed.length > 0) {
        rows.push({ label: 'Bỏ dòng', value: removed.join('; ') });
    }

    return rows;
}

/** Hộp xác nhận chỉ đủ chỗ cho vài dòng: quá nhiều thay đổi thì gom phần còn lại vào dòng cuối. */
const MAX_CHANGE_ROWS = 6;

async function send() {
    if (isWaiting.value) {
        const changes = receiptChanges();

        // X02: phiếu đang chờ vựa nhận, vựa có thể đang mở phiếu trên ứng dụng.
        const ok = await confirm({
            title: `Lưu thay đổi phiếu ${props.receipt?.code}?`,
            body: 'Phiếu đang chờ vựa nhận. Nếu vựa đang kiểm hàng, ứng dụng sẽ tải lại phiếu và đánh dấu các dòng đã đổi.',
            tone: 'yellow',
            icon: IconAlert,
            confirmText: 'Lưu thay đổi',
            details:
                changes.length === 0
                    ? [
                          { label: 'Vựa nhận', value: stallName.value },
                          {
                              label: 'Số dòng hàng',
                              value: `${totals.value.lines} dòng`,
                          },
                      ]
                    : changes.length > MAX_CHANGE_ROWS
                      ? [
                            ...changes.slice(0, MAX_CHANGE_ROWS - 1),
                            {
                                label: 'Thay đổi khác',
                                value: `${changes.length - (MAX_CHANGE_ROWS - 1)} thay đổi nữa`,
                            },
                        ]
                      : changes,
        });

        if (ok) {
            save(true);
        }

        return;
    }

    // X01
    const ok = await confirm({
        title: `Gửi phiếu ${props.receipt?.code ?? 'mới'} cho ${stallName.value}?`,
        body: 'Sau khi gửi, vựa thấy phiếu và bắt đầu nhận hàng. Phiếu vẫn sửa hoặc hủy được cho tới khi vựa nhận.',
        icon: IconSend,
        confirmText: 'Gửi phiếu',
        details: [
            { label: 'Số dòng hàng', value: `${totals.value.lines} dòng` },
            {
                label: 'Nhà cung cấp',
                value: totals.value.suppliers.join(', ') || 'Chưa chọn',
            },
        ],
    });

    if (ok) {
        save(true);
    }
}

// H08 Hủy phiếu
const cancelOpen = ref(false);
const cancelReason = ref('');
const cancelError = ref<string | undefined>();

function cancelReceipt() {
    if (!props.receipt) {
        return;
    }

    passing = true;
    router.post(
        `/receipts/${props.receipt.id}/cancel`,
        { reason: cancelReason.value.trim() },
        {
            onStart: () => {
                busy.value = true;
            },
            onError: (bag) => {
                cancelError.value = bag.reason ?? bag.domain;
            },
            onFinish: () => {
                busy.value = false;
                passing = false;
            },
        },
    );
}

// X03 Rời trang mà chưa lưu
let stopBefore: (() => void) | undefined;

async function askLeave(url: string) {
    const answer = await confirmChoice({
        title: 'Rời trang mà chưa lưu?',
        body: `Phiếu ${props.receipt?.code ?? 'đang soạn'} có thay đổi chưa lưu. Nếu rời trang, các thay đổi này sẽ mất.`,
        tone: 'yellow',
        icon: IconAlert,
        cancelText: 'Ở lại',
        altText: isWaiting.value ? undefined : 'Lưu nháp rồi rời',
        confirmText: 'Rời không lưu',
    });

    if (answer === 'alt') {
        save(false, url);
    } else if (answer) {
        passing = true;
        router.visit(url);
    }
}

/** Nút "Bỏ thay đổi": đưa biểu mẫu về đúng phiếu đã lưu. */
function discard() {
    Object.assign(form, initial());
    errors.value = {};
    void nextTick(() => (dirty.value = false));
}

function warnUnload(event: BeforeUnloadEvent) {
    if (dirty.value && !passing) {
        event.preventDefault();
    }
}

onMounted(() => {
    // Giá trị ban đầu gán xong mới bắt đầu theo dõi thay đổi.
    void nextTick(() => (dirty.value = false));

    stopBefore = router.on('before', (event) => {
        if (!dirty.value || passing) {
            return;
        }

        void askLeave(event.detail.visit.url.href);

        return false;
    });
    window.addEventListener('beforeunload', warnUnload);
});

onBeforeUnmount(() => {
    stopBefore?.();
    window.removeEventListener('beforeunload', warnUnload);
});
</script>

<template>
    <Head
        :title="
            receipt && isWaiting
                ? `Sửa phiếu ${receipt.code}`
                : 'Tạo phiếu nhập hàng'
        "
    />

    <PageHeader
        :title="
            receipt && isWaiting ? 'Sửa phiếu nhập hàng' : 'Tạo phiếu nhập hàng'
        "
        :description="subline"
    >
        <template #badge>
            <StatusBadge
                :tone="RECEIPT_STATUS[receipt?.status ?? 'draft'].tone"
                :dot="isWaiting"
                class="font-semibold"
            >
                {{ receipt?.status_label ?? 'Lưu nháp' }}
            </StatusBadge>
        </template>
        <button
            v-if="receipt"
            type="button"
            class="flex h-9 items-center px-3 text-[13.5px] font-medium text-ink-2 hover:text-ink"
            :disabled="busy"
            @click="cancelOpen = true"
        >
            Hủy phiếu
        </button>
        <Link
            v-else
            href="/receipts"
            class="flex h-9 items-center px-3 text-[13.5px] font-medium text-ink-2 hover:text-ink"
        >
            Hủy phiếu
        </Link>
        <button
            v-if="isWaiting"
            type="button"
            class="crm-btn crm-btn-secondary"
            :disabled="busy || !dirty"
            @click="discard"
        >
            Bỏ thay đổi
        </button>
        <button
            v-else
            type="button"
            class="crm-btn crm-btn-secondary"
            :disabled="busy"
            @click="save(false)"
        >
            Lưu nháp
        </button>
        <button
            type="button"
            class="crm-btn crm-btn-primary px-4"
            :disabled="busy"
            @click="send"
        >
            <Spinner v-if="busy" />
            {{ isWaiting ? 'Lưu thay đổi' : 'Gửi cho vựa' }}
        </button>
    </PageHeader>

    <Banner
        v-if="problems.length > 0"
        tone="error"
        :title="`${lastSend && !isWaiting ? 'Chưa gửi được phiếu' : 'Chưa lưu được phiếu'}, còn ${problems.length} chỗ cần sửa.`"
    >
        {{ problems.join(' ') }}
    </Banner>
    <Banner v-else-if="isWaiting" tone="blue" title="Phiếu đã gửi cho vựa.">
        Ở trạng thái chờ vựa nhận, thương lái còn sửa được toàn bộ phiếu. Nếu
        vựa đang kiểm hàng, ứng dụng của vựa sẽ tải lại phiếu và đánh dấu các
        dòng đã đổi.
    </Banner>

    <section
        data-tour="receipt-info"
        class="crm-panel flex flex-wrap gap-4 px-5 py-4"
    >
        <Field
            class="max-w-[300px] flex-[1_1_220px] gap-[5px]"
            label="Vựa nhận"
            required
            :error="errors.stall_id"
        >
            <StallSelect
                v-model="form.stall_id"
                :all-label="null"
                placeholder="Chọn vựa"
                active-only
                chip
                :invalid="!!errors.stall_id"
                :disabled="isWaiting"
            />
        </Field>
        <Field
            class="max-w-[220px] flex-[1_1_180px] gap-[5px]"
            label="Ngày nhập"
            required
            :error="errors.receipt_date"
        >
            <DateField
                v-model="form.receipt_date"
                label="Chọn ngày nhập"
                :invalid="!!errors.receipt_date"
            />
        </Field>
        <Field
            class="flex-[2_1_320px] gap-[5px]"
            label="Ghi chú cho vựa"
            :error="errors.note"
        >
            <input
                v-model="form.note"
                type="text"
                maxlength="500"
                class="crm-input"
            />
        </Field>
    </section>

    <section data-tour="receipt-lines" class="crm-panel">
        <div
            class="flex flex-wrap items-center justify-between gap-2.5 px-5 py-3.5"
        >
            <div class="flex items-baseline gap-2.5">
                <h2 class="crm-panel-title">Hàng trong phiếu</h2>
                <span class="text-xs text-ink-3">{{ progress }}</span>
            </div>
            <span class="text-xs text-ink-3">
                Tab sang ô kế, {{ keys.enter }} thêm dòng mới
            </span>
        </div>

        <!-- Lưới nhập liệu: màn hình hẹp thì cuộn ngang, màn hình rộng thì để bảng chọn tràn ra ngoài được. -->
        <div
            ref="table"
            class="overflow-x-auto min-[1420px]:overflow-visible"
            :style="{ '--cols': cols }"
        >
            <div :class="seesCost ? 'min-w-[1124px]' : 'min-w-[1012px]'">
                <div
                    class="grid grid-cols-[var(--cols)] items-center gap-2 border-t border-line bg-subtle px-5 py-[9px] text-xs font-medium text-ink-3"
                >
                    <span />
                    <span>Sản phẩm</span>
                    <span>Nhà cung cấp</span>
                    <span>Quy cách</span>
                    <span class="text-right">
                        Hệ số<template v-if="baseUnit"
                            >, {{ baseUnit }}</template
                        >
                    </span>
                    <span class="text-right">SL nhập</span>
                    <span class="text-right">Giá mặc định, đ</span>
                    <span class="text-right">Giá cho lái, đ</span>
                    <span v-if="seesCost" class="text-right">Giá vốn, đ</span>
                    <span>Ghi chú</span>
                    <span />
                </div>

                <template v-for="(line, row) in form.lines" :key="line.key">
                    <div
                        :data-row="row"
                        class="grid grid-cols-[var(--cols)] items-center gap-2 border-t border-line px-5 py-2"
                        :class="{ 'bg-danger-row': rowMessage(line) }"
                        @keydown.enter="onEnter($event, row)"
                    >
                        <span class="text-center text-[13px] text-ink-3">
                            {{ row + 1 }}
                        </span>
                        <Combobox
                            v-model="line.product_id"
                            data-cell="product"
                            :options="productOptions"
                            placeholder="Chọn sản phẩm"
                            search-label="Tìm sản phẩm"
                            :panel-width="320"
                            :aria-label="`Sản phẩm dòng ${row + 1}`"
                            :invalid="
                                !!lineError(line, 'product_id') ||
                                duplicateOf(line) !== null
                            "
                            @picked="onProduct(line, row)"
                        />
                        <Combobox
                            v-model="line.supplier_id"
                            data-cell="supplier"
                            :options="supplierOptions"
                            placeholder="Chọn nhà cung cấp"
                            search-label="Tìm nhà cung cấp"
                            :panel-width="300"
                            :disabled="line.product_id === null"
                            :invalid="
                                !!lineError(line, 'supplier_id') ||
                                duplicateOf(line) !== null
                            "
                            @picked="focusCell(row, 'packaging')"
                        />
                        <Combobox
                            :model-value="line.packaging_id"
                            data-cell="packaging"
                            :options="packagingOptions(line)"
                            placeholder="Chọn quy cách"
                            search-label="Tìm quy cách"
                            :panel-width="240"
                            :aria-label="`Quy cách dòng ${row + 1}`"
                            :disabled="line.product_id === null"
                            :invalid="!!lineError(line, 'packaging_id')"
                            @update:model-value="setPackaging(line, $event)"
                            @picked="focusCell(row, 'qty')"
                        />
                        <input
                            v-model.number="line.unit_base_qty"
                            data-cell="factor"
                            type="number"
                            min="0"
                            step="0.001"
                            inputmode="decimal"
                            class="crm-input text-right"
                            :aria-label="`Hệ số dòng ${row + 1}`"
                            :disabled="line.packaging_id === null"
                            :title="`Một đơn vị quy cách bằng bao nhiêu ${productById.get(line.product_id ?? 0)?.base_unit ?? 'đơn vị gốc'}`"
                            :aria-invalid="
                                lineError(line, 'unit_base_qty')
                                    ? 'true'
                                    : undefined
                            "
                        />
                        <input
                            v-model.number="line.expected_qty"
                            data-cell="qty"
                            type="number"
                            min="0"
                            step="0.001"
                            inputmode="decimal"
                            class="crm-input text-right"
                            :aria-label="`Số lượng nhập dòng ${row + 1}`"
                            :disabled="line.product_id === null"
                            :aria-invalid="
                                lineError(line, 'expected_qty')
                                    ? 'true'
                                    : undefined
                            "
                        />
                        <MoneyInput
                            v-model="line.default_sale_price"
                            suffix=""
                            placeholder=""
                            :disabled="line.product_id === null"
                        />
                        <MoneyInput
                            v-model="line.bao_price"
                            suffix=""
                            placeholder="Vựa nhập"
                            :disabled="line.product_id === null"
                        />
                        <MoneyInput
                            v-if="seesCost"
                            v-model="line.cost_price"
                            suffix=""
                            placeholder="Nhập sau"
                            :disabled="line.product_id === null"
                        />
                        <input
                            v-model="line.note"
                            type="text"
                            maxlength="500"
                            class="crm-input"
                            :aria-label="`Ghi chú dòng ${row + 1}`"
                            :disabled="line.product_id === null"
                        />
                        <button
                            v-if="
                                line.product_id !== null ||
                                form.lines.length > 1
                            "
                            type="button"
                            tabindex="-1"
                            class="flex size-8 items-center justify-center rounded-lg text-ink-4 hover:bg-danger-bg hover:text-danger-fg"
                            :aria-label="`Bỏ dòng ${row + 1}`"
                            @click="removeLine(row)"
                        >
                            <IconTrash />
                        </button>
                        <span v-else />
                    </div>
                    <div
                        v-if="rowMessage(line)"
                        class="bg-danger-row pr-5 pb-2.5 pl-14"
                        role="alert"
                    >
                        <span
                            class="flex items-center gap-1.5 text-[12.5px] font-medium text-danger-fg"
                        >
                            <IconAlert class="flex-none" />
                            <span>{{ rowMessage(line) }}</span>
                        </span>
                    </div>
                </template>
            </div>
        </div>

        <div
            class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-3"
        >
            <button
                type="button"
                class="crm-btn crm-btn-secondary h-[34px] pr-3 pl-2"
                @click="addLine"
            >
                <IconPlus />
                Thêm dòng
            </button>
            <span
                class="flex min-w-0 flex-1 items-center gap-1.5 text-xs text-ink-3"
            >
                <IconInfo class="flex-none" />
                <span>
                    Mỗi cặp sản phẩm và nhà cung cấp chỉ nhập một dòng. Giá cho
                    lái thường do vựa nhập sau khi bán, thương lái nhập thay
                    được ngay tại đây<template v-if="seesCost"
                        >; giá vốn có thể bổ sung sau</template
                    >.
                </span>
            </span>
        </div>
    </section>

    <StatStrip :items="stats" />

    <!-- H08 Hủy phiếu -->
    <Modal
        v-if="receipt"
        :open="cancelOpen"
        :title="`Hủy phiếu ${receipt.code}?`"
        :busy="busy"
        @close="cancelOpen = false"
    >
        <DetailList
            :rows="[
                { label: 'Vựa nhận', value: stallName },
                { label: 'Trạng thái', value: receipt.status_label },
                {
                    label: 'Số dòng hàng',
                    value: `${receipt.lines.length} dòng`,
                },
            ]"
        />
        <Field label="Lý do hủy" :required="isWaiting" :error="cancelError">
            <textarea
                v-model="cancelReason"
                rows="2"
                maxlength="500"
                class="crm-input"
                :placeholder="
                    isWaiting
                        ? 'Vựa đang thấy phiếu nên cần ghi lý do'
                        : 'Không bắt buộc'
                "
                :aria-invalid="cancelError ? 'true' : undefined"
            />
        </Field>
        <div class="crm-note crm-note-danger">
            <IconAlert />
            <span>
                Chỉ hủy được phiếu Lưu nháp hoặc Chờ vựa nhận hàng. Phiếu đã hủy
                vẫn nằm trong danh sách và không khôi phục được.
            </span>
        </div>
        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="busy"
                @click="cancelOpen = false"
            >
                Giữ phiếu
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-danger"
                :disabled="busy"
                @click="cancelReceipt"
            >
                Hủy phiếu
            </button>
        </template>
    </Modal>
</template>
