<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { useOnline } from '@vueuse/core';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import ConfirmHost from '@/components/crm/ConfirmHost.vue';
import ConnectionToast from '@/components/crm/ConnectionToast.vue';
import CommandSearch from '@/components/crm/shell/CommandSearch.vue';
import CreateMenu from '@/components/crm/shell/CreateMenu.vue';
import AppDownload from '@/components/crm/shell/AppDownload.vue';
import HelpMenu from '@/components/crm/shell/HelpMenu.vue';
import InstallApp from '@/components/crm/shell/InstallApp.vue';
import MoreMenu from '@/components/crm/shell/MoreMenu.vue';
import NotificationBell from '@/components/crm/shell/NotificationBell.vue';
import ReportAssistant from '@/components/crm/shell/ReportAssistant.vue';
import ShortcutHint from '@/components/crm/shell/ShortcutHint.vue';
import Sidebar from '@/components/crm/shell/Sidebar.vue';
import ThemeToggle from '@/components/crm/shell/ThemeToggle.vue';
import TourHost from '@/components/crm/shell/TourHost.vue';
import { Toaster } from '@/components/ui/sonner';
import { useAppearance } from '@/composables/useAppearance';
import { pageCrumbs } from '@/composables/useCrumbs';
import { IconAlert, IconPanel } from '@/lib/icons';
import { keys } from '@/lib/keys';
import { initializePush } from '@/lib/push';
import { useShortcuts } from '@/lib/shortcuts';
import type { BreadcrumbItem } from '@/types';

// Khung của CRM theo bộ mẫu: thanh bên 280px (bộ mẫu là 240px, đã nới theo yêu cầu), thanh trên 56px, vùng nội dung nền xám xanh nhạt
// với lề 20px trên, 24px hai bên và 28px dưới, các khối cách nhau 16px.
const props = withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});

const page = usePage();
const { resolvedAppearance } = useAppearance();

// Phím tắt theo nhóm: G rồi phím để mở trang, Ctrl + chữ (⌘ + chữ trên máy Mac) để tạo mới,
// Ctrl+Shift+S (⌘+Shift+S) để thu gọn, mở thanh bên (lib/shortcuts.ts).
useShortcuts(() => page.props.auth, { toggleSidebar });

// Trang có tên riêng (mã phiếu, tên khách) tự ghi đường dẫn qua useCrumbs; còn lại lấy đường dẫn khai báo sẵn.
const crumbs = computed(() =>
    pageCrumbs.value?.owner === page.component
        ? pageCrumbs.value.items
        : props.breadcrumbs,
);
const collapsed = ref(page.props.sidebarOpen === false);
const mobileOpen = ref(false);
// Trên điện thoại ba nút này ẩn, nút Tiện ích (MoreMenu) mở bảng của chúng.
const appDownload = ref<InstanceType<typeof AppDownload> | null>(null);
const installApp = ref<InstanceType<typeof InstallApp> | null>(null);
const helpMenu = ref<InstanceType<typeof HelpMenu> | null>(null);
const online = useOnline();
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

// Mất mạng thì thẻ ConnectionToast ở góc dưới bên trái báo; có mạng lại thì thẻ đó mời tải lại,
// nên dải báo lỗi của lần bấm hỏng lúc mất mạng không cần giữ nữa.
watch(online, (isOnline) => {
    if (isOnline) {
        failed.value = false;
    }
});

let stopException: (() => void) | undefined;
let stopStart: (() => void) | undefined;

onMounted(() => {
    // Thông báo đẩy trên trình duyệt: người đang bật thì đăng ký lại ngầm (lib/push.ts).
    initializePush(page.props.push ?? null, page.props.auth.user?.id ?? null);

    // Yêu cầu không tới được máy chủ: hiện dải báo lỗi, dữ liệu đang nhập vẫn giữ nguyên.
    stopException = router.on('networkError', () => {
        failed.value = true;
    });
    stopStart = router.on('start', () => {
        failed.value = false;
    });
});

