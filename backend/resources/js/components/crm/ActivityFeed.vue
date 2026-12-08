<script setup lang="ts">
import { dayMonth, time } from '@/lib/format';
import type { ActivityRow } from '@/types';

// Dòng thời gian của N04 Lịch sử thay đổi theo bộ mẫu: chấm xanh nối nhau bằng một đường kẻ,
// dòng đầu là việc đã làm, dòng hai là giá trị trước "thành" giá trị sau, dòng cuối là thời điểm và người làm.
withDefaults(defineProps<{ items: ActivityRow[]; showStall?: boolean }>(), {
    showStall: true,
});

function headline(row: ActivityRow): string {
    const text =
        row.text ?? `${row.action_label}${row.target ? ` ${row.target}` : ''}`;

    return text.charAt(0).toUpperCase() + text.slice(1);
}

function isAlert(row: ActivityRow): boolean {
    return row.action.endsWith('cancelled') || row.action.endsWith('deleted');
}
</script>

<template>
    <ol class="flex flex-col text-[13.5px]">
        <li v-for="(row, index) in items" :key="row.id" class="flex gap-2.5">
            <span class="flex w-2 flex-none flex-col items-center pt-1.5">
                <span
                    class="size-2 flex-none rounded-full"
                    :class="isAlert(row) ? 'bg-danger-fg' : 'bg-brand'"
                />
                <span
                    v-if="index < items.length - 1"
                    class="mt-1 w-px flex-1 bg-border"
                />
            </span>
            <span class="flex min-w-0 flex-1 flex-col pb-3">
                <span class="text-ink">{{ headline(row) }}</span>
                <span v-if="row.before || row.after" class="text-xs text-ink-3">
                    {{ row.before ?? 'chưa có' }}
                    <span class="text-ink-4">thành</span>
                    {{ ' ' }}
                    <span class="font-semibold">{{
                        row.after ?? 'trống'
                    }}</span>
                </span>
                <span class="text-xs text-ink-4">
                    {{ dayMonth(row.created_at) }} {{ time(row.created_at) }},
                    {{ row.user?.name ?? 'Hệ thống'
                    }}<template v-if="showStall && row.stall"
                        >, {{ row.stall.name }}</template
                    >
                </span>
            </span>
        </li>
    </ol>
</template>
