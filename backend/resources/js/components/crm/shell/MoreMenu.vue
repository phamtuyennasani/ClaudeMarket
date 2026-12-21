<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import {
    APPEARANCE_LABELS,
    APPEARANCE_ORDER,
    useAppearance,
} from '@/composables/useAppearance';
import {
    IconDownload,
    IconHelp,
    IconMonitor,
    IconMoon,
    IconMore,
    IconRight,
    IconSun,
    IconTablet,
} from '@/lib/icons';
import { canPrompt, needsManualInstall } from '@/lib/pwa';

// Nút "Tiện ích" trên thanh trên, chỉ hiện trên điện thoại (dưới 640px): gom App vựa, Cài ứng dụng, Trợ giúp và
// Giao diện sáng, tối vào một bảng, để thanh trên còn chỗ cho tên trang. Ba dòng đầu mở đúng bảng của nút gốc
// (AppDownload, InstallApp, HelpMenu): các nút gốc vẫn nằm trong trang, trên điện thoại chỉ ẩn nút bấm.
// Dòng nào nút gốc không hiện (chưa có APK, trình duyệt không cho cài) thì ở đây cũng không hiện.
defineProps<{
    /** Có bản app vựa chưa xem: nút và dòng App vựa mang chấm đỏ. */
    appFresh?: boolean;
}>();

const emit = defineEmits<{ app: []; install: []; help: [] }>();

const page = usePage();
const root = ref<HTMLElement | null>(null);
const open = ref(false);
const { appearance, updateAppearance } = useAppearance();

const hasApp = computed(() => (page.props.app_release ?? null) !== null);
const canInstall = computed(() => canPrompt.value || needsManualInstall.value);

const THEME_ICONS = { light: IconSun, dark: IconMoon, system: IconMonitor };

onClickOutside(root, () => (open.value = false));

watch(
    () => page.url,
    () => (open.value = false),
);

/** Đóng bảng này rồi báo ra ngoài ngay trong lượt bấm, để hộp cài của trình duyệt vẫn tính là do người dùng bấm. */
function pick(action: 'app' | 'install' | 'help') {
    open.value = false;

    if (action === 'app') {
        emit('app');
    } else if (action === 'install') {
        emit('install');
    } else {
        emit('help');
    }
}
</script>

<template>
    <div ref="root" class="relative flex-none sm:hidden">
        <button
            type="button"
            class="relative flex size-9 items-center justify-center rounded-lg border border-border bg-card text-ink-2 hover:bg-hover"
            :aria-label="appFresh ? 'Tiện ích, có bản app vựa mới' : 'Tiện ích'"
            :aria-expanded="open"
            aria-haspopup="menu"
            data-test="more-menu"
            @click="open = !open"
            @keydown.esc="open = false"
        >
            <IconMore width="18" height="18" />
            <span
                v-if="appFresh"
                class="absolute -top-[4px] -right-[4px] size-2.5 rounded-full border-2 border-card bg-alert"
                aria-hidden="true"
            />
        </button>

        <div
            v-if="open"
            class="crm-pop fixed top-14 right-3 left-3 z-50 overflow-hidden rounded-[14px] border border-border bg-card text-left shadow-[0_18px_44px_rgba(16,41,31,0.2)]"
            role="menu"
            @keydown.esc="open = false"
        >
            <div class="border-b border-border bg-canvas px-4 py-2.5">
                <span
                    class="text-[11.5px] font-bold tracking-[0.06em] text-ink-2"
                >
                    TIỆN ÍCH
                </span>
            </div>
            <div class="flex flex-col gap-0.5 p-2">
                <button
                    v-if="hasApp"
                    type="button"
                    role="menuitem"
                    class="flex min-h-12 items-center gap-3 rounded-[10px] px-3 py-[9px] text-left text-ink outline-none hover:bg-hover focus-visible:bg-pick"
                    @click="pick('app')"
                >
                    <span class="flex flex-none text-brand-strong">
                        <IconTablet width="18" height="18" />
                    </span>
                    <span class="min-w-0 flex-1 leading-[1.35]">
                        <span
                            class="flex items-center gap-2 text-[14.5px] font-semibold"
                        >
                            App vựa
                            <span
                                v-if="appFresh"
                                class="rounded-xl bg-alert px-2 py-px text-[11px] font-semibold text-white"
                            >
                                Bản mới
                            </span>
                        </span>
                        <span class="block truncate text-[12.5px] text-ink-3">
                            Tải APK mới nhất để gửi cho vựa
                        </span>
                    </span>
                    <IconRight class="text-ink-4" />
                </button>
                <button
                    v-if="canInstall"
                    type="button"
                    role="menuitem"
                    class="flex min-h-12 items-center gap-3 rounded-[10px] px-3 py-[9px] text-left text-ink outline-none hover:bg-hover focus-visible:bg-pick"
                    @click="pick('install')"
                >
                    <span class="flex flex-none text-brand-strong">
                        <IconDownload width="18" height="18" />
                    </span>
                    <span class="min-w-0 flex-1 leading-[1.35]">
                        <span class="block text-[14.5px] font-semibold">
                            Cài ứng dụng
                        </span>
                        <span class="block truncate text-[12.5px] text-ink-3">
                            Đưa CRM ra màn hình chính của máy này
                        </span>
                    </span>
                    <IconRight class="text-ink-4" />
                </button>
                <button
                    type="button"
                    role="menuitem"
                    class="flex min-h-12 items-center gap-3 rounded-[10px] px-3 py-[9px] text-left text-ink outline-none hover:bg-hover focus-visible:bg-pick"
                    @click="pick('help')"
                >
                    <span class="flex flex-none text-brand-strong">
                        <IconHelp width="18" height="18" />
                    </span>
                    <span class="min-w-0 flex-1 leading-[1.35]">
                        <span class="block text-[14.5px] font-semibold">
                            Trợ giúp
                        </span>
                        <span class="block truncate text-[12.5px] text-ink-3">
                            Hướng dẫn từng bước và phím tắt
                        </span>
                    </span>
                    <IconRight class="text-ink-4" />
                </button>
            </div>
            <div class="flex flex-col gap-2 border-t border-border px-5 py-3">
                <span class="text-[13px] font-medium text-ink-2">
                    Giao diện
                </span>
                <div
                    class="crm-seg flex w-full flex-nowrap"
                    role="radiogroup"
                    aria-label="Giao diện"
                >
                    <button
                        v-for="value in APPEARANCE_ORDER"
                        :key="value"
                        type="button"
                        role="radio"
                        class="flex h-9 flex-1 items-center justify-center gap-1.5"
                        :aria-checked="appearance === value"
                        @click="updateAppearance(value)"
                    >
                        <component :is="THEME_ICONS[value]" />
                        {{ APPEARANCE_LABELS[value] }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
