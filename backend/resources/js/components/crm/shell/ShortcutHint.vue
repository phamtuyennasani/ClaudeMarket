<script setup lang="ts">
import { GO_PREFIX, GROUP_TITLE, goPending, keyCap } from '@/lib/shortcuts';

// Dòng nhắc ở cuối màn hình sau khi bấm G: đang chờ phím của trang.
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-0 bottom-6 z-50 flex justify-center px-4"
        role="status"
        aria-live="polite"
    >
        <div
            v-if="goPending"
            class="crm-pop flex items-center gap-2.5 rounded-xl bg-ink px-3.5 py-2 text-[13px] text-card shadow-[0_12px_32px_rgba(16,41,31,0.28)]"
        >
            <kbd
                class="min-w-6 rounded-[5px] bg-card px-1.5 text-center font-sans text-xs leading-5 font-bold text-ink"
            >
                {{ keyCap(GO_PREFIX) }}
            </kbd>
            <span>
                <b class="font-semibold">{{ GROUP_TITLE.go }}:</b>
                bấm tiếp phím của trang. Bấm ? để xem các phím, Esc để thôi.
            </span>
        </div>
    </div>
</template>
