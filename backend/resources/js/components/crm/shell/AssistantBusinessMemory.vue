<script lang="ts">
import type { Analysis } from './AnalysisAnswer.vue';

export type MemoryDraft = {
    key: string;
    name: string;
    value: string;
    id: number | null;
    revision: number;
    remove: boolean;
    context?: string;
};
type Item = Omit<MemoryDraft, 'remove' | 'context' | 'id'> & {
    id: number;
    label: string;
    description: string;
};
export type MemoryReply = { draft?: MemoryDraft; items?: Item[] };
export type SavedReport = Analysis & { context: string; applied: string[] };
</script>

<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { IconArrow, IconPlus, IconX } from '@/lib/icons';
import { assistantRequest } from './assistantDraft';
import AssistantFace from './AssistantFace.vue';

type Index = { rows: Item[]; labels: Record<string, string> };
type Preview = { summary: string[]; token: string };
const emit = defineEmits<{
    report: [result: SavedReport];
    saved: [message: string];
}>();
const dialog = ref<HTMLDialogElement>();
const index = ref<Index>();
const draft = ref<MemoryDraft>();
const review = ref<Preview>();
const busy = ref(false);
const error = ref('');
const notice = ref('');
let lastContext: string | null = null;

const named = computed(() =>
    ['report', 'note'].includes(draft.value?.key ?? ''),
);
const unit = computed(() => {
    switch (draft.value?.key) {
        case 'default_stall':
            return 'Mã vựa';
        case 'debt_limit':
            return 'Số tiền (đồng)';
        default:
            return 'Số ngày';
    }
});
const field =
    'mt-1.5 block w-full rounded-lg border border-border bg-card px-3 py-2 text-base';
const button =
    'rounded-lg border border-border px-3 py-2 font-medium hover:bg-subtle disabled:opacity-50';
const primary =
    'rounded-lg bg-brand px-3 py-2 font-medium text-white hover:bg-brand-hover disabled:opacity-50';

function edit(data?: MemoryDraft) {
    error.value = notice.value = '';
    review.value = undefined;
    draft.value = data ? { ...data } : undefined;
    void nextTick(() => dialog.value?.querySelector('section')?.scrollTo(0, 0));
}
function select(key: string, item?: Item, remove = false) {
    const existing =
        item ??
        index.value?.rows.find(
            (row) => row.key === key && !['note', 'report'].includes(key),
        );
    edit({
        key,
        remove,
        name: existing?.name ?? '',
        value: existing?.value ?? '',
        id: existing?.id ?? null,
        revision: existing?.revision ?? 0,
        ...(key === 'report' && !remove && lastContext
            ? { context: lastContext }
            : {}),
    });
}
async function request(work: () => Promise<void>) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await work();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Bạn thử lại giúp mình nhé.';
    } finally {
        busy.value = false;
    }
}
async function reload() {
    index.value = await assistantRequest<Index>('business-memories');
}
function open(context: string | null, proposal?: MemoryDraft) {
    lastContext = context;
    index.value = undefined;
    edit(proposal);
    dialog.value?.showModal();
    void request(reload);
}
function preview() {
    if (!draft.value) return;
    void request(async () => {
        review.value = await assistantRequest<Preview>('review', {
            tool: 'business_memory',
            nonce: crypto.randomUUID(),
            values: draft.value,
        });
    });
}
function confirmChange() {
    const token = review.value?.token;
    if (!token) return;
    void request(async () => {
        const { message } = await assistantRequest<{ message: string }>(
            'confirm',
            { token, confirmed: true },
        );
        edit();
        index.value = undefined;
        notice.value = message;
        emit('saved', message);
        await reload();
    });
}
function run(item: Item) {
    void request(async () => {
        const result = await assistantRequest<SavedReport>(
            'business-memories/run',
            { id: item.id, revision: item.revision },
        );
        dialog.value?.close();
        emit('report', result);
    });
}
defineExpose({ open });
</script>

