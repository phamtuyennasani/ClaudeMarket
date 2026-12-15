<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DateRange from '@/components/crm/DateRange.vue';
import LineChart from '@/components/crm/LineChart.vue';
import Segmented from '@/components/crm/Segmented.vue';
import {
    date,
    dateTime,
    dayMonth,
    delta,
    money,
    moneyShort,
    number,
    qty,
    shiftDay,
    time,
    today,
} from '@/lib/format';
import {
    IconAlert,
    IconBanknote,
    IconCheck,
    IconClock,
    IconCoins,
    IconRefresh,
    IconRight,
    IconStore,
    IconTag,
    IconTrending,
    IconTruck,
    IconUsers,
    IconWallet,
} from '@/lib/icons';
import type { CrmIcon } from '@/lib/icons';
import { RECEIPT_STATUS, TODO_GROUPS } from '@/lib/status';
import type { ActivityRow, ReceiptStatus, StallRef } from '@/types';

// T02 Tổng quan. Khối nào người xem không có quyền thì máy chủ trả null và khối đó không hiện.
defineOptions({ layout: { breadcrumbs: [{ title: 'Tổng quan', href: '/' }] } });

type Totals = {
    orders_count: number;
    revenue: number;
    collected: number;
    new_debt: number;
    profit: number;
    lots_missing_bao_price: number;
    shrink_qty: number;
    /** Chi phí phát sinh vựa ghi lúc chốt ca (bốc xếp, cước xe, lương, khoản khác). */
    expenses_total: number;
    /** Tiền thực tế: tiền đã thu trừ chi phí phát sinh, đúng bằng tiền vựa nộp về thương lái. */
    net_collected: number;
    /** Lợi nhuận vựa sau chi phí phát sinh. */
    net_profit: number;
};

type TodoReceipt = {
    id: number;
    code: string;
    status: ReceiptStatus;
    stall: StallRef;
    lines_count: number;
    age_days: number;
};

type HubDay = { date: string; profit: number | null; missing_prices: number };

const props = defineProps<{
    filters: {
        from: string;
        to: string;
        previous_from: string;
        previous_to: string;
        stall_id: number | null;
    };
    aging_days: number;
    todo: {
        waiting?: TodoReceipt[];
        short?: TodoReceipt[];
        bao_overdue?: TodoReceipt[];
        missing_cost?: TodoReceipt[];
        unclosed_shifts?: {
            id: number;
            stall: StallRef;
            work_date: string;
            age_days: number;
        }[];
        unconfirmed_shifts?: {
            id: number;
            stall: StallRef;
            work_date: string;
            due_amount: number;
            closed_at: string | null;
        }[];
    };
    sales: {
        totals: Totals;
        previous: Totals;
        by_day: (Totals & { date: string })[];
        previous_by_day: (Totals & { date: string })[];
        by_stall: (Totals & {
            stall_id: number;
            stall_code: string;
            stall_name: string;
            shifts_count: number;
        })[];
        by_product: { product_id: number; name: string; revenue: number }[];
        other_products_revenue: number;
        expenses_by_kind: {
            kind: string;
            label: string;
            amount: number;
            count: number;
        }[];
        open_shifts_count: number;
    } | null;
    hub: {
        profit: number | null;
        missing_prices: number;
        lots_count: number;
        previous_profit: number | null;
        by_day: HubDay[];
        previous_by_day: HubDay[];
    } | null;
    stalls: (StallRef & {
        staff_count: number;
        customer_debt?: number;
        lots_count?: number;
        aging_lots_count?: number;
        open_shift?: { id: number; work_date: string; is_due: boolean } | null;
        last_shift?: {
            id: number;
            work_date: string;
            closed_at: string | null;
        } | null;
    })[];
    receipts: {
        by_status: Record<ReceiptStatus, number>;
        total: number;
    } | null;
    debtors: {
        total: number;
        count: number;
        by_day: { date: string; balance: number }[];
        top: {
            id: number;
            name: string;
            initials: string;
            stall: StallRef | null;
            debt_balance: number;
        }[];
    } | null;
    payables: { count: number; amount: number; waiting_count: number } | null;
    activity: ActivityRow[] | null;
}>();

const page = usePage();
const can = computed(() => page.props.auth.can ?? {});
const loadedAt = ref(new Date().toISOString());

function visit(params: {
    from?: string | null;
    to?: string | null;
    stall_id?: number | null;
}) {
    const next = { ...props.filters, ...params };

    router.get(
        '/',
        {
            ...(next.from ? { from: next.from } : {}),
            ...(next.to ? { to: next.to } : {}),
            ...(next.stall_id ? { stall_id: next.stall_id } : {}),
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onSuccess: () => {
                loadedAt.value = new Date().toISOString();
            },
        },
    );
}

function reload() {
    router.reload({
        onSuccess: () => {
            loadedAt.value = new Date().toISOString();
        },
    });
}

/** Các ngày của một khoảng, từ đầu tới cuối. */
function daysOf(from: string, to: string): string[] {
    const out: string[] = [];

    for (let day = from; day <= to; day = shiftDay(day, 1)) {
        out.push(day);
    }

    return out;
}

const days = computed(() => daysOf(props.filters.from, props.filters.to));
const previousDays = computed(() =>
    daysOf(props.filters.previous_from, props.filters.previous_to),
);

// Các kỳ chọn nhanh; kỳ đang chọn không khớp kỳ nào thì không nút nào sáng.
const presets = computed(() => {
    const now = today();
    const yesterday = shiftDay(now, -1);
    const lastMonthEnd = shiftDay(`${now.slice(0, 7)}-01`, -1);

    return [
        {
            value: 'yesterday',
            label: 'Hôm qua',
            from: yesterday,
            to: yesterday,
        },
        { value: '7d', label: '7 ngày', from: shiftDay(now, -6), to: now },
        { value: '30d', label: '30 ngày', from: shiftDay(now, -29), to: now },
        {
            value: 'last-month',
            label: 'Tháng trước',
            from: `${lastMonthEnd.slice(0, 7)}-01`,
            to: lastMonthEnd,
        },
    ];
});

const preset = computed(
    () =>
        presets.value.find(
            (p) => p.from === props.filters.from && p.to === props.filters.to,
        )?.value ?? null,
);

