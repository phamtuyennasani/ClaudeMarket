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
import { IconX } from '@/lib/icons';

// Ngăn kéo theo bộ mẫu: trượt vào từ bên phải, tiêu đề cỡ 17 kèm một dòng mô tả,
// phần thân lề 16 và 20, các khối cách nhau 16. Nền phía sau tối đi.
withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        description?: string;
        width?: number;
        busy?: boolean;
    }>(),
    { width: 620, description: undefined, busy: false },
);

const emit = defineEmits<{ close: [] }>();
</script>

<template>
    <DialogRoot :open="open" @update:open="(value) => !value && emit('close')">
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-50 bg-[rgba(16,41,31,0.5)] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <DialogContent
                class="fixed inset-y-0 right-0 z-50 flex w-full flex-col bg-white shadow-[-16px_0_48px_rgba(16,41,31,0.24)] duration-300 outline-none data-[state=closed]:animate-out data-[state=closed]:slide-out-to-right data-[state=open]:animate-in data-[state=open]:slide-in-from-right"
                :style="{ maxWidth: `${width}px` }"
                @escape-key-down="(event) => busy && event.preventDefault()"
                @pointer-down-outside="
                    (event) => busy && event.preventDefault()
                "
            >
                <header
                    class="flex items-start justify-between gap-3 border-b border-line px-5 py-4"
                >
                    <div class="min-w-0">
                        <DialogTitle class="text-[17px] font-semibold text-ink">
                            <slot name="title">{{ title }}</slot>
                        </DialogTitle>
                        <DialogDescription
                            class="mt-0.5 text-[13px] text-ink-3"
                            :class="{ 'sr-only': !description }"
                        >
                            {{ description ?? title }}
                        </DialogDescription>
                    </div>
                    <div class="flex flex-none items-center gap-2">
                        <slot name="actions" />
                        <DialogClose
                            class="crm-icon-btn"
                            aria-label="Đóng"
                            :disabled="busy"
                        >
                            <IconX />
                        </DialogClose>
                    </div>
                </header>

                <div
                    class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-5 py-4"
                >
                    <slot />
                </div>

                <footer
                    v-if="$slots.footer"
                    class="flex flex-wrap items-center justify-end gap-2 border-t border-line px-5 py-3.5"
                >
                    <slot name="footer" />
                </footer>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
