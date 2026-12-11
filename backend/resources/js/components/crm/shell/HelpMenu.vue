<script setup lang="ts">
import { onClickOutside } from '@vueuse/core';
import { ref } from 'vue';
import { IconHelp } from '@/lib/icons';
import { keys } from '@/lib/keys';

// Nút trợ giúp trên thanh trên: mở bảng nhắc các phím tắt và cách dùng nhanh của CRM.
// Tên phím theo máy đang dùng: trên máy Mac là ⌘K và Return.
const root = ref<HTMLElement | null>(null);
const open = ref(false);

onClickOutside(root, () => (open.value = false));

const tips = [
    { keys: keys.search, text: 'Tìm và mở nhanh một chức năng' },
    { keys: keys.enter, text: 'Xuống ô kế tiếp khi nhập phiếu và nhập giá' },
    { keys: '↑ ↓', text: 'Chọn trong danh sách đang mở' },
    { keys: 'Esc', text: 'Đóng hộp thoại hoặc bảng chọn' },
];
</script>

<template>
    <div ref="root" class="relative flex-none">
        <button
            type="button"
            class="flex size-9 items-center justify-center rounded-lg border border-border bg-card text-ink-2 hover:bg-hover"
            aria-label="Trợ giúp"
            :aria-expanded="open"
            @click="open = !open"
            @keydown.esc="open = false"
        >
            <IconHelp />
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[46px] right-0 z-50 w-[340px] max-w-[calc(100vw-32px)] overflow-hidden rounded-[14px] border border-border bg-card text-left shadow-[0_18px_44px_rgba(16,41,31,0.2)]"
        >
            <div
                class="flex items-center justify-between border-b border-border bg-canvas px-4 py-2.5"
            >
                <span
                    class="text-[11.5px] font-bold tracking-[0.06em] text-ink-2"
                >
                    TRỢ GIÚP
                </span>
                <span class="text-xs text-ink-3">Phím tắt</span>
            </div>
            <div class="flex flex-col p-2">
                <div
                    v-for="tip in tips"
                    :key="tip.keys"
                    class="flex items-center gap-3 px-3 py-2 text-[13.5px] text-ink"
                >
                    <span
                        class="w-14 flex-none rounded-[5px] border border-border bg-subtle py-px text-center text-[11px] font-medium text-ink-3"
                    >
                        {{ tip.keys }}
                    </span>
                    {{ tip.text }}
                </div>
            </div>
            <div
                class="border-t border-border bg-subtle px-4 py-[9px] text-xs leading-normal text-ink-3"
            >
                Gõ tiếng Việt không dấu vẫn tìm được ở mọi ô tìm. Số liệu trên
                bảng lấy theo sổ của sạp tại thời điểm mở trang.
            </div>
        </div>
    </div>
</template>
