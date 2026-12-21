<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { onClickOutside, useEventListener } from '@vueuse/core';
import { computed, nextTick, ref, watch } from 'vue';
import ShortcutKeys from '@/components/crm/shell/ShortcutKeys.vue';
import { IconHelp } from '@/lib/icons';
import { keys } from '@/lib/keys';
import { NAV, canOpen } from '@/lib/nav';
import {
    GROUP_TITLE,
    GO_PREFIX,
    keyCap,
    shortcutAllowed,
    shortcutTargets,
} from '@/lib/shortcuts';
import {
    setTourAuto,
    startMainTour,
    startPageTour,
    tourState,
} from '@/lib/tourRunner';
import { PAGE_TOURS } from '@/lib/tours';

// Nút trợ giúp trên thanh trên: mở lại hướng dẫn từng bước (của trang đang mở, hoặc phần giới thiệu CRM), bật, tắt
// tự mở hướng dẫn ở trang mới; bảng nhắc phím tắt của CRM, chia nhóm: phím chung, đi tới trang (G rồi phím),
// tạo mới (Ctrl + chữ). Chỉ ghi các trang và loại người dùng được mở. Bấm ? ở bất kỳ đâu để mở, Esc để đóng.
// Tên phím theo máy đang dùng: trên máy Mac là ⌘K, ⌘ + chữ và Return.
const page = usePage();
const root = ref<HTMLElement | null>(null);
const open = ref(false);

onClickOutside(root, () => (open.value = false));

watch(
    () => page.url,
    () => (open.value = false),
);

useEventListener(window, 'keydown', (event: KeyboardEvent) => {
    if (open.value && event.key === 'Escape') {
        open.value = false;

        return;
    }

    // Dấu ? là Shift + /. Đọc thêm theo vị trí phím cho bàn phím báo sai chữ.
    const question =
        event.key === '?' || (event.code === 'Slash' && event.shiftKey);

    if (question && !event.repeat && shortcutAllowed(event)) {
        event.preventDefault();
        open.value = !open.value;
    }
});

const tips = [
    { keys: keys.search, text: 'Tìm và mở nhanh một chức năng' },
    { keys: '?', text: 'Mở bảng phím tắt này' },
    { keys: keys.sidebar, text: 'Thu gọn hoặc mở thanh bên' },
    { keys: keys.enter, text: 'Xuống ô kế tiếp khi nhập phiếu và nhập giá' },
    { keys: '↑ ↓', text: 'Chọn trong danh sách đang mở' },
    { keys: 'Esc', text: 'Đóng hộp thoại hoặc bảng chọn' },
];

/** Trang mở được, theo nhóm của thanh bên. Nhóm không có tên thì gọi là "Chung". */
const goGroups = computed(() =>
    NAV.map((group) => ({
        title: group.title ?? 'Chung',
        items: group.items.filter((item) =>
            canOpen(page.props.auth, item.feature),
        ),
    })).filter((group) => group.items.length > 0),
);

const createEntries = computed(() => shortcutTargets(page.props.auth).create);

const pageTour = computed(() => PAGE_TOURS[page.component] ?? null);

/** Đóng bảng trợ giúp trước rồi mới mở hướng dẫn, để lớp phủ của hướng dẫn đo đúng vị trí các vùng. */
async function runTour(which: 'page' | 'main') {
    open.value = false;
    await nextTick();

    if (which === 'page') {
        startPageTour(page.component, page.props.auth);
    } else {
        startMainTour(page.props.auth, () => page.component);
    }
}

// Trên điện thoại nút này ẩn, bảng mở từ nút Tiện ích (MoreMenu).
defineExpose({ show: () => (open.value = true) });
</script>