function choosePreset(value: string | null) {
    const found = presets.value.find((p) => p.value === value);

    if (found) {
        visit({ from: found.from, to: found.to });
    }
}

const stallOptions = computed(() => [
    { value: null as number | null, label: 'Tất cả vựa' },
    ...(page.props.auth.stalls ?? [])
        .filter((s) => s.is_active || s.id === props.filters.stall_id)
        .map((s) => ({ value: s.id as number | null, label: s.name })),
]);

const periodText = computed(() =>
    props.filters.from === props.filters.to
        ? date(props.filters.from)
        : `${date(props.filters.from)} – ${date(props.filters.to)}`,
);

const compareText = computed(() =>
    days.value.length === 1
        ? `ngày ${dayMonth(props.filters.previous_from)}`
        : `${days.value.length} ngày trước đó, ${dayMonth(props.filters.previous_from)} – ${dayMonth(props.filters.previous_to)}`,
);

// Các ô chỉ số: số của kỳ, phần trăm so với kỳ trước và đường nhỏ theo ngày.
type Kpi = {
    key: string;
    label: string;
    icon: CrmIcon;
    box: string;
    stroke: string;
    value: string;
    chip: string;
    chipClass: string;
    sub: string;
    spark: string;
};

const UP = 'bg-brand-soft text-brand-strong';
const DOWN = 'bg-danger-bg text-danger-fg';
const FLAT = 'bg-idle-bg text-idle-fg';

/** Phần trăm so với kỳ trước. $costly: số càng tăng càng xấu (chi phí), tăng thì tô đỏ. */
function change(
    current: number | null,
    previous: number | null,
    costly = false,
) {
    const pc =
        current === null || previous === null ? null : delta(current, previous);

    if (pc === null) {
        return { chip: 'Kỳ đầu', chipClass: FLAT };
    }

    return {
        chip: `${pc >= 0 ? '▲' : '▼'} ${new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 }).format(Math.abs(pc))}%`,
        chipClass: (costly ? pc <= 0 : pc >= 0) ? UP : DOWN,
    };
}

/** Điểm của đường nhỏ 44×24 trong ô chỉ số. */
function spark(values: number[]): string {
    if (values.length === 0) {
        return '';
    }

    if (values.length === 1) {
        return '1,12 43,12';
    }

    const min = Math.min(...values);
    const span = Math.max(...values) - min || 1;

    return values
        .map(
            (v, i) =>
                `${(1 + (i / (values.length - 1)) * 42).toFixed(1)},${(21 - ((v - min) / span) * 18).toFixed(1)}`,
        )
        .join(' ');
}

function series<T extends { date: string }>(
    rows: T[],
    dates: string[],
    pick: (row: T) => number,
): number[] {
    const map = new Map(rows.map((row) => [row.date, pick(row)]));

    return dates.map((day) => map.get(day) ?? 0);
}

const kpis = computed<Kpi[]>(() => {
    const out: Kpi[] = [];
    const sales = props.sales;
    const percent = (part: number, whole: number) =>
        whole > 0
            ? new Intl.NumberFormat('vi-VN', {
                  maximumFractionDigits: 1,
              }).format((part / whole) * 100)
            : '0';

    if (sales) {
        out.push({
            key: 'revenue',
            label: 'Doanh thu các vựa',
            icon: IconBanknote,
            box: 'bg-brand-soft text-brand dark:text-brand-strong',
            stroke: 'var(--color-chart-green)',
            value: moneyShort(sales.totals.revenue),
            ...change(sales.totals.revenue, sales.previous.revenue),
            sub: `${number(sales.totals.orders_count)} đơn`,
            spark: spark(series(sales.by_day, days.value, (d) => d.revenue)),
        });
    }

    if (props.hub) {
        out.push({
            key: 'hub',
            label: 'Lợi nhuận thương lái',
            icon: IconTrending,
            box: 'bg-violet-bg text-violet-strong',
            stroke: 'var(--color-violet-strong)',
            value: moneyShort(props.hub.profit),
            ...change(props.hub.profit, props.hub.previous_profit),
            sub:
                props.hub.missing_prices > 0
                    ? `${props.hub.missing_prices} dòng thiếu giá`
                    : `${props.hub.lots_count} dòng đủ giá`,
            spark: spark(
                series(props.hub.by_day, days.value, (d) => d.profit ?? 0),
            ),
        });
    }

    if (sales) {
        out.push(
            {
                // Lợi nhuận vựa (doanh thu trừ giá cho lái) đã trừ chi phí phát sinh của các ca đã chốt.
                key: 'profit',
                label: 'Lợi nhuận các vựa',
                icon: IconStore,
                box: 'bg-info-bg text-info-strong',
                stroke: 'var(--color-chart-blue)',
                value: moneyShort(sales.totals.net_profit),
                ...change(sales.totals.net_profit, sales.previous.net_profit),
                sub:
                    sales.totals.lots_missing_bao_price > 0
                        ? `${sales.totals.lots_missing_bao_price} lô chưa có giá cho lái`
                        : sales.totals.expenses_total > 0
                          ? 'đã trừ phát sinh'
                          : `biên ${percent(sales.totals.net_profit, sales.totals.revenue)}%`,
                spark: spark(
                    series(sales.by_day, days.value, (d) => d.net_profit),
                ),
            },
            {
                // Tiền thực tế: tiền các vựa đã thu trừ chi phí phát sinh, đúng bằng tiền vựa nộp về thương lái.
                key: 'net_collected',
                label: 'Tiền thực tế các vựa',
                icon: IconCoins,
                box: 'bg-teal-bg text-teal-fg',
                stroke: 'var(--color-teal-fg)',
                value: moneyShort(sales.totals.net_collected),
                ...change(
                    sales.totals.net_collected,
                    sales.previous.net_collected,
                ),
                sub: 'đã thu trừ phát sinh',
                spark: spark(
                    series(sales.by_day, days.value, (d) => d.net_collected),
                ),
            },
            {
                key: 'expenses',
                label: 'Chi phí phát sinh',
                icon: IconWallet,
                box: 'bg-danger-bg text-danger-fg',
                stroke: 'var(--color-danger-fg)',
                value: moneyShort(sales.totals.expenses_total),
                ...change(
                    sales.totals.expenses_total,
                    sales.previous.expenses_total,
                    true,
                ),
                sub:
                    sales.open_shifts_count > 0
                        ? `thiếu ${sales.open_shifts_count} ca chưa chốt`
                        : `${percent(sales.totals.expenses_total, sales.totals.revenue)}% doanh thu`,
                spark: spark(
                    series(sales.by_day, days.value, (d) => d.expenses_total),
                ),
            },
        );
    }

    if (props.debtors) {
        out.push({
            key: 'debt',
            label: 'Khách nợ các vựa',
            icon: IconUsers,
            box: 'bg-warn-bg text-warn-strong',
            stroke: 'var(--color-warn-strong)',
            value: moneyShort(props.debtors.total),
            chip: 'Hiện tại',
            chipClass: FLAT,
            sub: `${props.debtors.count} khách sỉ`,
            spark: spark(props.debtors.by_day.map((d) => d.balance)),
        });
    }

    return out;
});