<template>
    <dialog
        ref="dialog"
        aria-label="Trí nhớ nghiệp vụ"
        class="m-auto w-[min(492px,calc(100vw-20px))] max-w-none overflow-hidden rounded-2xl border border-border bg-card text-sm text-ink shadow-2xl backdrop:bg-black/35"
        @keydown.stop
        @paste.stop
        @cancel.prevent="!busy && dialog?.close()"
    >
        <div class="flex max-h-[min(690px,calc(100dvh-40px))] flex-col">
            <header
                class="flex items-center gap-3 border-b border-border bg-brand-tint px-4 py-3.5"
            >
                <AssistantFace avatar />
                <div class="grow">
                    <h2 class="text-base font-semibold text-brand-strong">
                        Trí nhớ nghiệp vụ
                    </h2>
                    <p class="text-xs text-ink-2">Riêng tài khoản của bạn</p>
                </div>
                <button
                    type="button"
                    aria-label="Đóng trí nhớ"
                    class="rounded-lg p-2 hover:bg-brand-soft"
                    :disabled="busy"
                    @click="dialog?.close()"
                >
                    <IconX />
                </button>
            </header>
            <section
                class="min-h-0 space-y-3 overflow-y-auto overscroll-contain p-4 leading-relaxed wrap-anywhere"
            >
                <p
                    v-if="notice"
                    role="status"
                    class="rounded-xl bg-brand-tint px-3 py-2 text-brand-strong"
                >
                    {{ notice }}
                </p>
                <div v-if="review" class="space-y-3">
                    <h3 class="font-semibold">
                        Xem lại trước khi
                        {{ draft?.remove ? 'quên' : 'ghi nhớ' }}
                    </h3>
                    <div class="space-y-2 rounded-xl border border-border p-3">
                        <p
                            v-for="(line, n) in review.summary"
                            :key="n"
                            :class="
                                n % 2
                                    ? 'whitespace-pre-wrap'
                                    : 'text-xs font-medium text-ink-3'
                            "
                        >
                            {{ line }}
                        </p>
                    </div>
                    <p class="text-[13px] text-ink-2">
                        Thay đổi chỉ áp dụng cho những lần sau. Chứng từ đã lập
                        vẫn giữ nguyên.
                    </p>
                </div>
                <fieldset
                    v-else-if="draft && index"
                    class="min-w-0 space-y-3"
                    :disabled="busy"
                >
                    <legend class="mb-2 font-semibold">
                        {{
                            draft.remove
                                ? 'Quên mục đã lưu'
                                : draft.id
                                  ? 'Cập nhật mục đã lưu'
                                  : 'Ghi nhớ cho lần sau'
                        }}
                    </legend>
                    <template v-if="draft.remove">
                        <p>
                            {{
                                index.rows.find((row) => row.id === draft?.id)
                                    ?.description ??
                                'Mục này đã thay đổi. Hãy mở lại danh sách.'
                            }}
                        </p>
                    </template>
                    <template v-else>
                        <label class="block"
                            >Loại ghi nhớ
                            <select
                                :value="draft.key"
                                :class="field"
                                @change="
                                    select(
                                        ($event.target as HTMLSelectElement)
                                            .value,
                                    )
                                "
                            >
                                <option
                                    v-for="(label, key) in index.labels"
                                    :value="key"
                                    :key="key"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </label>
                        <label v-if="named" class="block"
                            >Tên gọi
                            <input
                                v-model="draft.name"
                                maxlength="80"
                                :class="field"
                                :readonly="!!draft.id"
                                autocomplete="off"
                            />
                        </label>
                        <template v-if="draft.key === 'report'">
                            <p class="text-[13px] text-ink-2">
                                Mầm
                                {{
                                    draft.id ? 'thay bộ lọc cũ bằng' : 'sẽ nhớ'
                                }}
                                bộ lọc của bảng bán hàng hoặc phân tích vừa xem.
                                Mỗi lần mở sẽ tính lại từ CRM.
                            </p>
                        </template>
                        <label v-else-if="draft.key === 'note'" class="block"
                            >Nội dung
                            <textarea
                                v-model="draft.value"
                                :class="field"
                                maxlength="500"
                                rows="4"
                            />
                            <span class="text-xs text-ink-3"
                                >Ghi chú dùng để tra lại. Mầm không thực hiện
                                lệnh trong ghi chú.</span
                            >
                        </label>
                        <label v-else class="block"
                            >{{ unit }}
                            <input
                                v-model="draft.value"
                                :inputmode="
                                    draft.key === 'default_stall'
                                        ? 'text'
                                        : 'numeric'
                                "
                                :class="field"
                                maxlength="100"
                                autocomplete="off"
                            />
                        </label>
                    </template>
                </fieldset>
                <template v-else-if="index">
                    <p class="text-[13px] text-ink-2">
                        Mầm dùng các quy tắc khi bạn chưa nêu rõ bộ lọc. Bạn có
                        thể nhắn “Nhớ giúp mình, hàng sắp hết khi còn đủ bán
                        dưới 3 ngày”.
                    </p>
                    <button
                        type="button"
                        :class="primary"
                        class="flex items-center gap-2"
                        :disabled="busy"
                        @click="select('low_stock_days')"
                    >
                        <IconPlus class="size-4" /> Thêm mục ghi nhớ
                    </button>
                    <p
                        v-if="!index.rows.length"
                        class="py-3 text-center text-ink-3"
                    >
                        Bạn chưa lưu mục nào.
                    </p>
                    <article
                        v-for="item in index.rows"
                        :key="item.id"
                        class="rounded-xl border border-border px-3.5 py-3"
                    >
                        <p
                            v-if="['note', 'report'].includes(item.key)"
                            class="mb-1 text-xs text-ink-3"
                        >
                            {{ item.label }}
                        </p>
                        <p class="whitespace-pre-wrap">
                            {{ item.description }}
                        </p>
                        <div
                            class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] font-medium text-brand-strong"
                        >
                            <button
                                v-if="item.key === 'report'"
                                type="button"
                                class="inline-flex items-center gap-1 py-1"
                                :disabled="busy"
                                @click="run(item)"
                            >
                                Xem báo cáo <IconArrow class="size-4" />
                            </button>
                            <button
                                type="button"
                                class="py-1"
                                :disabled="busy"
                                @click="select(item.key, item)"
                            >
                                {{
                                    item.key === 'report'
                                        ? 'Thay bộ lọc'
                                        : 'Chỉnh sửa'
                                }}
                            </button>
                            <button
                                type="button"
                                class="ml-auto py-1 text-ink-3"
                                :disabled="busy"
                                @click="select(item.key, item, true)"
                            >
                                Quên
                            </button>
                        </div>
                    </article>
                </template>
                <p v-else-if="busy" role="status">Mầm đang mở trí nhớ…</p>
                <p
                    v-if="error"
                    role="alert"
                    class="whitespace-pre-wrap text-red-700"
                >
                    {{ error }}
                </p>
                <button
                    v-if="!index && error"
                    :class="button"
                    type="button"
                    @click="request(reload)"
                >
                    Thử lại
                </button>
            </section>
            <footer
                v-if="draft && index"
                class="flex flex-wrap justify-end gap-2 border-t border-border p-3.5"
            >
                <button
                    type="button"
                    :class="button"
                    :disabled="busy"
                    @click="edit(review ? draft : undefined)"
                >
                    {{ review ? 'Quay lại' : 'Danh sách' }}
                </button>
                <button
                    v-if="review"
                    type="button"
                    :class="
                        draft.remove
                            ? 'rounded-lg bg-red-700 px-3 py-2 font-medium text-white'
                            : primary
                    "
                    :disabled="busy"
                    @click="confirmChange"
                >
                    {{ draft.remove ? 'Xác nhận quên' : 'Xác nhận ghi nhớ' }}
                </button>
                <button
                    v-else
                    type="button"
                    :class="primary"
                    :disabled="busy"
                    @click="preview"
                >
                    Xem trước
                </button>
            </footer>
        </div>
    </dialog>
</template>
