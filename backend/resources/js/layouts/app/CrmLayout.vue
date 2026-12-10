<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import ConfirmHost from '@/components/crm/ConfirmHost.vue';
import CommandSearch from '@/components/crm/shell/CommandSearch.vue';
import CreateMenu from '@/components/crm/shell/CreateMenu.vue';
import HelpMenu from '@/components/crm/shell/HelpMenu.vue';
import NotificationBell from '@/components/crm/shell/NotificationBell.vue';
import Sidebar from '@/components/crm/shell/Sidebar.vue';
import ThemeToggle from '@/components/crm/shell/ThemeToggle.vue';
import { Toaster } from '@/components/ui/sonner';
import { useAppearance } from '@/composables/useAppearance';
import { pageCrumbs } from '@/composables/useCrumbs';
import { IconAlert, IconPanel } from '@/lib/icons';
import type { BreadcrumbItem } from '@/types';

// Khung của CRM theo bộ mẫu: thanh bên 280px (bộ mẫu là 240px, đã nới theo yêu cầu), thanh trên 56px, vùng nội dung nền xám xanh nhạt
// với lề 20px trên, 24px hai bên và 28px dưới, các khối cách nhau 16px.
const props = withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const { resolvedAppearance } = useAppearance();

// Trang có tên riêng (mã phiếu, tên khách) tự ghi đường dẫn qua useCrumbs; còn lại lấy đường dẫn khai báo sẵn.
const crumbs = computed(() =>
    pageCrumbs.value?.owner === page.component
        ? pageCrumbs.value.items
        : props.breadcrumbs,
);
const collapsed = ref(page.props.sidebarOpen === false);
const mobileOpen = ref(false);
const offline = ref(false);
const failed = ref(false);

function toggleSidebar() {
    // Màn hình hẹp thì thanh bên là lớp phủ; màn hình rộng thì thu gọn còn biểu tượng.
    if (window.matchMedia('(max-width: 1023px)').matches) {
        mobileOpen.value = !mobileOpen.value;

        return;
    }

    collapsed.value = !collapsed.value;
    document.cookie = `sidebar_state=${!collapsed.value}; path=/; max-age=${60 * 60 * 24 * 365}; SameSite=Lax`;
}

const setOffline = () => (offline.value = true);
const setOnline = () => (offline.value = false);
let stopException: (() => void) | undefined;
let stopStart: (() => void) | undefined;

onMounted(() => {
    offline.value = !navigator.onLine;
    window.addEventListener('offline', setOffline);
    window.addEventListener('online', setOnline);
    // Yêu cầu không tới được máy chủ: hiện dải báo lỗi, dữ liệu đang nhập vẫn giữ nguyên.
    stopException = router.on('networkError', () => {
        failed.value = true;
    });
    stopStart = router.on('start', () => {
        failed.value = false;
    });
});

onUnmounted(() => {
    window.removeEventListener('offline', setOffline);
    window.removeEventListener('online', setOnline);
    stopException?.();
    stopStart?.();
});
</script>

<template>
    <div class="flex min-h-screen bg-canvas">
        <!-- Thanh bên trên màn hình rộng -->
        <aside
            class="sticky top-0 hidden h-screen flex-none transition-[width] duration-200 lg:block"
            :class="collapsed ? 'w-[68px]' : 'w-70'"
        >
            <Sidebar :collapsed="collapsed" />
        </aside>

        <!-- Thanh bên dạng lớp phủ trên màn hình hẹp -->
        <div v-if="mobileOpen" class="fixed inset-0 z-40 lg:hidden">
            <div
                class="absolute inset-0 bg-scrim"
                @click="mobileOpen = false"
            />
            <aside class="crm-pop absolute inset-y-0 left-0 w-70">
                <Sidebar :collapsed="false" @navigate="mobileOpen = false" />
            </aside>
        </div>

        <div class="flex min-w-0 flex-1 flex-col">
            <header
                class="sticky top-0 z-30 flex min-h-14 flex-wrap items-center gap-3 border-b border-border bg-card px-4 py-1.5 sm:px-6"
            >
                <button
                    type="button"
                    class="flex size-8 flex-none items-center justify-center rounded-lg text-ink-3 hover:bg-hover hover:text-ink"
                    aria-label="Thu gọn thanh bên"
                    @click="toggleSidebar"
                >
                    <IconPanel width="18" height="18" />
                </button>

                <nav
                    aria-label="Vị trí"
                    class="flex min-w-0 items-center gap-2 text-[13.5px] text-ink-3"
                >
                    <template v-for="(crumb, index) in crumbs" :key="index">
                        <span
                            v-if="index > 0"
                            class="text-ink-5"
                            aria-hidden="true"
                            >/</span
                        >
                        <span
                            v-if="index === crumbs.length - 1 || !crumb.href"
                            class="truncate"
                            :class="{
                                'font-semibold text-ink':
                                    index === crumbs.length - 1,
                            }"
                        >
                            {{ crumb.title }}
                        </span>
                        <Link
                            v-else
                            :href="crumb.href"
                            class="truncate text-ink-3 hover:text-ink"
                        >
                            {{ crumb.title }}
                        </Link>
                    </template>
                </nav>

                <div
                    class="ml-auto flex min-w-0 flex-1 items-center justify-end gap-3"
                >
                    <CommandSearch />
                    <CreateMenu />
                    <NotificationBell />
                    <HelpMenu />
                    <ThemeToggle />
                </div>
            </header>

            <div
                v-if="offline || failed"
                class="flex items-center gap-2.5 bg-danger-bg px-6 py-2.5 text-[13px] text-danger-ink"
                role="alert"
            >
                <IconAlert />
                <span class="flex-1">
                    {{
                        offline
                            ? 'Mất kết nối mạng. Dữ liệu đang nhập vẫn được giữ, hãy thử lại khi có mạng.'
                            : 'Không tải được dữ liệu từ máy chủ. Dữ liệu đang nhập vẫn được giữ.'
                    }}
                </span>
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary crm-btn-sm"
                    @click="router.reload()"
                >
                    Thử lại
                </button>
            </div>

            <main
                :key="page.component"
                class="crm-enter flex min-w-0 flex-1 flex-col gap-4 px-4 pt-5 pb-7 sm:px-6"
            >
                <slot />
            </main>
        </div>

        <ConfirmHost />
        <Toaster
            position="bottom-center"
            rich-colors
            :theme="resolvedAppearance"
        />
    </div>
</template>