// Biểu đồ: chọn một chỉ số, kỳ này so với kỳ trước.
// "Dòng tiền" vẽ chung ba đường cùng đơn vị tiền: doanh thu, tiền thực tế, phát sinh; bấm chú thích để ẩn, hiện
// từng đường. Lợi nhuận (có thể âm, lợi nhuận thương lái tính theo ngày nhận hàng) và số đơn (khác đơn vị) vẽ riêng,
// so với kỳ trước.
type Metric = 'cash' | 'hub' | 'net_profit' | 'orders_count';
type CashKey = 'revenue' | 'net_collected' | 'expenses_total';

const CASH_LINES: {
    key: CashKey;
    label: string;
    color: string;
    /** Số càng tăng càng xấu: phần trăm tăng tô đỏ. */
    costly: boolean;
}[] = [
    {
        key: 'revenue',
        label: 'Doanh thu',
        color: 'var(--color-chart-green)',
        costly: false,
    },
    {
        key: 'net_collected',
        label: 'Tiền thực tế',
        color: 'var(--color-chart-teal)',
        costly: false,
    },
    {
        key: 'expenses_total',
        label: 'Phát sinh',
        color: 'var(--color-chart-amber)',
        costly: true,
    },
];

const metricOptions = computed(() => {
    const out: { value: Metric; label: string }[] = [];

    if (props.sales) {
        out.push({ value: 'cash', label: 'Dòng tiền' });
    }

    if (props.hub) {
        out.push({ value: 'hub', label: 'Lợi nhuận thương lái' });
    }

    if (props.sales) {
        out.push(
            { value: 'net_profit', label: 'Lợi nhuận vựa' },
            { value: 'orders_count', label: 'Số đơn' },
        );
    }

    return out;
});
const picked = ref<Metric>('cash');
const metric = computed<Metric>(() =>
    metricOptions.value.some((m) => m.value === picked.value)
        ? picked.value
        : (metricOptions.value[0]?.value ?? 'cash'),
);

/** Các đường Dòng tiền đang ẩn. Luôn giữ ít nhất một đường. */
const hiddenLines = ref<CashKey[]>([]);

function toggleLine(key: CashKey) {
    if (hiddenLines.value.includes(key)) {
        hiddenLines.value = hiddenLines.value.filter((k) => k !== key);
    } else if (hiddenLines.value.length < CASH_LINES.length - 1) {
        hiddenLines.value = [...hiddenLines.value, key];
    }
}

/** Chú thích của Dòng tiền: tổng của kỳ và phần trăm so với kỳ trước của từng đường. */
const cashLegend = computed(() =>
    CASH_LINES.map((line) => {
        const total = props.sales?.totals[line.key] ?? 0;
        const before = props.sales?.previous[line.key] ?? 0;

        return {
            ...line,
            total,
            visible: !hiddenLines.value.includes(line.key),
            ...change(total, before, line.costly),
        };
    }),
);

/** Đơn vị trục dọc theo giá trị lớn nhất. */
function moneyUnit(max: number): { scale: number; name: string } {
    return max >= 4_000_000_000
        ? { scale: 1_000_000_000, name: 'tỷ đồng' }
        : max >= 4_000_000
          ? { scale: 1_000_000, name: 'triệu đồng' }
          : max >= 4_000
            ? { scale: 1_000, name: 'nghìn đồng' }
            : { scale: 1, name: 'đồng' };
}

const WEEKDAY = [
    'Chủ nhật',
    'Thứ Hai',
    'Thứ Ba',
    'Thứ Tư',
    'Thứ Năm',
    'Thứ Sáu',
    'Thứ Bảy',
];

const chartAxis = computed(() => ({
    labels: days.value.map((d) => dayMonth(d)),
    titles: days.value.map(
        (d) =>
            `${WEEKDAY[new Date(`${d}T00:00:00Z`).getUTCDay()]}, ${dayMonth(d)}`,
    ),
}));

/** Các đường đang hiện của Dòng tiền. */
const cashChart = computed(() => {
    const lines = cashLegend.value
        .filter((line) => line.visible)
        .map((line) => ({
            key: line.key,
            label: line.label,
            color: line.color,
            values: series(
                props.sales?.by_day ?? [],
                days.value,
                (d) => d[line.key],
            ),
        }));

    return {
        series: lines,
        unit: moneyUnit(Math.max(0, ...lines.flatMap((line) => line.values))),
    };
});

const chart = computed(() => {
    const m = metric.value === 'cash' ? 'revenue' : metric.value;
    const current =
        m === 'hub'
            ? series(props.hub?.by_day ?? [], days.value, (d) => d.profit ?? 0)
            : series(props.sales?.by_day ?? [], days.value, (d) => d[m]);
    const previous =
        m === 'hub'
            ? series(
                  props.hub?.previous_by_day ?? [],
                  previousDays.value,
                  (d) => d.profit ?? 0,
              )
            : series(
                  props.sales?.previous_by_day ?? [],
                  previousDays.value,
                  (d) => d[m],
              );
    const total = current.reduce((sum, v) => sum + v, 0);
    const before = previous.reduce((sum, v) => sum + v, 0);
    const max = Math.max(0, ...current, ...previous);
    const unit =
        m === 'orders_count' ? { scale: 1, name: 'đơn' } : moneyUnit(max);

    return {
        current,
        previous,
        total,
        ...change(total, before),
        unit,
        previousLabels: previousDays.value.map((d) => dayMonth(d)),
    };
});

