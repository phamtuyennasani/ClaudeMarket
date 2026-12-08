<script setup lang="ts">
import {
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { answerConfirm, confirmState } from '@/composables/useConfirm';
import { IconAlert, IconCheck, IconTrash } from '@/lib/icons';

// Nơi hiện hộp xác nhận, đặt một lần trong khung. Trang gọi confirm({...}) trong composables/useConfirm.
// Theo bộ mẫu: rộng 440, biểu tượng tròn 40 bên trái, tiêu đề cỡ 16,5, khung nhãn và giá trị, hàng nút bên phải.
const understood = ref(false);

watch(
    () => confirmState.open,
    (open) => {
        if (open) {
            understood.value = false;
        }
    },
);

const look = computed(() => {
    switch (confirmState.tone) {
        case 'red':
            return {
                icon: confirmState.icon ?? IconTrash,
                ring: 'bg-[#fdecec] text-danger-fg',
            };
        case 'yellow':
            return {
                icon: confirmState.icon ?? IconAlert,
                ring: 'bg-[#fef3c7] text-[#92400e]',
            };
        default:
            return {
                icon: confirmState.icon ?? IconCheck,
                ring: 'bg-brand-soft text-brand-strong',
            };
    }
});

/** Giá trị trước và sau cũng hiện thành hai dòng trong khung, như các hộp X05 và X18 của bộ mẫu. */
const rows = computed(() => [
    ...(confirmState.details ?? []),
    ...(confirmState.before !== undefined
        ? [
              {
                  label: confirmState.beforeLabel ?? 'Đang dùng',
                  value: confirmState.before,
              },
          ]
        : []),
    ...(confirmState.after !== undefined
        ? [
              {
                  label: confirmState.afterLabel ?? 'Giá trị mới',
                  value: confirmState.after,
              },
          ]
        : []),
]);
</script>

<template>
    <DialogRoot
        :open="confirmState.open"
        @update:open="(value) => !value && answerConfirm(false)"
    >
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-[60] bg-[rgba(16,41,31,0.5)] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <DialogContent
                role="alertdialog"
                class="fixed top-[min(160px,10vh)] left-1/2 z-[60] flex w-[calc(100%-2rem)] max-w-[440px] -translate-x-1/2 flex-col gap-3.5 rounded-[14px] bg-white p-5 text-left shadow-[0_24px_64px_rgba(16,41,31,0.32)] duration-200 outline-none data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95"
            >
                <div class="flex items-start gap-3.5">
                    <span
                        class="flex size-10 flex-none items-center justify-center rounded-full"
                        :class="look.ring"
                    >
                        <component :is="look.icon" width="18" height="18" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <DialogTitle
                            class="text-[16.5px] leading-[1.35] font-semibold text-ink"
                        >
                            {{ confirmState.title }}
                        </DialogTitle>
                        <DialogDescription
                            class="mt-1 text-[13.5px] leading-normal text-ink-2"
                            :class="{ 'sr-only': !confirmState.body }"
                        >
                            {{ confirmState.body ?? confirmState.title }}
                        </DialogDescription>
                    </div>
                </div>

                <dl v-if="rows.length" class="crm-details">
                    <div v-for="(row, index) in rows" :key="index">
                        <dt>{{ row.label }}</dt>
                        <dd>{{ row.value }}</dd>
                    </div>
                </dl>

                <label
                    v-if="confirmState.tone === 'red'"
                    class="flex cursor-pointer items-center gap-2 text-[13.5px] text-ink"
                >
                    <input v-model="understood" type="checkbox" />
                    Tôi hiểu thao tác này không hoàn tác được
                </label>

                <div class="flex flex-wrap justify-end gap-2">
                    <button
                        type="button"
                        class="crm-btn crm-btn-secondary"
                        @click="answerConfirm(false)"
                    >
                        {{ confirmState.cancelText ?? 'Hủy' }}
                    </button>
                    <button
                        v-if="confirmState.altText"
                        type="button"
                        class="crm-btn crm-btn-secondary"
                        data-test="confirm-alt"
                        @click="answerConfirm('alt')"
                    >
                        {{ confirmState.altText }}
                    </button>
                    <button
                        type="button"
                        class="crm-btn"
                        :class="
                            confirmState.tone === 'red'
                                ? 'crm-btn-danger'
                                : 'crm-btn-primary'
                        "
                        :disabled="confirmState.tone === 'red' && !understood"
                        data-test="confirm-ok"
                        @click="answerConfirm(true)"
                    >
                        {{ confirmState.confirmText ?? 'Đồng ý' }}
                    </button>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
