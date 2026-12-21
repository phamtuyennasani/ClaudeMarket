<script setup lang="ts">
import { useElementSize } from '@vueuse/core';
import { computed, ref, watch } from 'vue';

// Biểu đồ đường theo bộ mẫu: trục dọc năm mốc, rê chuột để xem từng ngày; chưa rê thì ô chú thích đứng ở ngày cao nhất.
// Hai cách vẽ:
// - Một chỉ số so với kỳ trước (current, previous): kỳ này nét liền xanh có nền mờ, kỳ trước nét đứt xám.
// - Nhiều đường cùng đơn vị (series), ví dụ doanh thu, tiền thực tế, phát sinh: mỗi đường một màu, không có kỳ trước.

export type ChartSeries = {
    key: string;
    label: string;
    /** Màu của đường, giá trị CSS, ví dụ "var(--color-chart-blue)". */
    color: string;
    values: number[];
};

const props = withDefaults(
    defineProps<{
        /** Nhãn trục ngang của kỳ này, ví dụ "06/12". */
        labels: string[];
        /** Dòng đầu của ô chú thích, ví dụ "Chủ nhật, 06/12". */
        titles?: string[];
        current?: number[];
        previous?: number[];
        /** Ngày tương ứng của kỳ trước, ví dụ "29/11". */
        previousLabels?: string[];
        /** Có thì vẽ nhiều đường, bỏ qua current và previous. */
        series?: ChartSeries[];
        /** Định dạng giá trị trong ô chú thích. */
        format?: (value: number) => string;
        /** Chia giá trị cho số này khi ghi trục dọc, ví dụ 1.000.000 để ghi theo triệu. */
        scale?: number;
        /** Tên đơn vị của trục dọc, ghi ở dòng chú thích dưới biểu đồ. */
        unit?: string;
    }>(),
    {
        titles: () => [],
        current: () => [],
        previous: () => [],
        previousLabels: () => [],
        series: () => [],
        format: (value: number) => String(value),
        scale: 1,
        unit: '',
    },
);

const multi = computed(() => props.series.length > 0);
const size = computed(() =>
    multi.value ? props.series[0].values.length : props.current.length,
);
const cur = computed(() => props.current.map((v) => v / props.scale));
const prev = computed(() =>
    props.previous.slice(0, size.value).map((v) => v / props.scale),
);
const lines = computed(() =>
    props.series.map((s) => ({
        ...s,
        scaled: s.values.slice(0, size.value).map((v) => v / props.scale),
    })),
);

/** Bước của trục dọc: số tròn gần nhất để bốn khoảng phủ hết giá trị lớn nhất. */
const step = computed(() => {
    const max = multi.value
        ? Math.max(0, ...lines.value.flatMap((line) => line.scaled))
        : Math.max(0, ...cur.value, ...prev.value);

    if (max <= 0) {
        return 1;
    }

    const raw = max / 4;
    const mag = 10 ** Math.floor(Math.log10(raw));
    const norm = raw / mag;
    const nice = [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].find((n) => norm <= n);

    return (nice ?? 10) * mag;
});

const top = computed(() => step.value * 4);

const yTicks = computed(() => {
    const digits = step.value < 1 ? 2 : step.value % 1 !== 0 ? 1 : 0;
    const format = new Intl.NumberFormat('vi-VN', {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });

    return [4, 3, 2, 1, 0].map((i) => format.format(step.value * i));
});

function f1(value: number): string {
    return value.toFixed(1);
}

/** Đường cong mềm đi qua mọi điểm; mỗi ngày nằm giữa ô của nó trên trục ngang. */
function pathOf(values: number[]): { d: string; area: string } {
    if (values.length === 0) {
        return { d: '', area: '' };
    }

    const points = values.map((v, i) => [
        ((i + 0.5) / values.length) * 1000,
        240 - (Math.max(v, 0) / top.value) * 240,
    ]);
    let d = `M${f1(points[0][0])} ${f1(points[0][1])}`;

    for (let i = 0; i < points.length - 1; i++) {
        const p0 = points[i - 1] ?? points[i];
        const p1 = points[i];
        const p2 = points[i + 1];
        const p3 = points[i + 2] ?? p2;

        // Điểm điều khiển không được vượt khỏi khung, để đường cong không võng xuống dưới trục 0.
        const c1 = Math.min(240, Math.max(0, p1[1] + (p2[1] - p0[1]) / 6));
        const c2 = Math.min(240, Math.max(0, p2[1] - (p3[1] - p1[1]) / 6));

        d += ` C${f1(p1[0] + (p2[0] - p0[0]) / 6)} ${f1(c1)} ${f1(p2[0] - (p3[0] - p1[0]) / 6)} ${f1(c2)} ${f1(p2[0])} ${f1(p2[1])}`;
    }

    return {
        d,
        area: `${d} L${f1(points[points.length - 1][0])} 240 L${f1(points[0][0])} 240 Z`,
    };
}