function formatMetric(value: number): string {
    return metric.value === 'orders_count'
        ? `${number(value)} đơn`
        : moneyShort(value);
}

function rangeShort(from: string, to: string): string {
    return from === to ? dayMonth(from) : `${dayMonth(from)} – ${dayMonth(to)}`;
}

// Việc cần xử lý: mỗi nhóm một dòng, kèm mô tả ngắn từ chứng từ cũ nhất.
type TodoRow = {
    key: string;
    label: string;
    detail: string;
    count: number;
    href: string;
    icon: CrmIcon;
    box: string;
};

const TODO_LOOK: Record<string, { icon: CrmIcon; box: string }> = {
    waiting: { icon: IconTruck, box: 'bg-info-bg text-info-fg' },
    short: { icon: IconAlert, box: 'bg-warn-bg text-warn-strong' },
    bao_overdue: { icon: IconClock, box: 'bg-danger-bg text-danger-fg' },
    missing_cost: { icon: IconTag, box: 'bg-brand-soft text-brand-strong' },
};

const todoRows = computed(() => {
    const rows: TodoRow[] = [];

    for (const key of [
        'waiting',
        'short',
        'bao_overdue',
        'missing_cost',
    ] as const) {
        const list = props.todo[key];

        if (!list || list.length === 0) {
            continue;
        }

        const first = list[0];
        const lines = list.reduce((sum, r) => sum + r.lines_count, 0);
        let detail = `${first.code} của ${first.stall.name}`;

        if (key === 'short' && list.length === 1) {
            detail += `, thiếu ${first.lines_count} dòng`;
        } else if (key === 'missing_cost') {
            detail = `${list.length} phiếu, ${lines} dòng hàng`;
        } else if (list.length > 1) {
            detail = `${list.length} phiếu, cũ nhất ${first.code} của ${first.stall.name}`;
        }

        rows.push({
            key,
            label: TODO_GROUPS[key].label,
            detail,
            count: list.length,
            href:
                list.length === 1
                    ? `/receipts/${first.id}`
                    : TODO_GROUPS[key].href,
            ...TODO_LOOK[key],
        });
    }

    for (const shift of props.todo.unclosed_shifts ?? []) {
        rows.push({
            key: `shift-${shift.id}`,
            label: `${shift.stall.name} chưa chốt ca ${dayMonth(shift.work_date)}`,
            detail: 'Có thể chốt thay trên CRM',
            count: 1,
            href: `/shifts?stall_id=${shift.stall.id}`,
            icon: IconStore,
            box: 'bg-warn-bg text-warn-strong',
        });
    }

    for (const shift of props.todo.unconfirmed_shifts ?? []) {
        rows.push({
            key: `confirm-${shift.id}`,
            label: `${shift.stall.name} đã chốt ca ${dayMonth(shift.work_date)}, chờ xác nhận`,
            detail: `Tiền nộp về thương lái ${money(shift.due_amount)}`,
            count: 1,
            href: `/shifts/${shift.id}`,
            icon: IconClock,
            box: 'bg-amber-bg text-amber-fg',
        });
    }

    return rows;
});

const todoTotal = computed(() =>
    todoRows.value.reduce((sum, row) => sum + row.count, 0),
);

// Hiệu quả theo vựa: ghép số bán trong kỳ với hiện trạng của vựa.
const stallRows = computed(() => {
    const sales = new Map(
        (props.sales?.by_stall ?? []).map((row) => [row.stall_id, row]),
    );
    const total = props.sales?.totals.revenue ?? 0;
    const max = Math.max(
        0,
        ...(props.sales?.by_stall ?? []).map((row) => row.revenue),
    );

    return props.stalls.map((stall) => {
        const sold = sales.get(stall.id);
        const aging = stall.aging_lots_count ?? 0;

        return {
            ...stall,
            sold,
            width: sold && max > 0 ? (sold.revenue / max) * 100 : 0,
            share:
                sold && total > 0
                    ? Math.round((sold.revenue / total) * 100)
                    : 0,
            cash:
                sold && sold.revenue > 0
                    ? `${Math.round((sold.collected / sold.revenue) * 100)}%`
                    : '–',
            old:
                aging > 0
                    ? `${aging} lô quá ${props.aging_days} ngày`
                    : 'Không có lô cũ',
            oldClass: aging >= 3 ? 'font-medium text-danger-fg' : 'text-ink-3',
        };
    });
});

/** Độ dài thanh của một loại chi phí phát sinh, so với loại nhiều tiền nhất. */
function expenseShare(amount: number): number {
    const max = Math.max(
        0,
        ...(props.sales?.expenses_by_kind ?? []).map((row) => row.amount),
    );

    return max > 0 ? (amount / max) * 100 : 0;
}

/** Cột ca ghi ngày của ca gần nhất trước hôm nay; chưa có ca nào thì lấy hôm qua. */
const shiftDayLabel = computed(() => {
    const found = props.stalls.find((s) => s.last_shift)?.last_shift;

    return dayMonth(found?.work_date ?? shiftDay(today(), -1));
});

// Doanh thu theo sản phẩm: bốn sản phẩm đứng đầu và phần còn lại, vẽ thành vòng tròn.
const DONUT = [
    'var(--color-chart-green)',
    'var(--color-chart-blue)',
    'var(--color-chart-amber)',
    'var(--color-chart-violet)',
];
const RING = 2 * Math.PI * 54;

const productRows = computed(() => {
    if (!props.sales) {
        return [];
    }

    const top = props.sales.by_product.slice(0, 4);
    const rest =
        props.sales.other_products_revenue +
        props.sales.by_product.slice(4).reduce((sum, p) => sum + p.revenue, 0);
    const rows = top.map((p, i) => ({
        name: p.name,
        revenue: p.revenue,
        color: DONUT[i],
    }));

    if (rest > 0) {
        rows.push({
            name: 'Khác',
            revenue: rest,
            color: 'var(--color-chart-rest)',
        });
    }

    const total = rows.reduce((sum, row) => sum + row.revenue, 0);
    let offset = 0;

    return rows.map((row) => {
        const part = total > 0 ? row.revenue / total : 0;
        const arc = part * RING;
        const out = {
            ...row,
            share: Math.round(part * 100),
            // Chừa khe 2 đơn vị giữa các cung để tách màu.
            dash: `${Math.max(arc - 2, 0).toFixed(1)} ${(RING - Math.max(arc - 2, 0)).toFixed(1)}`,
            offset: (-offset).toFixed(1),
        };

        offset += arc;

        return out;
    });
});