onUnmounted(() => {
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
                class="sticky top-0 z-30 flex min-h-14 items-center gap-1.5 border-b border-border bg-card px-3 py-1.5 sm:gap-3 sm:px-6"
            >
                <button
                    type="button"
                    class="flex size-8 flex-none items-center justify-center rounded-lg text-ink-3 hover:bg-hover hover:text-ink"
                    aria-label="Thu gọn thanh bên"
                    :aria-keyshortcuts="keys.sidebarAria"
                    :title="`Thu gọn, mở thanh bên (${keys.sidebar})`"
                    @click="toggleSidebar"
                >
                    <IconPanel width="18" height="18" />
                </button>

                <!-- Điện thoại: chỉ ghi tên trang đang mở, chữ cắt bớt để nhường chỗ cho các nút;
                     còn dưới 56px thì ẩn hẳn thay vì để lại dấu ba chấm. -->
                <nav
                    aria-label="Vị trí"
                    class="flex min-w-0 items-center gap-2 text-[13.5px] text-ink-3 max-sm:@container max-sm:flex-1"
                >
                    <template v-for="(crumb, index) in crumbs" :key="index">
                        <span
                            v-if="index > 0"
                            class="text-ink-5 max-sm:hidden"
                            aria-hidden="true"
                            >/</span
                        >
                        <span
                            v-if="index === crumbs.length - 1 || !crumb.href"
                            class="truncate"
                            :class="
                                index === crumbs.length - 1
                                    ? 'font-semibold text-ink max-sm:@max-[3.5rem]:hidden'
                                    : 'max-sm:hidden'
                            "
                        >
                            {{ crumb.title }}
                        </span>
                        <Link
                            v-else
                            :href="crumb.href"
                            class="truncate text-ink-3 hover:text-ink max-sm:hidden"
                        >
                            {{ crumb.title }}
                        </Link>
                    </template>
                </nav>

                <!-- Điện thoại: nhóm nút giữ nguyên bề rộng, tên trang ở bên trái nhận phần còn lại.
                     Từ tablet trở lên nhóm tan ra (contents) để ô tìm và tên trang cùng co trong một hàng. -->
                <div
                    class="ml-auto flex flex-none items-center justify-end gap-1.5 sm:contents"
                >
                    <CommandSearch data-tour="search" />
                    <CreateMenu data-tour="create" />
                    <AppDownload ref="appDownload" />
                    <InstallApp ref="installApp" data-tour="install" />
                    <NotificationBell data-tour="bell" />
                    <HelpMenu ref="helpMenu" data-tour="help" />
                    <ThemeToggle data-tour="theme" />
                    <MoreMenu
                        data-tour="more"
                        :app-fresh="appDownload?.fresh ?? false"
                        @app="appDownload?.show()"
                        @install="installApp?.install()"
                        @help="helpMenu?.show()"
                    />
                </div>
            </header>

            <!-- Còn mạng mà không tới được máy chủ. Mất mạng thì ConnectionToast báo. -->
            <div
                v-if="failed && online"
                class="flex items-center gap-2.5 bg-danger-bg px-6 py-2.5 text-[13px] text-danger-ink"
                role="alert"
            >
                <IconAlert />
                <span class="flex-1">
                    Không tải được dữ liệu từ máy chủ. Dữ liệu đang nhập vẫn
                    được giữ.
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

        <ReportAssistant
            v-if="
                page.props.auth.features.report_assistant &&
                (page.props.auth.can?.reports_stall ?? 0) > 0
            "
            :key="page.props.auth.user?.id"
        />
        <ConfirmHost />
        <ConnectionToast />
        <ShortcutHint />
        <TourHost />
        <Toaster
            position="bottom-center"
            rich-colors
            :theme="resolvedAppearance"
        />
    </div>
</template>
