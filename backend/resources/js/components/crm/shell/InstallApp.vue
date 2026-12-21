<script setup lang="ts">
import { onClickOutside } from '@vueuse/core';
import { ref } from 'vue';
import { IconDownload, IconShare } from '@/lib/icons';
import { canPrompt, needsManualInstall, promptInstall } from '@/lib/pwa';

// Nút Cài ứng dụng trên thanh trên: cài CRM thành ứng dụng có biểu tượng riêng, mở trong cửa sổ riêng.
// Chrome, Edge, Android: bấm là mở hộp cài của trình duyệt. Safari trên iPhone, iPad: hiện cách thêm vào màn hình chính.
// Trình duyệt không cho cài hoặc CRM đã mở như ứng dụng thì nút không hiện.
const root = ref<HTMLElement | null>(null);
const open = ref(false);

onClickOutside(root, () => (open.value = false));

async function install() {
    if (canPrompt.value) {
        await promptInstall();

        return;
    }

    open.value = !open.value;
}

// Trên điện thoại nút này ẩn, MoreMenu gọi install() thay cho lượt bấm.
defineExpose({ install });
</script>

<template>
    <div
        v-if="canPrompt || needsManualInstall"
        ref="root"
        class="relative flex-none max-sm:contents"
    >
        <button
            type="button"
            class="flex h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-[13px] font-medium text-ink-2 hover:bg-hover max-sm:hidden"
            title="Cài CRM thành ứng dụng trên máy này"
            :aria-expanded="needsManualInstall ? open : undefined"
            @click="install"
        >
            <IconDownload />
            <span class="hidden xl:inline">Cài ứng dụng</span>
        </button>

        <div
            v-if="open"
            class="crm-pop absolute top-[46px] right-0 z-50 w-[300px] max-w-[calc(100vw-24px)] rounded-[14px] border border-border bg-card p-4 text-left text-[13px] leading-normal text-ink shadow-[0_18px_44px_rgba(16,41,31,0.2)] max-md:fixed max-md:top-14 max-md:right-3 max-sm:left-3 max-sm:w-auto"
        >
            <div class="font-semibold">Thêm CRM vào màn hình chính</div>
            <ol class="mt-2 flex list-decimal flex-col gap-1.5 pl-4 text-ink-2">
                <li>
                    Bấm nút Chia sẻ
                    <IconShare class="inline-block align-[-3px]" /> trên thanh
                    của Safari.
                </li>
                <li>Chọn "Thêm vào MH chính" (Add to Home Screen).</li>
                <li>
                    Bấm "Thêm". Biểu tượng lá xanh hiện trên màn hình chính.
                </li>
            </ol>
        </div>
    </div>
</template>