const RECEIPT_BARS: { status: ReceiptStatus; color: string }[] = [
    { status: 'draft', color: 'var(--color-chart-gray)' },
    { status: 'waiting', color: 'var(--color-chart-blue)' },
    { status: 'short', color: 'var(--color-chart-orange)' },
    { status: 'received', color: 'var(--color-chart-teal)' },
    { status: 'completed', color: 'var(--color-chart-green)' },
];

const receiptMax = computed(() =>
    Math.max(
        1,
        ...RECEIPT_BARS.map((b) => props.receipts?.by_status[b.status] ?? 0),
    ),
);

function activityColor(row: ActivityRow): string {
    if (row.action.endsWith('cancelled') || row.action.endsWith('deleted')) {
        return 'var(--color-chart-red)';
    }

    if (row.kind === 'qty' || row.action.includes('short')) {
        return 'var(--color-chart-orange)';
    }

    return row.kind === 'cost' || row.kind === 'bao' || row.kind === 'default'
        ? 'var(--color-chart-blue)'
        : 'var(--color-chart-green)';
}

function activityText(row: ActivityRow): string {
    const actor = row.user?.name ?? 'Hệ thống';
    // Câu đứng sau tên người làm nên chữ đầu viết thường: "Thương lái hủy phiếu…".
    const raw =
        row.text ?? `${row.action_label}${row.target ? ` ${row.target}` : ''}`;
    const what = raw.charAt(0).toLowerCase() + raw.slice(1);

    return `${actor} ${what}${row.stall && !what.includes(row.stall.name) ? `, ${row.stall.name}` : ''}`;
}
</script>

