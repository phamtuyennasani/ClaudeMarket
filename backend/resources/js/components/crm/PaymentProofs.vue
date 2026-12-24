<script setup lang="ts">
import { computed, ref } from 'vue';
import Modal from '@/components/crm/Modal.vue';
import { dayMonth, time } from '@/lib/format';
import { IconImage, IconLeft, IconRight } from '@/lib/icons';
import type { PaymentProof } from '@/types';

// Ảnh chứng minh thanh toán vựa thêm ở app cho một đơn hoặc một lần thu nợ. CRM chỉ xem.
const props = defineProps<{
    proofs: PaymentProof[];
    /** Chứng từ của ảnh, ghi ở đầu hộp xem ảnh: "đơn DB-A1-241226-003", "lần thu TN-A1-241226-001". */
    document: string;
    /** Trong bảng: chỉ một nút "2 ảnh thanh toán", không hiện ảnh nhỏ. */
    compact?: boolean;
}>();

const index = ref<number | null>(null);

const viewing = computed(() =>
    index.value === null ? null : (props.proofs[index.value] ?? null),
);

/** "13:42 24/12, Trần Thị Mai thêm" */
const addedBy = (proof: PaymentProof) =>
    `${time(proof.created_at)} ${dayMonth(proof.created_at)}${proof.uploaded_by ? `, ${proof.uploaded_by} thêm` : ''}`;

function step(by: number) {
    const count = props.proofs.length;

    if (index.value !== null && count > 0) {
        index.value = (index.value + by + count) % count;
    }
}
</script>

<template>
    <button
        v-if="compact && proofs.length > 0"
        type="button"
        class="crm-link inline-flex items-center gap-1 text-xs"
        :aria-label="`Xem ảnh thanh toán của ${document}`"
        @click="index = 0"
    >
        <IconImage width="13" height="13" />
        {{ proofs.length }} ảnh thanh toán
    </button>

    <div v-else-if="!compact" class="flex flex-wrap gap-2.5">
        <button
            v-for="(proof, i) in proofs"
            :key="proof.id"
            type="button"
            class="size-[72px] overflow-hidden rounded-lg border border-border bg-row-hover hover:border-brand"
            :aria-label="`Xem ảnh thanh toán ${i + 1} của ${document}`"
            :title="addedBy(proof)"
            @click="index = i"
        >
            <img
                :src="proof.url"
                alt=""
                loading="lazy"
                class="size-full object-cover"
            />
        </button>
    </div>

    <Modal
        :open="viewing !== null"
        title="Ảnh chứng minh thanh toán"
        :description="
            viewing
                ? `Ảnh ${(index ?? 0) + 1} trên ${proofs.length} của ${document}`
                : undefined
        "
        :width="760"
        @close="index = null"
    >
        <template v-if="viewing">
            <div
                class="flex h-[min(620px,calc(100vh-300px))] items-center justify-center overflow-hidden rounded-xl bg-row-hover"
            >
                <img
                    :key="viewing.id"
                    :src="viewing.url"
                    :alt="`Ảnh thanh toán ${(index ?? 0) + 1} của ${document}`"
                    class="max-h-full max-w-full object-contain"
                />
            </div>
            <div
                class="flex flex-wrap items-center justify-between gap-2 text-[13px] text-ink-3"
            >
                <span>{{ addedBy(viewing) }}</span>
                <a
                    :href="viewing.url"
                    target="_blank"
                    rel="noopener"
                    class="crm-link"
                >
                    Mở ảnh cỡ đầy đủ
                </a>
            </div>
        </template>
        <template v-if="proofs.length > 1" #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                @click="step(-1)"
            >
                <IconLeft />
                Ảnh trước
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                @click="step(1)"
            >
                Ảnh sau
                <IconRight />
            </button>
        </template>
    </Modal>
</template>
