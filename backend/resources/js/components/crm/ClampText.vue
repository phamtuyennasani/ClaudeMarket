<script setup lang="ts">
// Đoạn chữ người dùng gõ, dài ngắn không biết trước: quá 3 dòng thì cắt bớt và có nút Xem hết.
import { useResizeObserver } from '@vueuse/core';
import { nextTick, ref, watch } from 'vue';

const props = defineProps<{ text: string }>();

const box = ref<HTMLElement | null>(null);
const open = ref(false);
/** Chữ đang bị cắt, đo lại khi bề ngang đổi. Đang mở thì giữ nguyên để còn nút Thu gọn. */
const cut = ref(false);

function measure() {
    if (box.value && !open.value) {
        cut.value = box.value.scrollHeight > box.value.clientHeight + 1;
    }
}

useResizeObserver(box, measure);
watch(
    () => props.text,
    () => {
        open.value = false;
        void nextTick(measure);
    },
);
</script>

<template>
    <div>
        <p
            ref="box"
            class="wrap-anywhere whitespace-pre-line"
            :class="{ 'line-clamp-3': !open }"
        >
            {{ text }}
        </p>
        <button
            v-if="cut"
            type="button"
            class="crm-link mt-1 text-[13px]"
            :aria-expanded="open"
            @click="open = !open"
        >
            {{ open ? 'Thu gọn' : 'Xem hết' }}
        </button>
    </div>
</template>
