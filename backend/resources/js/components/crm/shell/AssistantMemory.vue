<script setup lang="ts">
import { ref } from 'vue';
import { IconX } from '@/lib/icons';
import { assistantRequest } from './assistantDraft';

type Item = {
    id: number;
    revision: number;
    forget_token: string;
    kind: string;
    alias: string;
    context: string;
    target: string;
};
type Result = { rows: Item[]; total: number; pages: number };
const dialog = ref<HTMLDialogElement>();
const result = ref<Result>();
const pending = ref<number>();
const page = ref(1);
const busy = ref(false);
const error = ref('');
const notice = ref('');

async function update(index: number, item?: Item) {
    if (busy.value) return;
    busy.value = true;
    error.value = notice.value = '';
    try {
        if (item && item.id === pending.value) {
            await assistantRequest('forget', {
                id: item.id,
                revision: item.revision,
                token: item.forget_token,
                confirmed: true,
            });
            notice.value =
                'Mình đã quên cách gọi “' +
                item.alias +
                '”. Các phiếu đã lập vẫn giữ nguyên.';
            if (result.value?.rows.length === 1 && index > 1) index--;
        }
        pending.value = undefined;
        result.value = await assistantRequest<Result>('memories?page=' + index);
        page.value = index;
        dialog.value?.querySelector('section')?.scrollTo({ top: 0 });
    } catch (e) {
        pending.value = undefined;
        error.value =
            e instanceof Error
                ? e.message
                : 'Chưa đọc được trí nhớ. Bạn thử lại nhé.';
    } finally {
        busy.value = false;
    }
}
function open() {
    result.value = undefined;
    dialog.value?.showModal();
    void update(1);
}
</script>
<template>
    <button
        type="button"
        class="flex min-h-10 items-center gap-1 rounded-lg border border-brand-line bg-brand-tint p-2 text-left text-[13px] font-semibold text-brand-strong hover:bg-brand-soft"
        @click="open"
    >
        Trí nhớ của Mầm
    </button>
    <dialog
        ref="dialog"
        aria-label="Trí nhớ của Mầm"
        class="m-auto w-[min(510px,calc(100vw-20px))] max-w-none overflow-hidden rounded-2xl border border-border bg-card text-sm text-ink shadow-2xl backdrop:bg-black/35"
        @keydown.stop
        @cancel.prevent="!busy && dialog?.close()"
    >
        <div class="flex max-h-[min(680px,calc(100dvh-48px))] flex-col">
            <header
                class="flex items-start gap-3 border-b border-border px-5 py-4"
            >
                <div class="grow">
                    <h2 class="text-lg font-semibold">Trí nhớ của Mầm</h2>
                    <p class="mt-1 text-[13px] leading-relaxed text-ink-2">
                        Cách gọi bạn đã xác nhận khi lập phiếu. Chỉ tài khoản
                        của bạn dùng những mục này.
                    </p>
                </div>
                <button
                    class="rounded-lg p-2 hover:bg-subtle"
                    type="button"
                    aria-label="Đóng trí nhớ"
                    :disabled="busy"
                    @click="dialog?.close()"
                >
                    <IconX />
                </button>
            </header>
            <section
                class="min-h-0 divide-y divide-border overflow-y-auto overscroll-contain px-5"
                :aria-busy="busy"
            >
                <p v-if="notice" class="py-3 text-brand-strong" role="status">
                    {{ notice }}
                </p>
                <p v-if="busy" class="py-4 text-ink-2" role="status">
                    Đang cập nhật…
                </p>
                <p
                    v-else-if="!result?.total && !error"
                    class="py-5 leading-relaxed text-ink-2"
                >
                    Mình chưa ghi nhớ cách gọi nào. Khi bạn sửa tên sản phẩm,
                    nhà vườn hoặc quy cách rồi xác nhận lưu nháp, mình sẽ học từ
                    những mục bạn sửa.
                </p>
                <div
                    v-for="item in result?.rows"
                    :key="item.id"
                    class="space-y-1 py-3 wrap-anywhere"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs text-ink-3">
                                {{ item.kind
                                }}{{ item.context ? ' · ' + item.context : '' }}
                            </p>
                            <p class="mt-1 font-medium">{{ item.alias }}</p>
                            <p class="mt-0.5 text-brand-strong">
                                → {{ item.target }}
                            </p>
                        </div>
                        <button
                            v-if="pending !== item.id"
                            type="button"
                            :disabled="busy"
                            class="shrink-0 rounded-lg px-2 py-1.5 text-[13px] font-medium text-ink-2 hover:bg-subtle"
                            @click="pending = item.id"
                        >
                            Quên
                        </button>
                    </div>
                    <div
                        v-if="pending === item.id"
                        class="rounded-lg bg-subtle p-3"
                    >
                        <p>
                            Quên cách gọi “{{ item.alias }}” cho các phiếu sau?
                            Các phiếu đã lập vẫn giữ nguyên.
                        </p>
                        <div class="mt-2 flex justify-end gap-4 font-semibold">
                            <button
                                type="button"
                                :disabled="busy"
                                @click="pending = undefined"
                            >
                                Hủy
                            </button>
                            <button
                                type="button"
                                :disabled="busy"
                                class="text-red-700"
                                @click="update(page, item)"
                            >
                                Xác nhận quên
                            </button>
                        </div>
                    </div>
                </div>
            </section>
            <p v-if="error" class="px-5 py-3 text-red-700" role="alert">
                {{ error }}
                <button type="button" class="underline" @click="update(1)">
                    Tải lại
                </button>
            </p>
            <footer
                v-if="result?.total"
                class="flex items-center justify-between gap-4 border-t border-border px-5 py-3 text-[13px] text-ink-2"
            >
                <span>{{ result.total }} mục</span>
                <template v-if="result.pages > 1"
                    ><button
                        type="button"
                        :disabled="busy || page === 1"
                        class="font-medium text-brand-strong disabled:opacity-40"
                        @click="update(page - 1)"
                    >
                        Trang trước
                    </button>
                    <span>{{ page }} / {{ result.pages }}</span>
                    <button
                        type="button"
                        :disabled="busy || page === result.pages"
                        class="font-medium text-brand-strong disabled:opacity-40"
                        @click="update(page + 1)"
                    >
                        Trang sau
                    </button></template
                >
            </footer>
        </div>
    </dialog>
</template>
