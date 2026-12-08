<script setup lang="ts">
import { IconPackage, IconSearch } from '@/lib/icons';
import type { CrmIcon } from '@/lib/icons';

// Trạng thái trống của danh sách theo bộ mẫu: biểu tượng tròn 56, tiêu đề cỡ 16, một câu hướng dẫn.
// "filtered": bộ lọc không ra kết quả, có nút Xóa bộ lọc. Mặc định: chưa có dữ liệu, kèm nút tạo mục đầu tiên qua slot.
withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        filtered?: boolean;
        /** Biểu tượng của mục đang xem; bỏ trống thì dùng hình hộp. */
        icon?: CrmIcon;
    }>(),
    {
        title: undefined,
        description: undefined,
        filtered: false,
        icon: undefined,
    },
);

defineEmits<{ reset: [] }>();
</script>

<template>
    <div
        class="flex flex-col items-center gap-2.5 px-6 pt-16 pb-[72px] text-center"
    >
        <span
            class="flex size-14 items-center justify-center rounded-full bg-idle-bg text-ink-3"
        >
            <component
                :is="filtered ? IconSearch : (icon ?? IconPackage)"
                width="24"
                height="24"
            />
        </span>
        <div class="text-base font-semibold text-ink">
            {{
                filtered
                    ? 'Không có kết quả nào khớp bộ lọc'
                    : (title ?? 'Chưa có dữ liệu')
            }}
        </div>
        <div class="max-w-[460px] text-[13.5px] leading-normal text-ink-3">
            {{
                filtered
                    ? 'Thử đổi khoảng ngày, bỏ bớt điều kiện lọc hoặc kiểm tra lại từ khóa.'
                    : (description ?? 'Dữ liệu sẽ hiện ở đây khi có phát sinh.')
            }}
        </div>
        <div v-if="filtered || $slots.default" class="mt-1.5 flex gap-2">
            <button
                v-if="filtered"
                type="button"
                class="crm-btn crm-btn-secondary"
                @click="$emit('reset')"
            >
                Xóa bộ lọc
            </button>
            <slot v-else />
        </div>
    </div>
</template>