<template>
    <Head title="Tổng quan" />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl leading-[1.3] font-semibold text-ink">
                Tổng quan
            </h1>
            <div class="text-[13px] text-ink-3">
                Kỳ {{ periodText }}, so với {{ compareText }}
            </div>
        </div>
        <div class="flex items-center gap-2 text-[13px] text-ink-3">
            <span class="size-2 rounded-full bg-chart-live" />
            Cập nhật lúc {{ time(loadedAt) }}
            <button
                type="button"
                data-tour="dash-refresh"
                class="crm-icon-btn-line"
                aria-label="Tải lại số liệu"
                @click="reload"
            >
                <IconRefresh />
            </button>
        </div>
    </div>

    <div data-tour="dash-filters" class="flex flex-wrap items-center gap-2.5">
        <Segmented
            :options="presets.map((p) => ({ value: p.value, label: p.label }))"
            :model-value="preset"
            @update:model-value="choosePreset"
        />
        <DateRange
            look="pill"
            :from="filters.from"
            :to="filters.to"
            :clearable="false"
            @change="(range) => visit(range)"
        />
        <span class="h-[22px] w-px bg-field" />
        <Segmented
            :options="stallOptions"
            :model-value="filters.stall_id"
            @update:model-value="(id) => visit({ stall_id: id })"
        />
    </div>

    <div v-if="kpis.length > 0" class="crm-stats">
        <div
            v-for="kpi in kpis"
            :key="kpi.key"
            class="flex min-w-0 flex-[1_1_200px] flex-col gap-2.5 bg-card p-4"
        >
            <div class="flex items-center gap-2.5">
                <span
                    class="flex size-[30px] flex-none items-center justify-center rounded-lg"
                    :class="kpi.box"
                >
                    <component :is="kpi.icon" />
                </span>
                <span class="text-[13px] font-medium text-ink-3">
                    {{ kpi.label }}
                </span>
            </div>
            <div class="flex items-end justify-between gap-2">
                <span
                    class="text-2xl leading-[1.2] font-semibold tracking-[-0.01em] whitespace-nowrap text-ink"
                >
                    {{ kpi.value }}
                </span>
                <svg
                    aria-hidden="true"
                    width="44"
                    height="24"
                    viewBox="0 0 44 24"
                    class="flex-none"
                >
                    <polyline
                        :points="kpi.spark"
                        fill="none"
                        :style="{ stroke: kpi.stroke }"
                        stroke-width="1.75"
                        stroke-linejoin="round"
                        stroke-linecap="round"
                    />
                </svg>
            </div>
            <div class="flex items-center gap-2 text-xs text-ink-3">
                <span
                    class="rounded-md px-1.5 py-px font-semibold whitespace-nowrap"
                    :class="kpi.chipClass"
                >
                    {{ kpi.chip }}
                </span>
                <span class="whitespace-nowrap">{{ kpi.sub }}</span>
            </div>
        </div>
    </div>

    <div class="flex flex-wrap items-stretch gap-4">
        <section
            v-if="metricOptions.length > 0"
            data-tour="dash-chart"
            class="crm-panel min-w-0 flex-[2_1_620px]"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2.5 px-5 pt-3.5"
            >
                <h2 class="crm-panel-title">Diễn biến theo ngày</h2>
                <Segmented
                    :options="metricOptions"
                    :model-value="metric"
                    @update:model-value="(value) => (picked = value)"
                />
            </div>
            <div
                v-if="metric === 'cash'"
                class="flex flex-wrap items-center gap-2 px-5 pt-2.5"
            >
                <button
                    v-for="line in cashLegend"
                    :key="line.key"
                    type="button"
                    class="flex items-center gap-2 rounded-lg border px-2.5 py-1.5 text-left transition-opacity hover:bg-hover"
                    :class="
                        line.visible
                            ? 'border-border bg-card'
                            : 'border-dashed border-border opacity-50'
                    "
                    :aria-pressed="line.visible"
                    :title="
                        line.visible
                            ? `Ẩn đường ${line.label.toLowerCase()}`
                            : `Hiện đường ${line.label.toLowerCase()}`
                    "
                    @click="toggleLine(line.key)"
                >
                    <span
                        class="h-0 w-4 flex-none border-t-[3px]"
                        :style="{ borderColor: line.color }"
                    />
                    <span class="leading-[1.25]">
                        <span class="block text-xs text-ink-3">
                            {{ line.label }}
                        </span>
                        <span class="flex items-center gap-1.5">
                            <span
                                class="text-[15px] font-semibold text-ink"
                                :class="{ 'line-through': !line.visible }"
                            >
                                {{ moneyShort(line.total) }}
                            </span>
                            <span
                                class="rounded-md px-1.5 py-px text-[11px] font-semibold"
                                :class="line.chipClass"
                            >
                                {{ line.chip }}
                            </span>
                        </span>
                    </span>
                </button>
                <span class="ml-auto text-xs text-ink-4">
                    Bấm từng mục để ẩn, hiện đường. So với
                    {{
                        rangeShort(filters.previous_from, filters.previous_to)
                    }}.
                </span>
            </div>
            <div
                v-else
                class="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 pt-2.5"
            >
                <span
                    class="text-[22px] leading-[1.2] font-semibold tracking-[-0.01em]"
                >
                    {{ formatMetric(chart.total) }}
                </span>
                <span
                    class="rounded-md px-1.5 py-px text-xs font-semibold"
                    :class="chart.chipClass"
                >
                    {{ chart.chip }}
                </span>
                <span
                    class="ml-auto flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-ink-3"
                >
                    <span class="flex items-center gap-1.5">
                        <span class="h-0 w-4 border-t-2 border-brand" />
                        Kỳ này, {{ rangeShort(filters.from, filters.to) }}
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span
                            class="h-0 w-4 border-t-2 border-dashed border-chart-gray"
                        />
                        Kỳ trước,
                        {{
                            rangeShort(
                                filters.previous_from,
                                filters.previous_to,
                            )
                        }}
                    </span>
                </span>
            </div>
            <LineChart
                v-if="metric === 'cash'"
                :key="`cash-${filters.from}-${filters.to}-${filters.stall_id}`"
                class="px-5 pt-[18px] pb-4"
                :labels="chartAxis.labels"
                :titles="chartAxis.titles"
                :series="cashChart.series"
                :format="moneyShort"
                :scale="cashChart.unit.scale"
                :unit="cashChart.unit.name"
            />
            <LineChart
                v-else
                :key="`${metric}-${filters.from}-${filters.to}-${filters.stall_id}`"
                class="px-5 pt-[18px] pb-4"
                :labels="chartAxis.labels"
                :titles="chartAxis.titles"
                :current="chart.current"
                :previous="chart.previous"
                :previous-labels="chart.previousLabels"
                :format="formatMetric"
                :scale="chart.unit.scale"
                :unit="chart.unit.name"
            />
        </section>

        <section
            data-tour="dash-todo"
            class="crm-panel flex min-w-0 flex-[1_1_330px] flex-col"
        >
            <div class="flex items-center justify-between px-5 py-3.5">
                <h2 class="crm-panel-title">Việc cần xử lý</h2>
                <span
                    v-if="todoTotal > 0"
                    class="rounded-md bg-warn-bg px-2 py-px text-xs font-semibold text-warn-fg"
                >
                    {{ todoTotal }} việc
                </span>
            </div>
            <div
                v-if="todoRows.length === 0"
                class="flex flex-1 flex-col items-center justify-center gap-2 border-t border-line px-5 py-10 text-center"
            >
                <span
                    class="flex size-10 items-center justify-center rounded-full bg-brand-soft text-brand-strong"
                >
                    <IconCheck width="18" height="18" />
                </span>
                <div class="font-medium">Không có việc nào đang chờ</div>
                <div class="text-xs text-ink-3">
                    Phiếu nhập và ca của các vựa đều đã xử lý xong.
                </div>
            </div>
            <template v-else>
                <Link
                    v-for="row in todoRows"
                    :key="row.key"
                    :href="row.href"
                    class="flex items-center gap-3 border-t border-line px-5 py-[11px] text-ink hover:bg-row-hover"
                >
                    <span
                        class="flex size-[34px] flex-none items-center justify-center rounded-[9px]"
                        :class="row.box"
                    >
                        <component :is="row.icon" />
                    </span>
                    <span class="min-w-0 flex-1 leading-[1.35]">
                        <span class="block font-medium">{{ row.label }}</span>
                        <span class="block truncate text-xs text-ink-3">
                            {{ row.detail }}
                        </span>
                    </span>
                    <span class="text-base font-semibold">
                        {{ row.count }}
                    </span>
                    <span class="flex text-ink-4"><IconRight /></span>
                </Link>
            </template>
            <Link
                href="/notifications"
                class="mt-auto border-t border-line px-5 py-3 text-[13px] font-medium text-brand-strong hover:text-brand-hover"
            >
                Mở trung tâm thông báo
            </Link>
        </section>
    </div>

    <section
        data-tour="dash-stalls"
        class="crm-panel overflow-hidden"
        style="--px: 12px; --py: 10px"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2.5 px-5 py-3.5"
        >
            <div class="flex items-baseline gap-2.5">
                <h2 class="crm-panel-title">Hiệu quả theo vựa</h2>
                <span class="text-xs text-ink-3">{{ periodText }}</span>
            </div>
            <Link
                v-if="sales"
                :href="`/reports/stall-revenue?from=${filters.from}&to=${filters.to}`"
                class="text-[13px] font-medium text-brand-strong hover:text-brand-hover"
            >
                Mở báo cáo doanh thu vựa
            </Link>
        </div>
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Vựa</th>
                        <template v-if="sales">
                            <th class="r">Doanh thu</th>
                            <th>Tỷ trọng</th>
                            <th class="r">Số đơn</th>
                            <th class="r">Lợi nhuận vựa</th>
                            <th class="r">Đã thu</th>
                            <th class="r">Phát sinh</th>
                            <th class="r">Tiền thực tế</th>
                        </template>
                        <th v-if="can.customers" class="r">Khách nợ</th>
                        <th v-if="can.stock">Tồn kho</th>
                        <th v-if="sales" class="r">Hao hụt</th>
                        <th v-if="can.shifts">Ca {{ shiftDayLabel }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in stallRows"
                        :key="row.id"
                        :class="{ 'is-picked': filters.stall_id === row.id }"
                    >
                        <td>
                            <span class="flex items-center gap-2.5">
                                <span
                                    class="flex size-8 flex-none items-center justify-center rounded-lg bg-brand-soft text-xs font-bold text-brand-strong"
                                >
                                    {{ row.code }}
                                </span>
                                <span class="leading-[1.3]">
                                    <span class="block font-semibold">
                                        {{ row.name }}
                                    </span>
                                    <span class="block text-xs text-ink-3">
                                        {{ row.staff_count }} nhân viên
                                    </span>
                                </span>
                            </span>
                        </td>
                        <template v-if="sales">
                            <td class="r font-semibold">
                                {{ moneyShort(row.sold?.revenue ?? 0) }}
                            </td>
                            <td>
                                <span class="flex items-center gap-2">
                                    <span
                                        class="h-1.5 w-24 flex-none rounded-[3px] bg-gap"
                                    >
                                        <span
                                            class="crm-grow-x block h-1.5 rounded-[3px] bg-chart-green"
                                            :style="{ width: `${row.width}%` }"
                                        />
                                    </span>
                                    <span class="text-xs text-ink-3">
                                        {{ row.share }}%
                                    </span>
                                </span>
                            </td>
                            <td class="r">
                                {{ number(row.sold?.orders_count ?? 0) }}
                            </td>
                            <td class="r">
                                {{ moneyShort(row.sold?.net_profit ?? 0) }}
                            </td>
                            <td class="r">{{ row.cash }}</td>
                            <td class="r">
                                {{
                                    row.sold && row.sold.expenses_total > 0
                                        ? moneyShort(row.sold.expenses_total)
                                        : '–'
                                }}
                            </td>
                            <td class="r font-semibold">
                                {{ moneyShort(row.sold?.net_collected ?? 0) }}
                            </td>
                        </template>
                        <td v-if="can.customers" class="r">
                            {{ moneyShort(row.customer_debt ?? 0) }}
                        </td>
                        <td v-if="can.stock">
                            <Link
                                :href="`/stock?stall_id=${row.id}`"
                                class="block leading-[1.3] text-ink"
                            >
                                <span class="block">
                                    {{ row.lots_count ?? 0 }} lô
                                </span>
                                <span
                                    class="block text-xs"
                                    :class="row.oldClass"
                                >
                                    {{ row.old }}
                                </span>
                            </Link>
                        </td>
                        <td v-if="sales" class="r">
                            {{
                                row.sold && row.sold.shrink_qty > 0
                                    ? `${qty(row.sold.shrink_qty)} kg`
                                    : '–'
                            }}
                        </td>
                        <td v-if="can.shifts">
                            <span
                                v-if="row.last_shift"
                                class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-semibold"
                                :class="
                                    row.last_shift.closed_at
                                        ? 'bg-brand-soft text-brand-strong'
                                        : 'bg-warn-bg text-warn-fg'
                                "
                            >
                                <span
                                    class="size-1.5 rounded-full bg-current"
                                />
                                {{
                                    row.last_shift.closed_at
                                        ? `Đã chốt ${time(row.last_shift.closed_at)}`
                                        : 'Chưa chốt'
                                }}
                            </span>
                            <span v-else class="text-ink-3">–</span>
                        </td>
                    </tr>
                    <tr v-if="stallRows.length === 0">
                        <td colspan="10" class="py-8 text-center text-ink-3">
                            Chưa có vựa nào đang hoạt động trong phạm vi của
                            bạn.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <div class="flex flex-wrap items-stretch gap-4">
        <section
            v-if="sales"
            class="crm-panel flex min-w-0 flex-[1_1_250px] flex-col gap-3.5 px-4 pt-3.5 pb-4"
        >
            <h2 class="crm-panel-title">Doanh thu theo sản phẩm</h2>
            <div
                v-if="productRows.length === 0"
                class="py-8 text-center text-[13px] text-ink-3"
            >
                Chưa có đơn bán nào trong kỳ.
            </div>
            <template v-else>
                <div class="relative size-[132px] self-center">
                    <svg
                        role="img"
                        aria-label="Tỷ trọng doanh thu theo sản phẩm"
                        viewBox="0 0 140 140"
                        class="size-[132px] -rotate-90"
                    >
                        <circle
                            v-for="row in productRows"
                            :key="row.name"
                            cx="70"
                            cy="70"
                            r="54"
                            fill="none"
                            :style="{ stroke: row.color }"
                            stroke-width="16"
                            :stroke-dasharray="row.dash"
                            :stroke-dashoffset="row.offset"
                        />
                    </svg>
                    <div
                        class="absolute inset-0 flex flex-col items-center justify-center leading-[1.3]"
                    >
                        <span class="text-[11px] text-ink-3">Tổng</span>
                        <span class="text-[13px] font-semibold">
                            {{ moneyShort(sales.totals.revenue) }}
                        </span>
                    </div>
                </div>
                <div class="flex flex-col gap-[7px] text-[13px]">
                    <div
                        v-for="row in productRows"
                        :key="row.name"
                        class="flex items-center gap-2"
                    >
                        <span
                            class="size-2.5 flex-none rounded-[3px]"
                            :style="{ background: row.color }"
                        />
                        <span class="min-w-0 flex-1 truncate">
                            {{ row.name }}
                        </span>
                        <span class="text-ink-3">
                            {{ moneyShort(row.revenue) }}
                        </span>
                        <span class="w-[34px] text-right font-semibold">
                            {{ row.share }}%
                        </span>
                    </div>
                </div>
            </template>
        </section>

        <section
            v-if="sales"
            class="crm-panel flex min-w-0 flex-[1_1_250px] flex-col gap-3.5 px-4 pt-3.5 pb-4"
        >
            <div class="flex items-center justify-between">
                <h2 class="crm-panel-title">Chi phí phát sinh</h2>
                <span class="text-xs text-ink-3">Trong kỳ</span>
            </div>
            <div>
                <span class="text-[22px] leading-[1.2] font-semibold">
                    {{ money(sales.totals.expenses_total) }}
                </span>
                <div class="text-xs text-ink-3">
                    vựa ghi lúc chốt ca<template
                        v-if="sales.open_shifts_count > 0"
                        >, chưa tính {{ sales.open_shifts_count }} ca chưa
                        chốt</template
                    >
                </div>
            </div>
            <div
                v-if="sales.expenses_by_kind.length === 0"
                class="py-6 text-center text-[13px] text-ink-3"
            >
                Chưa có khoản chi nào trong kỳ.
            </div>
            <div v-else class="flex flex-col gap-[11px] text-[13px]">
                <div
                    v-for="row in sales.expenses_by_kind"
                    :key="row.kind"
                    class="flex items-center gap-2.5"
                >
                    <span class="flex-[0_0_84px] truncate">
                        {{ row.label }}
                    </span>
                    <span class="h-1.5 flex-1 rounded-[3px] bg-idle-bg">
                        <span
                            class="crm-grow-x block h-1.5 rounded-[3px] bg-chart-amber"
                            :style="{ width: `${expenseShare(row.amount)}%` }"
                        />
                    </span>
                    <span class="text-right font-semibold whitespace-nowrap">
                        {{ moneyShort(row.amount) }}
                    </span>
                </div>
            </div>
            <div
                class="mt-auto flex flex-col gap-1 border-t border-line pt-2.5 text-[13px]"
            >
                <div class="flex justify-between gap-2">
                    <span class="text-ink-3">Tiền các vựa đã thu</span>
                    <span>{{ moneyShort(sales.totals.collected) }}</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-ink-3">Trừ phát sinh</span>
                    <span>−{{ moneyShort(sales.totals.expenses_total) }}</span>
                </div>
                <div class="flex justify-between gap-2 font-semibold">
                    <span>Tiền thực tế</span>
                    <span>{{ moneyShort(sales.totals.net_collected) }}</span>
                </div>
            </div>
        </section>

        <section
            v-if="receipts"
            class="crm-panel flex min-w-0 flex-[1_1_250px] flex-col gap-3.5 px-4 pt-3.5 pb-4"
        >
            <div class="flex items-center justify-between">
                <h2 class="crm-panel-title">Phiếu nhập hàng</h2>
                <span class="text-xs text-ink-3">Hiện tại</span>
            </div>
            <div>
                <span class="text-[22px] leading-[1.2] font-semibold">
                    {{ receipts.total }} phiếu
                </span>
                <div class="text-xs text-ink-3">
                    đang theo dõi<template
                        v-if="receipts.by_status.cancelled > 0"
                        >, không tính {{ receipts.by_status.cancelled }} phiếu
                        đã hủy
                    </template>
                </div>
            </div>
            <div class="flex flex-col gap-[11px] text-[13px]">
                <Link
                    v-for="bar in RECEIPT_BARS"
                    :key="bar.status"
                    :href="`/receipts?status=${bar.status}`"
                    class="flex items-center gap-2.5 text-ink"
                >
                    <span
                        class="size-2 flex-none rounded-full"
                        :style="{ background: bar.color }"
                    />
                    <span class="flex-[0_0_118px]">
                        {{ RECEIPT_STATUS[bar.status].short }}
                    </span>
                    <span class="h-1.5 flex-1 rounded-[3px] bg-idle-bg">
                        <span
                            class="crm-grow-x block h-1.5 rounded-[3px]"
                            :style="{
                                background: bar.color,
                                width: `${(receipts.by_status[bar.status] / receiptMax) * 100}%`,
                            }"
                        />
                    </span>
                    <span class="w-5 text-right font-semibold">
                        {{ receipts.by_status[bar.status] }}
                    </span>
                </Link>
            </div>
            <Link
                href="/receipts"
                class="mt-auto text-[13px] font-medium text-brand-strong hover:text-brand-hover"
            >
                Mở danh sách phiếu
            </Link>
        </section>

        <section
            v-if="debtors"
            class="crm-panel flex min-w-0 flex-[1_1_250px] flex-col px-4 pt-3.5 pb-3"
        >
            <div class="mb-2 flex items-center justify-between">
                <h2 class="crm-panel-title">Khách nợ nhiều nhất</h2>
                <span class="text-xs text-ink-3">Hiện tại</span>
            </div>
            <div
                v-if="debtors.top.length === 0"
                class="border-t border-line py-8 text-center text-[13px] text-ink-3"
            >
                Không có khách nào đang nợ.
            </div>
            <Link
                v-for="row in debtors.top"
                :key="row.id"
                :href="`/customers/${row.id}`"
                class="flex items-center gap-2.5 border-t border-line py-[9px] text-ink"
            >
                <span
                    class="flex size-[30px] flex-none items-center justify-center rounded-full bg-idle-bg text-[11px] font-semibold text-ink-2"
                >
                    {{ row.initials }}
                </span>
                <span class="min-w-0 flex-1 leading-[1.3]">
                    <span class="block truncate font-medium">
                        {{ row.name }}
                    </span>
                    <span class="block text-xs text-ink-3">
                        {{ row.stall?.name ?? '–' }}
                    </span>
                </span>
                <span class="font-semibold">
                    {{ moneyShort(row.debt_balance) }}
                </span>
            </Link>
            <div
                v-if="payables"
                class="mt-auto flex justify-between gap-2 border-t border-line pt-2.5 text-[13px]"
            >
                <span class="text-ink-3">
                    Nợ nhà cung cấp, {{ payables.count }} khoản
                </span>
                <Link
                    href="/payables"
                    class="font-semibold whitespace-nowrap text-brand-strong hover:text-brand-hover"
                >
                    {{ moneyShort(payables.amount) }}
                </Link>
            </div>
        </section>

        <section
            v-if="activity"
            class="crm-panel flex min-w-0 flex-[1_1_250px] flex-col px-4 pt-3.5 pb-1 text-[13px]"
        >
            <h2 class="crm-panel-title mb-3">Hoạt động gần đây</h2>
            <div
                v-if="activity.length === 0"
                class="pb-6 text-center text-ink-3"
            >
                Chưa có hoạt động nào.
            </div>
            <div
                v-for="(row, index) in activity.slice(0, 5)"
                :key="row.id"
                class="flex gap-2.5"
            >
                <span class="flex w-2 flex-none flex-col items-center pt-1.5">
                    <span
                        class="size-2 flex-none rounded-full"
                        :style="{ background: activityColor(row) }"
                    />
                    <span
                        v-if="index < Math.min(activity.length, 5) - 1"
                        class="mt-1 w-px flex-1 bg-border"
                    />
                </span>
                <span class="min-w-0 flex-1 pb-3 leading-[1.4]">
                    <span class="block">{{ activityText(row) }}</span>
                    <span class="block text-xs text-ink-3">
                        {{ dateTime(row.created_at) }}
                    </span>
                </span>
            </div>
        </section>
    </div>
</template>
