<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { computed, ref } from 'vue';
import PushToggle from '@/components/crm/shell/PushToggle.vue';
import { dateTime } from '@/lib/format';
import { IconArrow, IconBell } from '@/lib/icons';
import {
    notificationGroup,
    notificationLook,
    notificationTarget,
} from '@/lib/notifications';
import type { NotificationItem } from '@/lib/notifications';

// Chuông trên thanh trên theo bộ mẫu: mở bảng các thông báo chưa đọc mới nhất,
// đánh dấu đã đọc hết, mở trang Thông báo.
const page = usePage();
const root = ref<HTMLElement | null>(null);
const open = ref(false);
const loading = ref(false);
const failed = ref(false);
const items = ref<NotificationItem[]>([]);

const unread = computed(() => page.props.nav.unread_notifications ?? 0);

onClickOutside(root, () => (open.value = false));

async function load() {
    loading.value = true;
    failed.value = false;

    try {
        const response = await fetch('/notifications/recent', {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        items.value = (
            (await response.json()) as { data: NotificationItem[] }
        ).data;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

function toggle() {
    open.value = !open.value;

    if (open.value) {
        void load();
    }
}

function readAll() {
    router.post(
        '/notifications/read-all',
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                items.value = [];
            },
        },
    );
}

/** Mở chứng từ của thông báo và đánh dấu đã đọc. */
function openItem(item: NotificationItem) {
    open.value = false;
    router.post(
        `/notifications/${item.id}/read`,
        {},
        {
            preserveScroll: true,
            onFinish: () => router.visit(notificationTarget(item)),
        },
    );
}
</script>

<template>
    <div ref="root" class="relative flex-none">
        <button
            type="button"
            class="relative flex size-9 items-center justify-center rounded-lg border border-border bg-card text-ink-2 hover:bg-hover"
            :aria-label="
                unread > 0 ? `Thông báo, ${unread} chưa đọc` : 'Thông báo'
            "
            :aria-expanded="open"
            @click="toggle"
            @keydown.esc="open = false"
        >
            <IconBell />
            <span
                v-if="unread > 0"
                class="absolute -top-[5px] -right-[5px] h-4 min-w-4 rounded-full bg-alert px-1 text-center text-[10px] leading-4 font-bold text-white"
            >
                {{ unread > 99 ? '99+' : unread }}
            </span>
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[46px] right-0 z-50 w-[420px] max-w-[calc(100vw-24px)] overflow-hidden rounded-[14px] border border-border bg-card text-left shadow-[0_18px_44px_rgba(16,41,31,0.2)] max-md:fixed max-md:top-14 max-md:right-3 max-sm:left-3 max-sm:w-auto"
        >
            <div
                class="flex items-center justify-between gap-3 bg-canvas px-4 py-3"
            >
                <span class="flex items-center gap-2.5">
                    <span class="text-[15px] font-semibold text-ink">
                        Thông báo
                    </span>
                    <span
                        v-if="unread > 0"
                        class="rounded-xl bg-danger-bg px-2.5 py-0.5 text-xs font-semibold text-danger-fg"
                    >
                        {{ unread }} chưa đọc
                    </span>
                </span>
                <button
                    v-if="unread > 0"
                    type="button"
                    class="py-1 text-[12.5px] font-medium text-brand-strong hover:underline"
                    @click="readAll"
                >
                    Đánh dấu đã đọc hết
                </button>
            </div>

            <PushToggle />

            <div class="max-h-[360px] overflow-y-auto">
                <div
                    v-if="loading"
                    class="flex flex-col gap-3 border-t border-line p-4"
                >
                    <div v-for="n in 3" :key="n" class="crm-skeleton h-10" />
                </div>
                <div
                    v-else-if="failed"
                    class="border-t border-line px-4 py-8 text-center text-[13px] text-ink-3"
                >
                    Không tải được thông báo.
                    <button
                        type="button"
                        class="font-medium text-brand-strong hover:underline"
                        @click="load"
                    >
                        Thử lại
                    </button>
                </div>
                <div
                    v-else-if="items.length === 0"
                    class="border-t border-line px-4 py-8 text-center text-[13px] text-ink-3"
                >
                    Không còn thông báo nào chưa đọc.
                </div>
                <template v-else>
                    <button
                        v-for="item in items"
                        :key="item.id"
                        type="button"
                        class="flex w-full items-start gap-3 border-t border-line px-4 py-3 text-left text-ink hover:bg-canvas"
                        @click="openItem(item)"
                    >
                        <span
                            class="flex size-9 flex-none items-center justify-center rounded-[10px]"
                            :class="notificationLook(item).box"
                        >
                            <component :is="notificationLook(item).icon" />
                        </span>
                        <span class="min-w-0 flex-1 leading-[1.4]">
                            <span class="block text-sm font-semibold">
                                {{ item.title }}
                            </span>
                            <span class="block text-[13px] text-ink-2">
                                {{ item.body }}
                            </span>
                            <span class="mt-0.5 block text-xs text-ink-4">
                                {{ dateTime(item.created_at) }} ·
                                {{ notificationGroup(item) }}
                            </span>
                        </span>
                        <span
                            aria-label="Chưa đọc"
                            class="mt-1.5 size-[9px] flex-none rounded-full bg-brand-strong"
                        />
                    </button>
                </template>
            </div>

            <div
                class="flex justify-end border-t border-border bg-subtle px-4 py-2.5"
            >
                <Link
                    href="/notifications"
                    class="flex items-center gap-1.5 text-[13px] font-semibold text-brand-strong hover:text-brand-hover"
                    @click="open = false"
                >
                    Xem tất cả
                    <IconArrow />
                </Link>
            </div>
        </div>
    </div>
</template>
