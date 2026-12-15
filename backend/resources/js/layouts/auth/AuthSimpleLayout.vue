<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import ConnectionToast from '@/components/crm/ConnectionToast.vue';
import { Toaster } from '@/components/ui/sonner';
import { useAppearance } from '@/composables/useAppearance';
import { IconLeaf, IconShield } from '@/lib/icons';

// T01 Đăng nhập: nửa trái là thẻ ảnh chợ có lời giới thiệu, nửa phải là biểu mẫu trên nền trắng.
defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage();
const { resolvedAppearance } = useAppearance();
</script>

<template>
    <div class="flex min-h-svh flex-wrap gap-3.5 bg-card p-3.5">
        <section
            class="relative flex min-h-[520px] min-w-0 flex-[1_1_440px] flex-col justify-between gap-8 overflow-hidden rounded-[22px] bg-[#0B3B29] px-[clamp(22px,5vw,44px)] pt-[38px] pb-[34px] text-white"
        >
            <img
                src="/images/auth-market.webp"
                alt="Lối đi giữa các vựa rau củ trong chợ"
                class="absolute inset-0 size-full object-cover"
            />
            <span
                aria-hidden="true"
                class="absolute inset-0 bg-[linear-gradient(180deg,rgba(6,26,18,.64)_0%,rgba(6,26,18,.14)_26%,rgba(6,26,18,.2)_50%,rgba(6,26,18,.88)_100%)]"
            />

            <div class="relative flex items-center gap-3">
                <span
                    class="flex size-11 flex-none items-center justify-center rounded-[13px] bg-white text-[#0b6b47]"
                >
                    <IconLeaf width="22" height="22" />
                </span>
                <span class="leading-tight">
                    <span class="block text-[17px] font-semibold">
                        {{ page.props.name }}
                    </span>
                    <span class="block text-[13px] text-[#E3F4EB]">
                        Hệ thống quản trị
                    </span>
                </span>
            </div>

            <div
                class="relative max-w-[520px] [animation:crm-up_.5s_cubic-bezier(.2,.7,.2,1)_.1s_backwards]"
            >
                <h2
                    class="text-[clamp(26px,3.2vw,36px)] leading-[1.2] font-semibold tracking-[-0.02em]"
                >
                    Nắm tình hình thương lái và các vựa ngay khi mở máy
                </h2>
                <p class="mt-3.5 text-[15.5px] leading-[1.6] text-[#E9F5EF]">
                    Phiếu nhập hàng, tồn kho theo lô, công nợ và lợi nhuận, cập
                    nhật theo từng ca bán của vựa.
                </p>
                <p
                    class="mt-[26px] flex items-center gap-2.5 border-t border-white/30 pt-[18px] text-[13.5px] text-[#E9F5EF]"
                >
                    <IconShield width="20" height="20" />
                    <span>
                        Mỗi thao tác được ghi theo tài khoản đã đăng nhập.
                    </span>
                </p>
            </div>
        </section>

        <section
            class="flex min-w-0 flex-[1.15_1_460px] flex-col gap-7 px-[clamp(14px,4vw,40px)] pt-[26px] pb-[22px]"
        >
            <div
                class="m-auto flex w-full max-w-[400px] [animation:crm-up_.5s_cubic-bezier(.2,.7,.2,1)_backwards] flex-col gap-5"
            >
                <div>
                    <h1
                        class="text-[32px] leading-[1.2] font-semibold tracking-[-0.02em] text-ink"
                    >
                        {{ title }}
                    </h1>
                    <p class="mt-1.5 text-[15px] text-ink-3">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
            <div
                class="flex flex-wrap justify-between gap-2 text-[12.5px] text-ink-3"
            >
                <span>Quên mật khẩu thì liên hệ đơn vị cài đặt hệ thống.</span>
                <span>Phiên bản 1.0</span>
            </div>
        </section>

        <ConnectionToast />
        <Toaster
            position="bottom-center"
            rich-colors
            :theme="resolvedAppearance"
        />
    </div>
</template>
