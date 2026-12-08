<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PageHeader from '@/components/crm/PageHeader.vue';
import { IconLock } from '@/lib/icons';

// Hiện khi người dùng mở một mục chưa được cấp quyền (EnsureCrmAccess trả trang này kèm mã 403).
defineOptions({ layout: { breadcrumbs: [{ title: 'Chưa được cấp quyền' }] } });

defineProps<{
    title: string;
    needsCost: boolean;
}>();
</script>

<template>
    <Head title="Chưa được cấp quyền" />

    <PageHeader
        :title="title"
        description="Mục này chưa được cấp cho tài khoản của bạn"
    />

    <section class="crm-panel">
        <div
            class="flex flex-col items-center gap-2.5 px-6 pt-16 pb-[72px] text-center"
        >
            <span
                class="flex size-14 items-center justify-center rounded-full bg-idle-bg text-ink-3"
            >
                <IconLock width="24" height="24" />
            </span>
            <div class="text-base font-semibold text-ink">
                Bạn không có quyền xem mục này
            </div>
            <div class="max-w-[460px] text-[13.5px] leading-normal text-ink-3">
                <template v-if="needsCost">
                    {{ title }} cần quyền xem giá vốn và lợi nhuận đầu mối. Nếu
                    cần dùng, báo chủ đầu mối cấp thêm quyền.
                </template>
                <template v-else>
                    Tài khoản của bạn chưa được cấp quyền ở mục này. Nếu cần
                    dùng, báo chủ đầu mối cấp thêm quyền.
                </template>
            </div>
            <div class="mt-1.5">
                <Link href="/" class="crm-btn crm-btn-secondary">
                    Về Tổng quan
                </Link>
            </div>
        </div>
    </section>
</template>
