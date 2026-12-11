<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useOnline } from '@vueuse/core';
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { IconWifi, IconWifiOff, IconX } from '@/lib/icons';

// Thẻ báo kết nối ở góc dưới bên trái, kiểu Facebook. Mất mạng thì hiện và giữ tới khi có mạng lại
// (bấm X để ẩn). Có mạng lại thì báo đã kết nối, kèm nút tải lại dữ liệu trang, rồi tự ẩn sau vài giây.
// Dựa vào sự kiện online/offline của trình duyệt: tắt wifi, rút cáp, bật chế độ máy bay.
const RESTORED_MS = 5000;

type Kind = 'offline' | 'restored';

const online = useOnline();
const shown = ref<Kind | null>(null);
let hideTimer: ReturnType<typeof setTimeout> | undefined;
let stopNetworkError: (() => void) | undefined;

function show(kind: Kind) {
    clearTimeout(hideTimer);
    shown.value = kind;

    if (kind === 'restored') {
        hideTimer = setTimeout(() => (shown.value = null), RESTORED_MS);
    }
}

function close() {
    clearTimeout(hideTimer);
    shown.value = null;
}

// Tải lại dữ liệu của trang đang xem, giữ nguyên chỗ cuộn và dữ liệu đang nhập.
function reload() {
    close();
    router.reload();
}

watch(online, (isOnline) => show(isOnline ? 'restored' : 'offline'));

onMounted(() => {
    if (!online.value) {
        show('offline');
    }

    // Đã bấm X mà vẫn bấm chuyển trang hay lưu lúc mất mạng: hiện lại để người dùng biết vì sao không được.
    stopNetworkError = router.on('networkError', () => {
        if (!online.value) {
            show('offline');
        }
    });
});

onUnmounted(() => {
    clearTimeout(hideTimer);
    stopNetworkError?.();
});
</script>

<template>
    <div
        class="pointer-events-none fixed bottom-4 left-4 z-[70] flex max-w-[calc(100vw-2rem)]"
        role="status"
    >
        <Transition
            mode="out-in"
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-3 opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="translate-y-3 opacity-0"
        >
            <div
                v-if="shown"
                :key="shown"
                class="pointer-events-auto flex w-[360px] max-w-full items-center gap-3 rounded-xl border border-border bg-card py-2.5 pr-2 pl-3 text-ink shadow-[0_12px_32px_rgba(16,41,31,0.22)]"
            >
                <span
                    class="flex size-10 flex-none items-center justify-center rounded-full"
                    :class="
                        shown === 'offline'
                            ? 'bg-idle-bg text-ink-3'
                            : 'bg-ok-bg text-ok-fg'
                    "
                >
                    <component
                        :is="shown === 'offline' ? IconWifiOff : IconWifi"
                        width="20"
                        height="20"
                    />
                </span>

                <span class="flex min-w-0 flex-1 flex-col gap-0.5 leading-snug">
                    <span class="text-[13.5px] font-semibold">
                        {{
                            shown === 'offline'
                                ? 'Bạn đang mất kết nối mạng.'
                                : 'Đã kết nối mạng trở lại.'
                        }}
                    </span>
                    <span
                        v-if="shown === 'offline'"
                        class="text-[12.5px] text-ink-3"
                    >
                        Dữ liệu đang nhập vẫn được giữ nguyên.
                    </span>
                </span>

                <button
                    v-if="shown === 'restored'"
                    type="button"
                    class="flex-none rounded-lg px-2 py-1.5 text-[13px] font-semibold text-brand-strong hover:bg-hover"
                    @click="reload"
                >
                    Tải lại
                </button>
                <button
                    type="button"
                    class="flex size-8 flex-none items-center justify-center rounded-full text-ink-3 hover:bg-hover hover:text-ink"
                    aria-label="Đóng thông báo"
                    @click="close"
                >
                    <IconX />
                </button>
            </div>
        </Transition>
    </div>
</template>