const curPath = computed(() => pathOf(cur.value));
const prevPath = computed(() => pathOf(prev.value));
const linePaths = computed(() =>
    lines.value.map((line) => ({
        key: line.key,
        color: line.color,
        d: pathOf(line.scaled).d,
    })),
);

const hover = ref<number | null>(null);

watch(
    () => [props.current, props.series],
    () => {
        hover.value = null;
    },
);

/** Vị trí theo chiều dọc của một giá trị, tính bằng phần trăm từ đỉnh khung. */
function topOf(value: number | undefined): number {
    return (1 - Math.max(value ?? 0, 0) / top.value) * 100;
}

const mark = computed(() => {
    if (size.value === 0) {
        return null;
    }

    // Ô chú thích mặc định đứng ở ngày cao nhất của đường đầu tiên.
    const base = multi.value ? lines.value[0].scaled : cur.value;
    const peak = base.indexOf(Math.max(...base));
    const index =
        hover.value !== null && hover.value < size.value
            ? hover.value
            : Math.max(peak, 0);
    const left = ((index + 0.5) / size.value) * 100;
    const dots = multi.value
        ? lines.value.map((line) => ({
              key: line.key,
              color: line.color,
              top: topOf(line.scaled[index]),
          }))
        : [
              {
                  key: 'current',
                  color: 'var(--color-chart-green)',
                  top: topOf(cur.value[index]),
              },
          ];
    const highest = Math.min(...dots.map((dot) => dot.top));

    return {
        index,
        ratio: left / 100,
        left: `${f1(left)}%`,
        dots: dots.map((dot) => ({ ...dot, top: `${f1(dot.top)}%` })),
        tipTop: `${f1(Math.min(78, Math.max(16, highest)))}%`,
    };
});

// Ô chú thích không được tràn khỏi khung vẽ. Quá 62% bề ngang thì nằm bên trái vạch, còn lại nằm bên phải;
// bên đó không đủ chỗ thì đổi bên, khung hẹp hơn cả hai bên (điện thoại) thì ép sát mép khung.
const TIP_GAP = 14;
const plot = ref<HTMLElement | null>(null);
const tip = ref<HTMLElement | null>(null);
const { width: plotWidth } = useElementSize(plot);
const { width: tipWidth } = useElementSize(tip, undefined, {
    box: 'border-box',
});

const tipStyle = computed(() => {
    if (!mark.value) {
        return {};
    }

    const room = plotWidth.value;
    const width = tipWidth.value;

    // Chưa đo được bề rộng (lần vẽ đầu): giấu ô ở mép trái để không đẩy trang tràn ngang.
    if (room === 0 || width === 0) {
        return {
            left: '0px',
            top: mark.value.tipTop,
            transform: 'translateY(-50%)',
            visibility: 'hidden' as const,
        };
    }

    const x = mark.value.ratio * room;
    const onRight = x + TIP_GAP;
    const onLeft = x - TIP_GAP - width;
    const fitsRight = onRight + width <= room;
    const fitsLeft = onLeft >= 0;
    const preferLeft = mark.value.ratio > 0.62;
    const side =
        preferLeft && fitsLeft
            ? onLeft
            : fitsRight
              ? onRight
              : fitsLeft
                ? onLeft
                : onRight;

    return {
        left: `${f1(Math.min(Math.max(side, 0), Math.max(room - width, 0)))}px`,
        top: mark.value.tipTop,
        transform: 'translateY(-50%)',
    };
});

/** Kỳ dài thì chỉ ghi vài nhãn để không chồng chữ, luôn giữ nhãn của ngày cuối. */
const axis = computed(() => {
    const count = size.value;
    const every = count <= 14 ? 1 : count <= 31 ? 5 : 7;

    return props.labels.map((label, i) =>
        (count - 1 - i) % every === 0 ? label : '',
    );
});
</script>

