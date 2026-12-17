<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { IconChart, IconDownload } from '@/lib/icons';
import { xsrfToken } from '@/lib/push';
import LineChart from '../LineChart.vue';

type Column = {
    key: string;
    label: string;
    format: 'money' | 'quantity' | 'count' | 'days' | 'percent';
};
type ReportRow = { label: string; unit: string; values: (number | null)[] };
export type Presentation = {
    title: string;
    scope: string;
    as_of: string;
    columns: Column[];
    rows: ReportRow[];
    total: number;
    calendar: boolean;
    warnings: string[];
    ticket: string;
};
const props = defineProps<{ sheet: Presentation }>();
const index = ref(0),
    mode = ref<'rank' | 'line' | 'share' | 'table'>(
        props.sheet.calendar ? 'line' : 'rank',
    );
const expanded = ref(false);
const printing = ref(false);
const exporting = ref(false);
const error = ref('');
const column = computed(() => props.sheet.columns[index.value]);
const units = computed(() =>
    column.value.format === 'quantity'
        ? [...new Set(props.sheet.rows.map((r) => r.unit))]
        : [],
);
const unit = ref('');
watch(
    units,
    (list) => {
        unit.value = list[0] ?? '';
    },
    { immediate: true },
);
const rows = computed(() =>
    props.sheet.rows.filter(
        (row) => !units.value.length || row.unit === unit.value,
    ),
);
const points = computed(() =>
    rows.value
        .map((row) => ({ name: row.label, value: row.values[index.value] }))
        .filter(
            (p): p is { name: string; value: number } =>
                typeof p.value === 'number' && Number.isFinite(p.value),
        ),
);
const amount = (n: number | null, c: Column = column.value, u = unit.value) =>
    n == null
        ? '—'
        : n.toLocaleString('vi-VN', { maximumFractionDigits: 3 }) +
          {
              money: ' đ',
              quantity: u ? ' ' + u : '',
              percent: '%',
              days: ' ngày',
              count: '',
          }[c.format];
const highest = computed(() =>
    Math.max(0, ...points.value.map((p) => p.value)),
);
const lowest = computed(() => Math.min(0, ...points.value.map((p) => p.value)));
const width = computed(() => highest.value - lowest.value || 1);
const zero = computed(() => (-lowest.value / width.value) * 100);
const bars = computed(() =>
    points.value.slice(0, expanded.value ? points.value.length : 5),
);
const total = computed(() => points.value.reduce((v, p) => v + p.value, 0));
const colors = [
    '#0c845a',
    '#3689be',
    '#d88325',
    '#9566bb',
    '#2f9a98',
    '#8e8354',
];
const shareable = computed(
    () =>
        points.value.length >= 2 &&
        points.value.length <= 6 &&
        total.value > 0 &&
        lowest.value >= 0 &&
        points.value.length === rows.value.length &&
        [
            'revenue',
            'sales_paid',
            'debt_balance',
            'expenses_total',
            'new_debt',
            'stock_qty',
            'base_qty',
            'collected',
            'shift_count',
        ].includes(column.value.key),
);
const wheel = computed(() => {
    let previous = 0;
    const parts = points.value.map((p, i) => {
        const next = previous + (p.value / total.value) * 100;
        const slice = colors[i] + ' ' + previous + '% ' + next + '%';
        previous = next;
        return slice;
    });
    return 'conic-gradient(' + parts.join(',') + ')';
});
const ordered = computed(() => {
    const key = (name: string) =>
        name.includes('/') ? name.split('/').reverse().join('-') : name;
    return [...points.value].sort((a, b) =>
        key(a.name).localeCompare(key(b.name)),
    );
});
const timeline = computed(
    () =>
        props.sheet.calendar &&
        lowest.value >= 0 &&
        ordered.value.length > 1 &&
        ordered.value.length === rows.value.length,
);
const activeMode = computed(() =>
    (mode.value === 'line' && !timeline.value) ||
    (mode.value === 'share' && !shareable.value)
        ? 'rank'
        : mode.value,
);
const normalized = (n: number) => (n / width.value) * 100;
async function download() {
    if (exporting.value) return;
    error.value = '';
    exporting.value = true;
    try {
        const response = await fetch('/reports/assistant/excel', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ ticket: props.sheet.ticket }),
        });
        if (response.status === 410) {
            error.value =
                'Lượt tải đã hết hạn sau 10 phút. Bạn hỏi lại Mầm để lấy số liệu mới nhé.';
            return;
        }
        if (
            !response.ok ||
            !response.headers.get('content-type')?.includes('spreadsheetml')
        )
            throw new Error();
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = 'Mam-' + props.sheet.as_of.replace(/\D/g, '') + '.xlsx';
        link.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 30000);
    } catch {
        error.value =
            'Chưa tải được báo cáo. Bạn kiểm tra phiên đăng nhập và quyền xem nhé.';
    } finally {
        exporting.value = false;
    }
}
async function print() {
    printing.value = true;
    await nextTick();
    try {
        window.print();
    } finally {
        printing.value = false;
    }
}
</script>

