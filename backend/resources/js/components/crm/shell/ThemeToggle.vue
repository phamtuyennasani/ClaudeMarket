<script setup lang="ts">
import { computed } from 'vue';
import {
    APPEARANCE_LABELS,
    APPEARANCE_ORDER,
    useAppearance,
} from '@/composables/useAppearance';
import { IconMonitor, IconMoon, IconSun } from '@/lib/icons';

// Nút Giao diện trên thanh trên: bấm để đổi lần lượt Sáng, Tối, Tự động (theo hệ điều hành).
// Biểu tượng cho biết chế độ đang dùng: mặt trời, mặt trăng, màn hình.
const { appearance, cycleAppearance } = useAppearance();

const ICONS = { light: IconSun, dark: IconMoon, system: IconMonitor };

const icon = computed(() => ICONS[appearance.value]);

const label = computed(() => {
    const next =
        APPEARANCE_ORDER[
            (APPEARANCE_ORDER.indexOf(appearance.value) + 1) %
                APPEARANCE_ORDER.length
        ];
    const current =
        appearance.value === 'system'
            ? 'Tự động theo hệ điều hành'
            : APPEARANCE_LABELS[appearance.value];

    return `Giao diện: ${current}. Bấm để chuyển sang ${APPEARANCE_LABELS[next]}`;
});
</script>

<template>
    <button
        type="button"
        class="flex size-10 flex-none items-center justify-center rounded-[11px] border border-field bg-hover text-brand-deep hover:bg-pick focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand max-sm:hidden"
        :aria-label="label"
        :title="label"
        data-test="theme-toggle"
        @click="cycleAppearance"
    >
        <component :is="icon" width="20" height="20" stroke-width="2.1" />
    </button>
</template>
