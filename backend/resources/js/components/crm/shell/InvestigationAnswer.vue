<script lang="ts">
export type Investigation = {
    findings: {
        ref: string;
        index: number;
        scope: string;
        group: string;
        title: string;
        text: string;
        trend: 'up' | 'down' | 'flat' | 'absent';
    }[];
    highlight: string | null;
    stop: 'complete' | 'limit' | 'partial' | 'timeout';
    calls: number;
    missing: string[];
};
</script>

<script setup lang="ts">
import { date } from '@/lib/format';
import { IconArrow } from '@/lib/icons';
import AssistantFace from './AssistantFace.vue';
import type { Analysis } from './AnalysisAnswer.vue';

defineProps<{ report: Investigation; first: Analysis }>();
defineEmits<{ jump: [index: number] }>();
const notices = {
    complete: '',
    limit: 'Mình đã xem đủ 5 bảng trong lượt này. Bạn có thể hỏi tiếp về một nhóm cụ thể.',
    partial:
        'Mình chưa hoàn tất các bước tiếp theo. Đây là những số liệu đã kiểm tra được.',
    timeout:
        'Đã hết thời gian phân tích. Mình gửi bạn những phần đã kiểm tra được.',
};
function period(from: string | null, to: string | null) {
    return from === to ? date(from) : date(from) + ' – ' + date(to);
}
</script>

<template>
    <section
        aria-label="Phân tích nguyên nhân"
        class="overflow-hidden rounded-2xl rounded-tl-sm border border-brand-line bg-card shadow-xs"
    >
        <header class="flex items-center gap-2.5 bg-brand-tint px-3.5 py-3">
            <AssistantFace avatar />
            <div class="min-w-0 grow">
                <h3
                    class="flex flex-wrap items-center justify-between gap-x-1 font-semibold text-brand-strong"
                >
                    Phân tích nguyên nhân
                    <span class="text-xs font-medium"
                        >{{ report.calls }} bảng</span
                    >
                </h3>
                <p class="mt-0.5 text-xs leading-relaxed text-ink-2">
                    {{ period(first.from, first.to) }} so với
                    {{ period(first.compare_from, first.compare_to) }}
                </p>
            </div>
        </header>
        <ol class="divide-y divide-border">
            <li v-for="item in report.findings" :key="item.ref">
                <button
                    type="button"
                    class="block w-full space-y-1 px-3.5 py-3 text-left wrap-anywhere hover:bg-subtle"
                    @click="$emit('jump', item.index)"
                >
                    <span class="flex items-start justify-between gap-2">
                        <strong class="font-semibold">{{ item.title }}</strong>
                        <span
                            class="flex shrink-0 items-center gap-1 pt-0.5 text-xs font-medium text-brand-strong"
                        >
                            Bảng {{ item.index + 1 }}
                            <IconArrow class="size-3.5 rotate-90" />
                        </span>
                    </span>
                    <span
                        v-if="item.index > 0"
                        class="flex flex-wrap items-center gap-1.5 text-xs text-ink-3"
                    >
                        <span
                            v-if="item.ref === report.highlight"
                            class="rounded-md bg-brand-soft px-1.5 py-0.5 font-medium text-brand-strong"
                            >Đáng chú ý</span
                        >
                        {{ item.group
                        }}<template v-if="item.scope !== first.scope">
                            · {{ item.scope }}</template
                        >
                    </span>
                    <span
                        class="block text-[13px] leading-relaxed text-ink-2"
                        >{{ item.text }}</span
                    >
                </button>
            </li>
        </ol>
        <p
            v-if="notices[report.stop] || report.missing.length"
            role="status"
            class="border-t border-border bg-subtle px-3.5 py-2.5 text-xs leading-relaxed text-ink-2"
        >
            {{ notices[report.stop] }}
            <span v-if="report.missing.length" class="block"
                >Chưa kiểm tra được trong phạm vi này ·
                {{ report.missing.join(' · ') }}</span
            >
        </p>
    </section>
</template>