<template>
    <section
        class="min-w-0 space-y-2.5 rounded-2xl border border-border bg-card p-3 text-xs"
        aria-label="Bảng và biểu đồ báo cáo"
    >
        <div class="flex items-center justify-between gap-2">
            <span
                class="flex min-w-0 items-center gap-1.5 font-semibold text-brand-strong"
                ><IconChart class="size-4 shrink-0" />{{ sheet.title }}</span
            >
            <div class="flex shrink-0 items-center gap-1">
                <button
                    type="button"
                    class="rounded-md px-2 py-1.5 text-ink-2 hover:bg-subtle"
                    title="In hoặc lưu PDF các dòng báo cáo"
                    @click="print"
                >
                    In / PDF
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-md bg-brand-tint px-2 py-1.5 font-medium text-brand-strong"
                    title="Tải Excel các dòng báo cáo trong 10 phút"
                    :disabled="exporting"
                    @click="download"
                >
                    <IconDownload class="size-3.5" />{{
                        exporting ? 'Đang tải' : 'Excel'
                    }}
                </button>
            </div>
        </div>
        <p v-if="error" role="alert" class="text-red-700">{{ error }}</p>
        <template v-if="sheet.rows.length === 1">
            <div class="grid grid-cols-2 gap-1.5">
                <div
                    v-for="(c, j) in sheet.columns"
                    :key="c.key"
                    class="rounded-lg bg-subtle p-2.5"
                    :class="{ 'col-span-2': sheet.columns.length === 1 }"
                >
                    <div class="text-ink-3">{{ c.label }}</div>
                    <div
                        class="mt-1 text-[15px] font-semibold break-words tabular-nums"
                    >
                        {{
                            amount(
                                sheet.rows[0].values[j],
                                c,
                                sheet.rows[0].unit,
                            )
                        }}
                    </div>
                </div>
            </div>
            <p
                v-if="sheet.rows[0].label !== 'Tổng cộng'"
                class="font-medium text-ink-2"
            >
                {{ sheet.rows[0].label }}
            </p>
        </template>
        <template v-else>
            <div class="flex flex-wrap items-center gap-1">
                <select
                    v-if="sheet.columns.length > 1"
                    v-model.number="index"
                    aria-label="Chỉ số biểu đồ"
                    class="min-w-0 rounded-lg border border-border bg-card px-2 py-1.5 text-xs font-medium"
                >
                    <option
                        v-for="(c, j) in sheet.columns"
                        :key="c.key"
                        :value="j"
                    >
                        {{ c.label }}
                    </option>
                </select>
                <span v-else class="mr-auto font-medium">{{
                    column.label
                }}</span>
                <select
                    v-if="units.length > 1"
                    v-model="unit"
                    aria-label="Đơn vị biểu đồ"
                    class="max-w-20 rounded-md border border-border bg-card p-1.5"
                >
                    <option v-for="u in units" :key="u" :value="u">
                        {{ u }}
                    </option>
                </select>
                <div class="ml-auto flex gap-0.5 rounded-lg bg-subtle p-0.5">
                    <template
                        v-for="(title, key) in {
                            rank: 'Thanh',
                            line: 'Đường',
                            share: 'Tỷ lệ',
                            table: 'Bảng',
                        }"
                        :key="key"
                    >
                        <button
                            v-if="
                                (key !== 'line' || timeline) &&
                                (key !== 'share' || shareable)
                            "
                            type="button"
                            class="rounded-md px-2 py-1.5"
                            :aria-pressed="activeMode === key"
                            :class="
                                activeMode === key
                                    ? 'bg-card font-semibold text-brand-strong shadow-sm'
                                    : 'text-ink-3'
                            "
                            @click="mode = key"
                        >
                            {{ title }}
                        </button>
                    </template>
                </div>
            </div>
            <div
                v-if="activeMode === 'table'"
                class="max-h-56 overflow-auto rounded-lg border border-border"
            >
                <table class="w-full whitespace-nowrap tabular-nums">
                    <thead class="sticky top-0 bg-subtle">
                        <tr>
                            <th class="p-2 text-left">Nhóm</th>
                            <th
                                v-for="c in sheet.columns"
                                :key="c.key"
                                class="p-2 text-right"
                            >
                                {{ c.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, i) in rows"
                            :key="i"
                            class="border-t border-border"
                        >
                            <td class="max-w-40 p-2 whitespace-normal">
                                {{ row.label }}
                            </td>
                            <td
                                v-for="(c, j) in sheet.columns"
                                :key="c.key"
                                class="p-2 text-right"
                            >
                                {{ amount(row.values[j], c, row.unit) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <template v-else-if="!points.length"
                ><p class="text-ink-3">
                    Chưa đủ số liệu để vẽ biểu đồ.
                </p></template
            >
            <div v-else-if="activeMode === 'line'">
                <LineChart
                    :labels="
                        ordered.map((p) =>
                            p.name.slice(0, 5).includes('/')
                                ? p.name.slice(0, 5)
                                : p.name.slice(5),
                        )
                    "
                    :titles="ordered.map((p) => p.name)"
                    :current="ordered.map((p) => p.value)"
                    :format="(n) => amount(n)"
                    :scale="
                        Math.max(Math.abs(lowest), highest) >= 1e6 ? 1000000 : 1
                    "
                    :unit="
                        Math.max(Math.abs(lowest), highest) >= 1e6
                            ? 'triệu'
                            : ''
                    "
                />
            </div>
            <div
                v-else-if="activeMode === 'share'"
                class="flex items-center gap-3"
            >
                <div
                    class="grid size-20 shrink-0 place-items-center rounded-full"
                    :style="{ background: wheel }"
                    aria-hidden="true"
                >
                    <div class="size-11 rounded-full bg-card" />
                </div>
                <div class="min-w-0 grow space-y-1.5">
                    <div
                        v-for="(p, i) in points"
                        :key="i"
                        class="flex items-center gap-1.5"
                    >
                        <span
                            class="size-2 shrink-0 rounded-full"
                            :style="{ backgroundColor: colors[i] }"
                        /><span class="min-w-0 grow wrap-anywhere">{{
                            p.name
                        }}</span>
                        <strong class="tabular-nums"
                            >{{
                                ((100 * p.value) / total).toLocaleString(
                                    'vi-VN',
                                    { maximumFractionDigits: 1 },
                                )
                            }}%</strong
                        >
                    </div>
                </div>
            </div>
            <div v-else class="max-h-60 space-y-2.5 overflow-y-auto">
                <div v-for="(p, i) in bars" :key="i">
                    <div class="mb-1 flex items-baseline justify-between gap-2">
                        <span class="min-w-0 wrap-anywhere text-ink-2">{{
                            p.name
                        }}</span
                        ><span class="shrink-0 font-medium tabular-nums">{{
                            amount(p.value)
                        }}</span>
                    </div>
                    <div class="relative h-1.5 rounded-full bg-subtle">
                        <div
                            class="absolute inset-y-0 rounded-full"
                            :class="p.value < 0 ? 'bg-amber-600' : 'bg-brand'"
                            :style="{
                                left:
                                    zero +
                                    Math.min(0, normalized(p.value)) +
                                    '%',
                                width: Math.abs(normalized(p.value)) + '%',
                            }"
                        />
                    </div>
                </div>
                <button
                    v-if="points.length > 5"
                    type="button"
                    class="py-1 font-medium text-brand-strong"
                    @click="expanded = !expanded"
                >
                    {{
                        expanded ? 'Thu gọn' : 'Xem ' + points.length + ' dòng'
                    }}
                </button>
            </div>
            <p v-if="activeMode === 'share'" class="text-ink-3">
                Tỷ lệ trong các dòng đang xem.
            </p>
            <p
                v-if="activeMode !== 'table' && points.length < rows.length"
                class="text-ink-3"
            >
                Đã bỏ {{ rows.length - points.length }} dòng thiếu số liệu khỏi
                biểu đồ.
            </p>
        </template>
        <p class="text-[11px] leading-relaxed text-ink-3">
            {{ sheet.as_of }} · {{ sheet.rows.length }}/{{
                sheet.total
            }}
            dòng<span v-if="units.length > 1">
                · Biểu đồ tách riêng từng đơn vị.</span
            >
        </p>
        <Teleport v-if="printing" to="body"
            ><div class="mam-print">
                <h1>{{ sheet.title }}</h1>
                <p>Mầm · {{ sheet.as_of }} · {{ sheet.scope }}</p>
                <table>
                    <thead>
                        <tr>
                            <th>Nhóm</th>
                            <th v-for="c in sheet.columns" :key="c.key">
                                {{ c.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, i) in sheet.rows" :key="i">
                            <td>{{ row.label }}</td>
                            <td v-for="(c, j) in sheet.columns" :key="c.key">
                                {{ amount(row.values[j], c, row.unit) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-for="note in sheet.warnings" :key="note">{{ note }}</p>
            </div></Teleport
        >
    </section>
</template>
<style>
.mam-print {
    display: none;
}
@media print {
    body:has(> .mam-print) > :not(.mam-print) {
        display: none !important;
    }
    body:has(> .mam-print),
    html:has(.mam-print) {
        overflow: visible !important;
        height: auto !important;
    }
    .mam-print {
        display: block;
        color: #111;
        background: white;
        font-size: 10pt;
        padding: 12pt;
    }
    .mam-print h1 {
        font-size: 17pt;
        font-weight: bold;
    }
    .mam-print p {
        margin: 10pt 0;
    }
    .mam-print table {
        width: 100%;
        border-collapse: collapse;
    }
    .mam-print th,
    .mam-print td {
        padding: 6pt;
        border: 1px solid #aaa;
        text-align: right;
    }
    .mam-print td:first-child,
    .mam-print th:first-child {
        text-align: left;
    }
    .mam-print tr {
        break-inside: avoid;
    }
}
</style>
