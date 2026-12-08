<script setup lang="ts">
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed, ref } from 'vue';
import { IconAlert, IconX } from '@/lib/icons';

// Hộp thoại theo bộ mẫu: nằm giữa, cách mép trên 150px, bo góc 14, tiêu đề cỡ 17,
// phần thân lề 16 và 20, hàng nút ở chân ngăn bằng một đường kẻ. Nền phía sau tối đi.
const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        description?: string;
        width?: number;
        /** Đang gửi thì không cho đóng bằng Esc hay bấm ra ngoài. */
        busy?: boolean;
        /**
         * Lỗi từng ô máy chủ trả về. Có ô lỗi thì cuối hộp hiện một dòng đỏ nhắc sửa rồi bấm lại nút gửi,
         * thay cho dòng ghi chú xanh (màn hình TT-LoiHopThoai của bộ mẫu). Lỗi nghiệp vụ `domain` không tính.
         */
        errors?: Record<string, string | undefined>;
    }>(),
    { width: 480, description: undefined, busy: false, errors: undefined },
);

const emit = defineEmits<{ close: [] }>();

const footer = ref<HTMLElement | null>(null);

const invalidCount = computed(
    () =>
        Object.entries(props.errors ?? {}).filter(
            ([key, value]) => key !== 'domain' && value,
        ).length,
);

/** Chữ trên nút gửi (nút cuối ở chân hộp), đọc lúc vẽ dòng nhắc để không phải truyền lại ở từng hộp. */
function submitLabel(): string {
    const buttons = footer.value?.querySelectorAll('button');
    const last = buttons?.[buttons.length - 1];

    return last?.textContent?.replace(/\s+/g, ' ').trim() ?? '';
}
</script>

<template>
    <DialogRoot :open="open" @update:open="(value) => !value && emit('close')">
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-50 bg-[rgba(16,41,31,0.5)] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <DialogContent
                class="fixed top-[min(150px,14vh)] left-1/2 z-50 flex max-h-[calc(100vh-min(150px,14vh)-24px)] w-[calc(100%-3rem)] -translate-x-1/2 flex-col rounded-[14px] bg-white shadow-[0_24px_64px_rgba(16,41,31,0.32)] duration-200 outline-none data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95"
                :style="{ maxWidth: `${width}px` }"
                @escape-key-down="(event) => busy && event.preventDefault()"
                @pointer-down-outside="
                    (event) => busy && event.preventDefault()
                "
            >
                <header
                    class="flex items-start justify-between gap-3 px-5 pt-[18px]"
                >
                    <div class="min-w-0">
                        <DialogTitle class="text-[17px] font-semibold text-ink">
                            {{ title }}
                        </DialogTitle>
                        <DialogDescription
                            class="mt-0.5 text-[13px] text-ink-3"
                            :class="{ 'sr-only': !description }"
                        >
                            {{ description ?? title }}
                        </DialogDescription>
                    </div>
                    <DialogClose
                        class="crm-icon-btn"
                        aria-label="Đóng"
                        :disabled="busy"
                    >
                        <IconX />
                    </DialogClose>
                </header>

                <div
                    class="flex min-h-0 flex-1 flex-col gap-3.5 overflow-y-auto px-5 py-4"
                    :class="{ '[&_.crm-note-info]:hidden': invalidCount > 0 }"
                >
                    <slot />
                    <div
                        v-if="invalidCount > 0"
                        class="crm-note crm-note-danger"
                        role="alert"
                    >
                        <IconAlert />
                        <span>
                            Sửa {{ invalidCount }} ô báo đỏ rồi bấm lại
                            {{ submitLabel() }}.
                        </span>
                    </div>
                </div>

                <footer
                    v-if="$slots.footer"
                    ref="footer"
                    class="flex flex-wrap items-center justify-end gap-2 border-t border-line px-5 py-3.5"
                >
                    <slot name="footer" />
                </footer>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
