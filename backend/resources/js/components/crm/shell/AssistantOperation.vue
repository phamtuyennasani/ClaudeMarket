<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, shallowRef } from 'vue';
import { IconCheck, IconEdit, IconPlus, IconTrash, IconX } from '@/lib/icons';
import { assistantRequest } from './assistantDraft';
import AssistantFace from './AssistantFace.vue';
import AssistantInput from './AssistantInput.vue';
import { suggest } from './assistantOperation';
import type { Task, Form, List, Row, Field, Done } from './assistantOperation';

const crm = usePage();
const props = defineProps<{ task: Task; title: string }>();
const emit = defineEmits<{ saved: []; run: [tool: string, target: string] }>();
const task = props.task;
const nonce = crypto.randomUUID();
const dialog = ref<HTMLDialogElement>();
const body = ref<HTMLElement>();
const busy = ref(false);
const error = ref('');
const query = ref(task.query ?? '');
const stall = ref(task.stall ?? '');
const list = shallowRef<List>();
const page = ref(1);
const form = ref<Form>();
const warnings = ref<string[]>([]);
const review = shallowRef<{ summary: string[]; token: string }>();
const done = shallowRef<Done>();
const secret = ref('');
const resultTarget = ref('');
const next = computed(() => {
    switch (done.value?.status) {
        case 'draft':
            return { key: 'receipt_send', label: 'Gửi cho vựa' };
        case 'waiting':
            return { key: 'receipt_receive', label: 'Nhận hàng' };
        case 'short':
            return { key: 'receipt_short', label: 'Kiểm tra hàng thiếu' };
        case 'received':
            return task.operation === 'receipt_prices'
                ? { key: 'receipt_complete', label: 'Hoàn tất phiếu' }
                : { key: 'receipt_prices', label: 'Kiểm tra giá' };
        default:
            return undefined;
    }
});
function rows(field: Field) {
    return form.value!.defaults[field.key] as Row[];
}
function add(field: Field) {
    if (field.empty) rows(field).push({ ...field.empty });
}
function reset() {
    review.value = undefined;
    error.value = '';
    void nextTick(() => {
        if (body.value) body.value.scrollTop = 0;
    });
}
async function processAction(work: () => Promise<void>) {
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
function close() {
    if (busy.value) return;
    dialog.value?.close();
    if (form.value?.fields.some((f) => f.type === 'password')) {
        form.value = undefined;
        reset();
    }
    secret.value = '';
}
async function show() {
    dialog.value?.showModal();
    if (!list.value && !form.value) await load(task.target, 1, true);
}
async function load(target?: string, p = 1, auto = false) {
    await processAction(async () => {
        reset();
        const request = (id?: string) =>
            assistantRequest<Form | List>('form', {
                tool: task.operation,
                target: id,
                query: query.value,
                stall: stall.value,
                page: p,
            });
        let data = await request(target);
        if (
            auto &&
            query.value &&
            'candidates' in data &&
            data.candidates.length === 1 &&
            !data.more
        )
            data = await request(data.candidates[0].id);
        if ('candidates' in data) {
            list.value = data;
            form.value = undefined;
            page.value = p;
        } else {
            warnings.value = suggest(task, data);
            form.value = data;
            list.value = undefined;
        }
    });
}
function preview() {
    if (review.value || !form.value || busy.value) return;
    const { target, defaults, revision } = form.value;
    void processAction(async () => {
        const response = await assistantRequest<{
            summary: string[];
            token: string;
        }>('review', {
            tool: task.operation,
            values: { target, fields: defaults, revision },
            nonce,
        });
        reset();
        review.value = response;
    });
}
function confirmAction() {
    if (!review.value || !form.value || busy.value || done.value) return;
    const token = review.value.token;
    resultTarget.value = form.value.target ?? '';
    void processAction(async () => {
        const { secret: key, ...response } = await assistantRequest<Done>(
            'confirm',
            { token, confirmed: true },
        );
        done.value = response;
        secret.value = key ?? '';
        form.value = undefined;
        reset();
        if (!secret.value) dialog.value?.close();
        emit('saved');
    });
}
onMounted(() => void show());
</script>
<template>
    <div
        class="rounded-2xl rounded-tl-sm border border-border bg-card p-3.5 leading-relaxed"
    >
        <p class="flex items-center gap-2.5 font-semibold wrap-anywhere">
            <AssistantFace avatar />
            {{ title }}
        </p>
        <template v-if="done">
            <p class="mt-1">{{ done.message }}</p>
            <button
                v-if="next"
                type="button"
                class="mt-2 font-semibold text-brand-strong"
                @click="emit('run', next.key, resultTarget)"
            >
                {{ next.label }} <span aria-hidden="true">→</span>
            </button>
        </template>
        <template v-else>
            <p class="mt-1 text-[13px] text-ink-3">
                Mình chưa thay đổi dữ liệu. Bạn kiểm tra rồi xác nhận nhé.
            </p>
            <button
                type="button"
                class="mt-2 inline-flex items-center gap-1 font-semibold text-brand-strong"
                @click="show"
            >
                <IconEdit class="size-4" /> Mở bản soạn
            </button>
        </template>
    </div>
    <dialog
        ref="dialog"
        :aria-label="title"
        class="m-auto w-[min(640px,calc(100vw-16px))] max-w-none overflow-hidden rounded-2xl border border-border bg-card text-left text-sm text-ink shadow-2xl backdrop:bg-black/35"
        @cancel.prevent="close"
        @keydown.stop
    >
        <div class="flex max-h-[min(850px,calc(100dvh-32px))] flex-col">
            <header
                class="flex shrink-0 items-center gap-3 border-b border-border px-5 py-4"
            >
                <div class="grow">
                    <p class="mb-1 text-xs font-semibold text-brand-strong">
                        {{
                            secret
                                ? 'Đã thực hiện'
                                : review
                                  ? 'Bước 2/2 · Xem lại và xác nhận'
                                  : list
                                    ? 'Chọn mục cần xử lý'
                                    : 'Bước 1/2 · Kiểm tra thông tin'
                        }}
                    </p>
                    <h2 class="text-lg font-semibold">{{ title }}</h2>
                </div>
                <button
                    type="button"
                    :disabled="busy"
                    class="rounded-full p-2 hover:bg-brand-tint"
                    aria-label="Đóng"
                    @click="close"
                >
                    <IconX class="size-5" />
                </button>
            </header>
            <div
                ref="body"
                class="min-h-0 space-y-4 overflow-y-auto overscroll-contain p-4 sm:p-5"
            >
                <template v-if="secret">
                    <p>{{ done?.message }}</p>
                    <p class="text-xs text-ink-3">
                        Khóa chỉ hiển thị tại đây đến khi bạn đóng cửa sổ.
                    </p>
                    <input
                        aria-label="Khóa webhook mới"
                        :value="secret"
                        readonly
                        class="w-full rounded-lg border border-border p-3"
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                </template>
                <template v-else-if="review">
                    <div
                        class="divide-y divide-border overflow-hidden rounded-xl border border-border"
                    >
                        <p
                            v-for="(s, i) in review.summary"
                            :key="i"
                            class="px-3.5 py-2.5 leading-relaxed wrap-anywhere whitespace-pre-line"
                            :class="
                                i === 0
                                    ? 'bg-brand-tint font-semibold text-brand-strong'
                                    : ''
                            "
                        >
                            {{ s }}
                        </p>
                    </div>
                    <p class="text-xs text-ink-3">
                        Bản xem trước có hiệu lực 10 phút. Chỉ nút xác nhận bên
                        dưới mới thực hiện yêu cầu.
                    </p>
                </template>
                <template v-else-if="list">
                    <form
                        class="flex items-center gap-2"
                        @submit.prevent="load()"
                    >
                        <input
                            v-model="query"
                            class="min-w-0 flex-1 rounded-lg border border-border px-3 py-2.5"
                            type="search"
                            placeholder="Tìm theo tên hoặc mã"
                            aria-label="Tên hoặc mã"
                            maxlength="120"
                        />
                        <button
                            class="rounded-lg bg-brand-tint px-4 py-2.5 font-semibold text-brand-strong"
                            :disabled="busy"
                        >
                            Tìm
                        </button>
                    </form>
                    <button
                        v-if="stall"
                        type="button"
                        class="text-brand-strong"
                        @click="
                            stall = '';
                            load();
                        "
                    >
                        Vựa {{ stall }} ×
                    </button>
                    <p
                        v-if="!list.candidates.length && !busy"
                        class="text-ink-3"
                    >
                        Chưa có mục phù hợp với trạng thái hoặc phạm vi bạn phụ
                        trách.
                        <button
                            type="button"
                            class="font-semibold text-brand-strong"
                            @click="
                                query = '';
                                stall = '';
                                load();
                            "
                        >
                            Xem tất cả
                        </button>
                    </p>
                    <div class="divide-y divide-border">
                        <button
                            v-for="c in list.candidates"
                            :key="c.id"
                            type="button"
                            :disabled="busy"
                            class="flex w-full items-center justify-between gap-2 rounded-lg p-3 text-left leading-relaxed wrap-anywhere hover:bg-brand-tint"
                            @click="load(c.id)"
                        >
                            {{ c.label }}
                            <span class="font-semibold text-brand-strong"
                                >→</span
                            >
                        </button>
                    </div>
                    <div
                        v-if="page > 1 || list.more"
                        class="flex justify-between text-brand-strong"
                    >
                        <button
                            type="button"
                            :disabled="page === 1 || busy"
                            @click="load(undefined, page - 1)"
                        >
                            ← Trước
                        </button>
                        <span>Trang {{ page }}</span>
                        <button
                            type="button"
                            :disabled="!list.more || busy"
                            @click="load(undefined, page + 1)"
                        >
                            Tiếp →
                        </button>
                    </div>
                </template>
                <template v-else-if="form">
                    <div
                        class="rounded-xl bg-brand-tint p-3 leading-relaxed wrap-anywhere"
                    >
                        <p class="font-semibold text-brand-strong">
                            {{ form.label }}
                        </p>
                        <button
                            v-if="form.choose"
                            type="button"
                            class="my-1 text-xs font-semibold text-brand-strong underline"
                            :disabled="busy"
                            @click="
                                query = '';
                                stall = '';
                                load();
                            "
                        >
                            Chọn mục khác
                        </button>
                        <p
                            v-for="(hint, i) in form.info"
                            :key="i"
                            class="mt-1 text-[13px]"
                        >
                            {{ hint }}
                        </p>
                    </div>
                    <p
                        v-for="(warning, i) in warnings"
                        :key="i"
                        class="text-amber-800"
                    >
                        {{ warning }}
                    </p>
                    <p
                        v-if="form.fields.some((f) => f.type === 'password')"
                        class="text-xs text-ink-3"
                    >
                        Chỉ nhập thông tin bí mật trong các ô riêng bên dưới.
                        CRM không gửi các ô này vào hội thoại AI.
                    </p>
                    <fieldset
                        :disabled="busy"
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2"
                    >
                        <template v-for="field in form.fields" :key="field.key">
                            <div
                                v-if="field.columns"
                                class="col-span-full min-w-0 space-y-3"
                            >
                                <div
                                    v-for="(row, i) in rows(field)"
                                    :key="i"
                                    class="grid grid-cols-1 gap-3 rounded-xl border border-border p-3 min-[480px]:grid-cols-2"
                                >
                                    <div
                                        class="col-span-full flex items-center justify-between font-semibold"
                                    >
                                        {{ field.label }} {{ i + 1 }}
                                        <button
                                            v-if="field.max"
                                            type="button"
                                            :disabled="
                                                rows(field).length <=
                                                (field.min ?? 0)
                                            "
                                            class="p-1 text-red-700 disabled:opacity-30"
                                            :aria-label="
                                                'Bỏ ' +
                                                field.label +
                                                ' ' +
                                                (i + 1)
                                            "
                                            @click="rows(field).splice(i, 1)"
                                        >
                                            <IconTrash class="size-4" />
                                        </button>
                                    </div>
                                    <AssistantInput
                                        v-for="col in field.columns"
                                        :key="col.key"
                                        :row="row"
                                        :field="col"
                                        @set="(key, v) => (row[key] = v)"
                                    />
                                </div>
                                <button
                                    v-if="
                                        field.max &&
                                        rows(field).length < field.max
                                    "
                                    type="button"
                                    class="inline-flex items-center gap-1 font-semibold text-brand-strong"
                                    @click="add(field)"
                                >
                                    <IconPlus class="size-4" />Thêm
                                    {{ field.label.toLowerCase() }}
                                </button>
                            </div>
                            <AssistantInput
                                v-else
                                :field="field"
                                :row="form.defaults as Row"
                                @set="
                                    (key, v) => {
                                        if (form) form.defaults[key] = v;
                                    }
                                "
                            />
                        </template>
                    </fieldset>
                </template>
                <p v-if="busy" role="status" class="text-sm text-ink-3">
                    Mình đang xử lý…
                </p>
            </div>
            <div
                v-if="error"
                role="alert"
                class="max-h-32 shrink-0 overflow-auto px-4 pb-2 text-sm whitespace-pre-line text-red-700"
            >
                {{ error }}
                <button
                    type="button"
                    class="ml-1 font-semibold underline"
                    @click="load(form?.target ?? undefined)"
                >
                    Tải lại bản soạn
                </button>
            </div>
            <footer
                v-if="form || review || secret"
                class="flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-border p-4"
            >
                <button
                    type="button"
                    :disabled="busy"
                    class="px-2 py-2 font-medium"
                    @click="review ? reset() : close()"
                >
                    {{ review ? 'Sửa lại' : secret ? 'Đóng' : 'Để sau' }}
                </button>
                <p
                    v-if="
                        review &&
                        crm.props.auth.features.mam_v2 &&
                        !crm.props.auth.user?.is_owner
                    "
                    class="text-sm text-ink-3"
                >
                    Đây là bản xem trước. Chỉ chủ CRM có thể soát và xác nhận
                    trong cuộc trò chuyện của mình.
                </p>
                <button
                    v-else-if="review"
                    type="button"
                    :disabled="busy"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-strong px-4 py-3 font-semibold text-white disabled:opacity-60"
                    @click="confirmAction"
                >
                    <IconCheck class="size-4" />Xác nhận thực hiện
                </button>
                <button
                    v-else-if="form"
                    type="button"
                    :disabled="busy"
                    class="rounded-xl bg-brand-strong px-4 py-3 font-semibold text-white disabled:opacity-60"
                    @click="preview"
                >
                    Xem trước
                </button>
            </footer>
        </div>
    </dialog>
</template>
