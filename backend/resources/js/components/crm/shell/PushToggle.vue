<script setup lang="ts">
import { IconBell } from '@/lib/icons';
import {
    disablePush,
    enablePush,
    pushBusy,
    pushError,
    pushNeedsInstall,
    pushState,
} from '@/lib/push';

// Dải bật, tắt thông báo đẩy trong bảng của chuông: thông báo hiện ngay trên máy này, kể cả khi chưa mở CRM.
// Máy chủ chưa cài Firebase cho web hoặc trình duyệt không hỗ trợ thì dải không hiện.
</script>

<template>
    <div
        v-if="pushState !== 'unavailable' || pushNeedsInstall"
        class="flex items-start gap-2.5 border-t border-line px-4 py-2.5 text-[12.5px] leading-[1.45] text-ink-2"
    >
        <IconBell class="mt-0.5 text-ink-3" />

        <div class="min-w-0 flex-1">
            <template v-if="pushNeedsInstall">
                Muốn nhận thông báo trên iPhone, iPad: thêm CRM vào màn hình
                chính rồi mở từ biểu tượng đó.
            </template>
            <template v-else-if="pushState === 'blocked'">
                Trình duyệt đang chặn thông báo của CRM. Bấm biểu tượng bên trái
                thanh địa chỉ, cho phép Thông báo rồi tải lại trang.
            </template>
            <template v-else-if="pushState === 'on'">
                Đang bật trên máy này: thông báo mới hiện ngay, kể cả khi chưa
                mở CRM.
            </template>
            <template v-else>
                Bật để thông báo mới hiện ngay trên máy này, kể cả khi chưa mở
                CRM.
            </template>

            <div v-if="pushError" role="alert" class="mt-1 text-danger-fg">
                {{ pushError }}
            </div>
        </div>

        <button
            v-if="pushState === 'off'"
            type="button"
            class="h-8 flex-none rounded-lg bg-brand px-3 text-[12.5px] font-semibold text-white hover:brightness-95 disabled:opacity-60"
            :disabled="pushBusy"
            @click="enablePush"
        >
            {{ pushBusy ? 'Đang bật…' : 'Bật thông báo' }}
        </button>
        <button
            v-else-if="pushState === 'on'"
            type="button"
            class="h-8 flex-none rounded-lg border border-border bg-card px-3 text-[12.5px] font-medium text-ink-2 hover:bg-hover disabled:opacity-60"
            :disabled="pushBusy"
            @click="disablePush"
        >
            Tắt
        </button>
    </div>
</template>