<template>
    <div class="flex gap-2.5">
        <div
            class="-mt-1.5 flex h-[252px] flex-none flex-col justify-between text-right text-xs leading-3 text-ink-3"
        >
            <span v-for="(tick, i) in yTicks" :key="i">{{ tick }}</span>
        </div>
        <div class="min-w-0 flex-1">
            <div ref="plot" class="relative h-60" @mouseleave="hover = null">
                <div class="absolute inset-x-0 top-0 h-px bg-line" />
                <div class="absolute inset-x-0 top-1/4 h-px bg-line" />
                <div class="absolute inset-x-0 top-1/2 h-px bg-line" />
                <div class="absolute inset-x-0 top-3/4 h-px bg-line" />
                <div class="absolute inset-x-0 bottom-0 h-px bg-field" />
                <svg
                    class="crm-reveal absolute inset-0 size-full overflow-visible"
                    role="img"
                    :aria-label="
                        multi
                            ? `Biểu đồ đường: ${series.map((s) => s.label).join(', ')}`
                            : 'Biểu đồ đường so sánh kỳ này với kỳ trước'
                    "
                    viewBox="0 0 1000 240"
                    preserveAspectRatio="none"
                >
                    <template v-if="multi">
                        <path
                            v-for="line in linePaths"
                            :key="line.key"
                            :d="line.d"
                            fill="none"
                            :style="{ stroke: line.color }"
                            stroke-width="2"
                            vector-effect="non-scaling-stroke"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                        />
                    </template>
                    <template v-else>
                        <path
                            :d="curPath.area"
                            class="fill-chart-green"
                            fill-opacity=".08"
                        />
                        <path
                            :d="prevPath.d"
                            fill="none"
                            class="stroke-chart-gray"
                            stroke-width="1.5"
                            stroke-dasharray="5 5"
                            vector-effect="non-scaling-stroke"
                            stroke-linecap="round"
                        />
                        <path
                            :d="curPath.d"
                            fill="none"
                            class="stroke-chart-green"
                            stroke-width="2"
                            vector-effect="non-scaling-stroke"
                            stroke-linejoin="round"
                            stroke-linecap="round"
                        />
                    </template>
                </svg>
                <template v-if="mark">
                    <div
                        class="absolute inset-y-0 w-px bg-chart-gray"
                        :style="{ left: mark.left }"
                    />
                    <div
                        v-for="dot in mark.dots"
                        :key="dot.key"
                        class="absolute -mt-[7px] -ml-[7px] size-[14px] rounded-full border-2 border-card"
                        :style="{
                            left: mark.left,
                            top: dot.top,
                            background: dot.color,
                        }"
                    />
                </template>
                <div class="absolute inset-0 flex">
                    <div
                        v-for="i in size"
                        :key="i"
                        class="flex-1"
                        @mouseenter="hover = i - 1"
                    />
                </div>
                <div
                    v-if="mark"
                    ref="tip"
                    class="pointer-events-none absolute z-[5] min-w-[168px] rounded-[10px] border border-border bg-card px-3 py-2.5 text-xs whitespace-nowrap shadow-[0_8px_24px_rgba(16,41,31,0.14)]"
                    :style="tipStyle"
                >
                    <div class="mb-1.5 text-ink-3">
                        {{ titles[mark.index] ?? labels[mark.index] }}
                    </div>
                    <template v-if="multi">
                        <div
                            v-for="(line, i) in series"
                            :key="line.key"
                            class="flex items-center gap-2"
                            :class="{ 'mt-[3px]': i > 0 }"
                        >
                            <span
                                class="h-0 w-3 border-t-2"
                                :style="{ borderColor: line.color }"
                            />
                            <span class="text-ink-3">{{ line.label }}</span>
                            <span class="ml-auto pl-3 font-semibold text-ink">
                                {{ format(line.values[mark.index] ?? 0) }}
                            </span>
                        </div>
                    </template>
                    <template v-else>
                        <div class="flex items-center gap-2">
                            <span
                                class="h-0 w-3 border-t-2 border-chart-green"
                            />
                            <span class="text-sm font-semibold text-ink">
                                {{ format(current[mark.index]) }}
                            </span>
                            <span class="ml-auto text-ink-3">kỳ này</span>
                        </div>
                        <div
                            v-if="previous[mark.index] !== undefined"
                            class="mt-[3px] flex items-center gap-2"
                        >
                            <span
                                class="h-0 w-3 border-t-2 border-dashed border-chart-gray"
                            />
                            <span class="font-semibold text-ink">
                                {{ format(previous[mark.index]) }}
                            </span>
                            <span class="ml-auto pl-2.5 text-ink-3">
                                ngày {{ previousLabels[mark.index] }}
                            </span>
                        </div>
                    </template>
                </div>
            </div>
            <div class="mt-2 flex text-xs text-ink-3">
                <span
                    v-for="(label, i) in axis"
                    :key="i"
                    class="flex w-0 flex-[1_1_0] justify-center text-center whitespace-nowrap"
                >
                    {{ label }}
                </span>
            </div>
            <div class="mt-1.5 text-xs text-ink-4">
                <template v-if="unit">Đơn vị: {{ unit }}. </template>Rê chuột
                lên biểu đồ để xem từng ngày.
            </div>
        </div>
    </div>
</template>