<template>
    <div ref="root" class="relative flex-none max-sm:contents">
        <button
            type="button"
            class="flex size-9 items-center justify-center rounded-lg border border-border bg-card text-ink-2 hover:bg-hover max-sm:hidden"
            aria-label="Trợ giúp"
            aria-keyshortcuts="Shift+?"
            title="Trợ giúp và phím tắt (?)"
            :aria-expanded="open"
            @click="open = !open"
        >
            <IconHelp />
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[46px] right-0 z-50 flex max-h-[calc(100vh-72px)] w-[580px] max-w-[calc(100vw-24px)] flex-col overflow-hidden rounded-[14px] border border-border bg-card text-left shadow-[0_18px_44px_rgba(16,41,31,0.2)] max-md:fixed max-md:top-14 max-md:right-3 max-sm:left-3 max-sm:w-auto"
        >
            <div
                class="flex flex-none items-center justify-between border-b border-border bg-canvas px-4 py-2.5"
            >
                <span
                    class="text-[11.5px] font-bold tracking-[0.06em] text-ink-2"
                >
                    TRỢ GIÚP
                </span>
                <span class="text-xs text-ink-3">Hướng dẫn và phím tắt</span>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <section class="px-4 pt-3 pb-3">
                    <h3 class="text-[12.5px] font-semibold text-ink">
                        Hướng dẫn
                    </h3>
                    <p class="mt-0.5 text-xs leading-normal text-ink-3">
                        Đi qua từng vùng trên màn hình, kèm lời giải thích ngắn.
                    </p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button
                            v-if="pageTour"
                            type="button"
                            class="crm-btn crm-btn-secondary crm-btn-sm"
                            data-test="tour-page"
                            @click="runTour('page')"
                        >
                            Hướng dẫn trang {{ pageTour.title }}
                        </button>
                        <button
                            type="button"
                            class="crm-btn crm-btn-secondary crm-btn-sm"
                            data-test="tour-main"
                            @click="runTour('main')"
                        >
                            Giới thiệu các chức năng CRM
                        </button>
                    </div>
                    <div class="mt-3 flex items-center gap-3">
                        <span
                            id="tour-auto-label"
                            class="flex-1 text-[13px] text-ink-2"
                        >
                            Tự mở hướng dẫn khi vào một trang lần đầu
                        </span>
                        <button
                            type="button"
                            role="switch"
                            aria-labelledby="tour-auto-label"
                            :aria-checked="tourState.auto"
                            class="relative h-[26px] w-11 flex-none rounded-full transition-colors"
                            :class="
                                tourState.auto ? 'bg-brand' : 'bg-toggle-off'
                            "
                            data-test="tour-auto"
                            @click="setTourAuto(!tourState.auto)"
                        >
                            <span
                                class="absolute top-[3px] size-5 rounded-full bg-white shadow-[0_1px_2px_rgba(16,41,31,.3)] transition-[left]"
                                :class="
                                    tourState.auto
                                        ? 'left-[21px]'
                                        : 'left-[3px]'
                                "
                            />
                        </button>
                    </div>
                </section>

                <section class="border-t border-line px-4 pt-3 pb-2">
                    <h3 class="text-[12.5px] font-semibold text-ink">
                        Phím chung
                    </h3>
                    <div class="mt-1 flex flex-col">
                        <div
                            v-for="tip in tips"
                            :key="tip.keys"
                            class="flex items-center gap-3 py-1.5 text-[13.5px] text-ink"
                        >
                            <span
                                class="w-20 flex-none rounded-[5px] border border-border bg-subtle py-px text-center text-[11px] font-medium text-ink-3"
                            >
                                {{ tip.keys }}
                            </span>
                            {{ tip.text }}
                        </div>
                    </div>
                </section>

                <section class="border-t border-line px-4 pt-3 pb-2">
                    <h3 class="text-[12.5px] font-semibold text-ink">
                        {{ GROUP_TITLE.go }}
                    </h3>
                    <p class="mt-0.5 text-xs leading-normal text-ink-3">
                        Bấm {{ keyCap(GO_PREFIX) }}, nhả ra rồi bấm phím của
                        trang. Không cần giữ hai phím cùng lúc.
                    </p>
                    <div class="mt-2 gap-6 sm:columns-2">
                        <div
                            v-for="group in goGroups"
                            :key="group.title"
                            class="mb-2.5 break-inside-avoid"
                        >
                            <div class="pb-0.5 text-[11.5px] text-ink-4">
                                {{ group.title }}
                            </div>
                            <div
                                v-for="item in group.items"
                                :key="item.href"
                                class="flex items-center justify-between gap-3 py-[3px] text-[13px] text-ink"
                            >
                                <span class="truncate">{{ item.title }}</span>
                                <ShortcutKeys
                                    group="go"
                                    :shortcut="item.shortcut"
                                />
                            </div>
                        </div>
                    </div>
                </section>

                <section
                    v-if="createEntries.length > 0"
                    class="border-t border-line px-4 pt-3 pb-3"
                >
                    <h3 class="text-[12.5px] font-semibold text-ink">
                        {{ GROUP_TITLE.create }}
                    </h3>
                    <p class="mt-0.5 text-xs leading-normal text-ink-3">
                        Giữ {{ keys.mod }} rồi bấm chữ của loại. Bấm được ở mọi
                        trang, cả khi đang gõ trong ô nhập; biểu mẫu đang sửa dở
                        thì CRM hỏi trước khi rời trang.
                    </p>
                    <div class="mt-2 grid gap-x-6 sm:grid-cols-2">
                        <div
                            v-for="entry in createEntries"
                            :key="entry.href"
                            class="flex items-center justify-between gap-3 py-[3px] text-[13px] text-ink"
                        >
                            <span class="truncate">{{ entry.title }}</span>
                            <ShortcutKeys
                                group="create"
                                :shortcut="entry.shortcut"
                            />
                        </div>
                    </div>
                </section>
            </div>

            <div
                class="flex-none border-t border-border bg-subtle px-4 py-[9px] text-xs leading-normal text-ink-3"
            >
                Phím tắt không chạy khi đang gõ trong ô nhập hay đang mở hộp
                thoại. Gõ tiếng Việt không dấu vẫn tìm được ở mọi ô tìm.
            </div>
        </div>
    </div>
</template>
