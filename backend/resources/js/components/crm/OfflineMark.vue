<script setup lang="ts">
import { computed } from 'vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { dayMonth, time } from '@/lib/format';
import { IconWifiOff } from '@/lib/icons';

// Nhãn cho đơn bán, lần thu nợ sạp ghi trên máy lúc mất mạng rồi gửi bù khi có mạng (offline_at).
// Ghi giờ bấm lưu trên máy; rê chuột xem thêm giờ máy chủ nhận. Đơn, lần thu vẫn thuộc ca đang mở lúc máy chủ nhận.
const props = withDefaults(
    defineProps<{
        /** Giờ máy lúc bấm lưu khi mất mạng. */
        at: string;
        /** Giờ máy chủ nhận (created_at), để ghi trong chú thích. */
        receivedAt?: string | null;
        /** "Bán" cho đơn, "Thu" cho lần thu nợ. */
        verb?: string;
    }>(),
    { receivedAt: null, verb: 'Bán' },
);

const stamp = (value: string) => `${dayMonth(value)} ${time(value)}`;

/** Cùng ngày với lúc máy chủ nhận thì chỉ ghi giờ. */
const label = computed(() =>
    props.receivedAt && dayMonth(props.receivedAt) !== dayMonth(props.at)
        ? stamp(props.at)
        : time(props.at),
);

const title = computed(
    () =>
        `Sạp ghi trên máy lúc mất mạng, ${stamp(props.at)}` +
        (props.receivedAt
            ? `; máy chủ nhận lúc ${stamp(props.receivedAt)}, tính vào ca đang mở lúc đó.`
            : '.'),
);
</script>

<template>
    <StatusBadge tone="amber" :title="title">
        <IconWifiOff width="12" height="12" />
        {{ verb }} lúc mất mạng, {{ label }}
    </StatusBadge>
</template>
