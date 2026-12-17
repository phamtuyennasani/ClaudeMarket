<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, shallowRef, watch } from 'vue';
import {
    IconCheck,
    IconPlus,
    IconTrash,
    IconX,
    IconEdit,
    IconArrow,
} from '@/lib/icons';
import { qty } from '@/lib/format';
import AssistantFace from './AssistantFace.vue';
import {
    assistantRequest,
    makeForm,
    linePack,
    recalledItems,
    payload,
    receiptLine,
    receiptProduct,
    sameName,
    sameProduct,
    supplierMatches,
    titles,
} from './assistantDraft';
import {
    fillReply,
    needsPrice,
    nextQuestion,
    readReply,
    replyChoices,
} from './receiptQuestions';
import type { Answer, ReceiptReply } from './receiptQuestions';
import type {
    Draft,
    Form,
    Options,
    ReceiptLine,
    Saved,
} from './assistantDraft';

const page = usePage();
const props = defineProps<{
    draft: Draft;
    original?: string;
    photo?: string;
    nested?: boolean;
    active?: boolean;
    baseProduct?: string;
    marking?: string;
}>();
const emit = defineEmits<{
    saved: [result: Saved];
    cancel: [];
    run: [tool: string, target: string];
    clarify: [reply?: ReceiptReply];
}>();
const action = props.draft.tool;
const raw = props.draft.fields;
const receipt = action === 'receipt_create';
const announce = action === 'announcement_send';
const product = action === 'product_create';
const customer = action === 'customer_create';
const nonce = crypto.randomUUID();
const modal = ref<HTMLDialogElement>();
const section = ref<HTMLElement>();
const form = ref<Form>();
const options = shallowRef<Options>();
const extra = ref<{ draft: Draft; line: ReceiptLine }>();
const saved = ref<Saved>();
const editing = ref(false);
const review = ref<{
    summary: string[];
    token: string;
    draft_count?: number;
    learning?: string[];
}>();
const error = ref('');
const busy = ref(false);
const sharedSupplier = ref<number | null>(null);
const remaining = computed(
    () =>
        form.value?.lines.filter(
            (l) =>
                !l.product_id ||
                !l.packaging_id ||
                !l.supplier_id ||
                !Number(l.expected_qty) ||
                needsPrice(l),
        ).length ?? 0,
);
function packs(line: ReceiptLine) {
    return (
        options.value?.products.find((p) => p.id === line.product_id)
            ?.packagings ?? []
    );
}
// Giữ riêng từng nhà vườn, quy cách và dấu sơn, kể cả khi cùng một sản phẩm.
const extracted = computed(() => {
    const groups = new Map<
        string,
        {
            product: string;
            supplier?: string;
            pack: string;
            total: number;
            marking?: string;
        }
    >();
    for (const [i, line] of (form.value?.lines ?? []).entries()) {
        const amount = Number(line.expected_qty);
        if (!(amount > 0)) continue;
        const product = options.value?.products.find(
            (p) => p.id === line.product_id,
        );
        const pack = product?.packagings.find(
            (p) => p.id === line.packaging_id,
        );
        const name = product?.name ?? line.source.product;
        const supplier = options.value?.suppliers.find(
            (s) => s.id === line.supplier_id,
        )?.name;
        const unit = pack?.label ?? line.source.packaging;
        const marking = line.source.marking;
        const key = JSON.stringify([
            product?.id ?? name,
            line.supplier_id ?? i + '-unresolved',
            pack?.id ?? unit,
            marking,
            !name || !unit ? i : null,
        ]).toLocaleLowerCase('vi');
        const group = groups.get(key) ?? {
            product: name || 'Dòng ' + (i + 1),
            supplier:
                supplier ??
                (line.source.supplier
                    ? line.source.supplier + ' (cần chọn)'
                    : undefined),
            marking:
                name &&
                marking &&
                name
                    .toLocaleLowerCase('vi')
                    .endsWith(marking.toLocaleLowerCase('vi'))
                    ? undefined
                    : marking,
            pack: unit || '· chưa rõ quy cách',
            total: 0,
        };
        group.total += Math.round(amount * 1000);
        groups.set(key, group);
    }
    return Array.from(groups.values());
});
const missingProducts = computed(() => {
    const pending = new Map<string, ReceiptLine>();
    if (!options.value || !receipt) return [];
    for (const line of form.value?.lines ?? []) {
        const { product } = line.source;
        if (
            line.product_id ||
            !product ||
            options.value.products.some((p) => sameProduct(p.name, product)) ||
            receiptProduct(options.value, line.source)
        )
            continue;
        const key = product.normalize('NFC').toLocaleLowerCase('vi');
        if (!pending.has(key)) pending.set(key, line);
    }
    return Array.from(pending.values());
});

// Chỉ dùng lại đơn vị và hệ số của mặt hàng gốc khi người lập chủ động chọn.
const templateProduct = computed(() => {
    if (!product || !props.nested || !props.baseProduct) return;
    const matches = options.value?.products.filter((p) =>
        sameProduct(p.name, props.baseProduct),
    );
    if (
        matches?.length === 1 &&
        matches[0].packagings.length &&
        matches[0].packagings.length <= 30
    )
        return matches[0];
});
const canUseTemplate = computed(() => {
    const current = form.value;
    if (
        !templateProduct.value ||
        !current ||
        current.base_unit ||
        current.packagings.length !== 1
    )
        return false;
    const pack = current.packagings[0];
    return !pack.label && !pack.unit_name && pack.base_qty === 1;
});
function useTemplate() {
    if (!canUseTemplate.value || !templateProduct.value || !form.value) return;
    form.value.base_unit = templateProduct.value.base_unit;
    form.value.packagings = templateProduct.value.packagings.map(
        ({ label, unit_name, base_qty }) => ({ label, unit_name, base_qty }),
    );
}
const duplicates = computed(() => {
    const groups = new Map<
        string,
        { rows: number[]; product?: string; supplier?: string }
    >();
    form.value?.lines.forEach((line, i) => {
        if (!line.product_id || !line.supplier_id) return;
        const key = line.product_id + ':' + line.supplier_id;
        const group = groups.get(key) ?? {
            rows: [] as number[],
            product: options.value?.products.find(
                (p) => p.id === line.product_id,
            )?.name,
            supplier: options.value?.suppliers.find(
                (s) => s.id === line.supplier_id,
            )?.name,
        };
        group.rows.push(i + 1);
        groups.set(key, group);
    });
    return Array.from(groups.values()).filter((group) => group.rows.length > 1);
});
const handling = ref<HTMLSelectElement>();
const hasSource = receipt && !!raw.lines?.length;
const canLearn = hasSource && raw.lines?.some((l) => l.memory);
const recalled = computed(() =>
    form.value && options.value && canLearn
        ? recalledItems(form.value, options.value)
        : [],
);
const question = computed(() => {
    if (!hasSource || !form.value || !options.value || saved.value) return;
    return nextQuestion(form.value, options.value, !!duplicates.value.length);
});
const choices = computed(() =>
    question.value && options.value
        ? replyChoices(question.value, options.value)
        : [],
);
const answerNote = ref('');
const suggestedName = ref('');
const canAddSupplier = computed(() => {
    if (!options.value?.tools.includes('supplier_create')) return false;
    const name = suggestedName.value || question.value?.line?.source.supplier;
    return !supplierMatches(options.value, name).length;
});
watch(question, () => {
    suggestedName.value = '';
});
const visibleQuestion = computed(() =>
    props.active && !editing.value && !extra.value ? question.value : undefined,
);
watch(visibleQuestion, (current) => {
    if (!current) {
        emit('clarify');
        return;
    }
    emit('clarify', {
        placeholder: current.placeholder,
        respond: async (text) => {
            const catalogue = options.value;
            if (!catalogue || visibleQuestion.value !== current) return;
            await run(async () => {
                const answer = await readReply(current, catalogue, text);
                if (current !== visibleQuestion.value) return;
                if (!answer) {
                    error.value =
                        current.field === 'supplier'
                            ? 'Mình chưa rõ là vườn nào. Bạn chọn một nhà cung cấp hoặc gửi đúng mã giúp mình nhé.'
                            : 'Mình chưa xác định được. Bạn ghi rõ hơn hoặc chọn trong bản soạn nhé.';
                    return;
                }
                if ('openProduct' in answer) {
                    if (current.line)
                        beginExtra(
                            current.line,
                            'product_create',
                            suggestedName.value,
                        );
                    return;
                }
                if ('unmatched' in answer) {
                    suggestedName.value = answer.unmatched;
                    error.value =
                        'Mình chưa thấy “' +
                        answer.unmatched +
                        '” trong danh mục. Bạn có thể chọn tên khác' +
                        (catalogue.tools.includes(
                            current.field === 'product'
                                ? 'product_create'
                                : 'supplier_create',
                        )
                            ? ' hoặc thêm mới nhé.'
                            : ' nhé.');
                    return;
                }
                acceptAnswer(answer);
            });
        },
    });
});
function acceptAnswer(answer: Answer) {
    const q = visibleQuestion.value;
    if (!q || !form.value || !options.value) return;
    error.value = '';
    fillReply(form.value, options.value, q, answer);
    answerNote.value =
        (q.index ? 'Dòng ' + q.index + ' · ' : '') + answer.label;
}
function selectAnswer(event: Event) {
    const choice =
        choices.value[(event.target as HTMLSelectElement).selectedIndex - 1];
    if (choice) acceptAnswer(choice);
}
const unnamed = computed(
    () =>
        form.value?.lines.filter(
            (line) => !line.supplier_id && !line.source.supplier,
        ) ?? [],
);
function matchingSuppliers(line: ReceiptLine) {
    return (
        form.value?.lines.filter(
            (other) =>
                !other.supplier_id &&
                sameName(line.source.supplier, other.source.supplier),
        ) ?? []
    );
}
function repeatSupplier(line: ReceiptLine) {
    if (!line.supplier_id) return;
    for (const other of matchingSuppliers(line))
        other.supplier_id = line.supplier_id;
}
function beginExtra(
    line: ReceiptLine,
    type: 'product_create' | 'supplier_create',
    suggested?: string,
) {
    const name =
        suggested ||
        (type === 'product_create'
            ? line.source.product
            : line.source.supplier);
    error.value = '';
    extra.value = { line, draft: { tool: type, fields: { name } } };
}
async function linked(result: Saved) {
    const child = extra.value;
    extra.value = undefined;
    if (!child) return;
    if (!editing.value) answerNote.value = result.message;
    await run(async () => {
        options.value = await assistantRequest<Options>('options');
        if (child.draft.tool === 'product_create') {
            for (const line of form.value?.lines ?? []) {
                if (
                    line !== child.line &&
                    (line.product_id ||
                        receiptProduct(options.value, line.source)?.id !==
                            result.id)
                )
                    continue;
                line.product_id = result.id;
                line.packaging_id = linePack(
                    options.value,
                    line.product_id,
                    line.source,
                );
            }
        } else child.line.supplier_id = result.id;
    });
}
function applySupplier() {
    for (const line of unnamed.value) line.supplier_id = sharedSupplier.value;
}
async function run(task: () => Promise<void>) {
    if (busy.value) return;
    error.value = '';
    busy.value = true;
    try {
        await task();
    } catch (e) {
        error.value =
            e instanceof Error && !(e instanceof TypeError)
                ? e.message
                : 'Kết nối bị gián đoạn. Bạn kiểm tra lại trước khi thao tác nhé.';
    } finally {
        busy.value = false;
    }
}
function close() {
    if (busy.value) return;
    modal.value?.close();
    editing.value = false;
    review.value = undefined;
    if (props.nested) emit('cancel');
}
async function loadOptions() {
    await run(async () => {
        options.value = await assistantRequest<Options>('options');
        if (!options.value.tools.includes(action))
            throw new Error('Tài khoản hiện không có quyền thao tác này.');
        form.value ??= makeForm(options.value, raw);
    });
}
function openDraft() {
    editing.value = true;
    answerNote.value = '';
    if (!modal.value?.open) modal.value?.showModal();
}
async function show() {
    openDraft();
    await loadOptions();
}
function preview() {
    if (!form.value || !options.value || review.value) return;
    if (question.value && question.value.field !== 'duplicate_handling') {
        const { index, prompt } = question.value;
        error.value = (index ? 'Dòng ' + index + ' · ' : '') + prompt;
        section.value
            ?.querySelector<HTMLElement>(
                index ? '[data-part="' + index + '"]' : 'fieldset',
            )
            ?.scrollIntoView({ block: 'start' });
        return;
    }
    if (receipt && duplicates.value.length && !form.value.duplicate_handling) {
        error.value =
            'Bạn chọn cách xử lý các dòng cùng sản phẩm và nhà cung cấp trước khi xem nhé.';
        handling.value?.focus();
        return;
    }
    const values = payload(action, form.value, options.value);
    void run(async () => {
        review.value = await assistantRequest('review', {
            tool: action,
            nonce,
            values,
        });
        await nextTick();
        section.value?.scrollTo({ top: 0 });
    });
}
function confirm() {
    const token = review.value?.token;
    if (!token || saved.value) return;
    void run(async () => {
        const result = await assistantRequest<Saved>('confirm', {
            token,
            confirmed: true,
        });
        saved.value = result;
        review.value = undefined;
        modal.value?.close();
        emit('saved', result);
    });
}
function back() {
    error.value = '';
    review.value = undefined;
}
onMounted(async () => {
    if (!hasSource) return show();
    await loadOptions();
    if (!question.value) openDraft();
});
</script>
<template>
    <div
        v-if="!nested"
        class="rounded-2xl rounded-tl-sm border border-border bg-card p-3.5 leading-relaxed"
    >
        <div class="flex items-center gap-2.5 wrap-anywhere">
            <AssistantFace avatar />
            <p v-if="saved">{{ saved.message }}</p>
            <p v-else class="font-semibold">{{ titles[action] }}</p>
        </div>
        <template v-if="!saved">
            <p class="mt-1 text-[13px] text-ink-3">
                {{
                    receipt && raw.lines?.length
                        ? 'Mình đã tách ' + raw.lines.length + ' dòng hàng.'
                        : 'Bạn xem lại giúp mình nhé.'
                }}
                {{ announce ? 'Chưa gửi thông báo.' : 'Chưa lưu vào CRM.' }}
            </p>
            <details
                v-if="recalled.length"
                class="mt-2 text-[13px] text-brand-strong"
            >
                <summary class="cursor-pointer font-medium">
                    Mình đã điền {{ recalled.length }} mục theo lần bạn xác nhận
                    trước.
                </summary>
                <p
                    v-for="item in recalled"
                    :key="item"
                    class="mt-1 wrap-anywhere"
                >
                    {{ item }}
                </p>
            </details>
            <p
                v-if="answerNote"
                class="mt-2 flex items-center gap-1 text-[13px] font-medium wrap-anywhere text-brand-strong"
            >
                <IconCheck class="size-4 shrink-0" />{{ answerNote }}
            </p>
            <div
                v-if="visibleQuestion"
                class="mt-3 space-y-2 border-t border-border pt-3"
            >
                <p
                    v-if="visibleQuestion.line"
                    class="line-clamp-3 border-l-2 border-brand-line pl-2.5 text-[13px] wrap-anywhere text-ink-2"
                >
                    Dòng {{ visibleQuestion.index }}
                    <template v-if="visibleQuestion.line.source.source">
                        · “{{ visibleQuestion.line.source.source }}”</template
                    >
                </p>
                <p class="font-medium wrap-anywhere">
                    {{ visibleQuestion.prompt }}
                </p>
                <select
                    v-if="
                        (visibleQuestion.field === 'product' &&
                            choices.length) ||
                        choices.length >
                            (visibleQuestion.field === 'packaging' ? 5 : 3)
                    "
                    :key="visibleQuestion.field + visibleQuestion.index"
                    :aria-label="visibleQuestion.prompt"
                    class="block w-full min-w-0 rounded-lg border border-border bg-card px-2 py-2 text-base sm:text-sm"
                    :disabled="busy"
                    @change="selectAnswer"
                >
                    <option value="">
                        {{
                            visibleQuestion.field === 'product' &&
                            visibleQuestion.missingProduct
                                ? 'Chọn sản phẩm khác…'
                                : 'Chọn từ danh mục…'
                        }}
                    </option>
                    <option
                        v-for="choice in choices"
                        :key="choice.value"
                        :value="choice.value"
                    >
                        {{ choice.label }}
                    </option>
                </select>
                <div v-else-if="choices.length" class="flex flex-wrap gap-1.5">
                    <button
                        v-for="choice in choices"
                        :key="choice.value"
                        type="button"
                        class="max-w-full rounded-lg border border-brand-line bg-brand-tint px-2.5 py-2 text-left text-[13px] font-medium wrap-anywhere text-brand-strong hover:bg-brand-soft"
                        :disabled="busy"
                        @click="acceptAnswer(choice)"
                    >
                        {{ choice.label }}
                    </button>
                </div>
                <button
                    v-if="
                        visibleQuestion.field === 'product' &&
                        visibleQuestion.line &&
                        (suggestedName ||
                            visibleQuestion.missingProduct ||
                            !visibleQuestion.line.source.product) &&
                        options?.tools.includes('product_create')
                    "
                    class="flex items-center gap-1 text-left font-semibold wrap-anywhere text-brand-strong"
                    type="button"
                    :disabled="busy"
                    @click="
                        beginExtra(
                            visibleQuestion.line,
                            'product_create',
                            suggestedName,
                        )
                    "
                >
                    <IconPlus class="size-4 shrink-0" />Thêm
                    {{
                        suggestedName ||
                        visibleQuestion.line.source.product ||
                        'sản phẩm'
                    }}
                </button>
                <button
                    v-if="
                        visibleQuestion.field === 'supplier' &&
                        visibleQuestion.line &&
                        canAddSupplier
                    "
                    class="flex items-center gap-1 text-left font-semibold wrap-anywhere text-brand-strong"
                    type="button"
                    :disabled="busy"
                    @click="
                        beginExtra(
                            visibleQuestion.line,
                            'supplier_create',
                            suggestedName,
                        )
                    "
                >
                    <IconPlus class="size-4 shrink-0" />Thêm nhà cung cấp
                    {{ suggestedName || visibleQuestion.line.source.supplier }}
                </button>
                <p v-if="error" role="alert" class="text-[13px] text-red-700">
                    {{ error }}
                </p>
            </div>
            <p v-else-if="hasSource && !question && !busy && form" class="mt-2">
                Bạn mở bản soạn để kiểm tra trước khi lưu nhé.
            </p>
        </template>
        <div
            v-if="saved && receipt && saved.drafts && saved.drafts.length > 1"
            class="mt-2 divide-y divide-border"
        >
            <div
                v-for="item in saved.drafts"
                :key="item.id"
                class="flex flex-wrap items-center justify-between gap-2 py-2"
            >
                <a
                    :href="item.source"
                    target="_blank"
                    rel="noopener"
                    class="font-medium text-brand-strong"
                    >{{ item.code }} ↗</a
                >
                <button
                    type="button"
                    class="inline-flex items-center gap-1 font-semibold text-brand-strong"
                    :aria-label="'Gửi phiếu ' + item.code + ' cho vựa'"
                    @click="emit('run', 'receipt_send', String(item.id))"
                >
                    Gửi cho vựa <IconArrow />
                </button>
            </div>
        </div>
        <button
            v-else-if="saved && receipt"
            type="button"
            class="mt-2 inline-flex items-center gap-1 font-semibold text-brand-strong"
            @click="emit('run', 'receipt_send', String(saved.id))"
        >
            Gửi cho vựa <IconArrow />
        </button>
        <a
            v-else-if="saved"
            class="mt-2 inline-flex items-center gap-1 font-semibold text-brand-strong"
            :href="saved.source"
            target="_blank"
            rel="noopener"
            >Mở trong CRM <IconArrow
        /></a>
        <button
            v-else
            type="button"
            class="mt-2 flex items-center gap-1 font-semibold text-brand-strong"
            :disabled="busy"
            @click="show"
        >
            <IconEdit class="size-4" />Mở bản soạn
        </button>
    </div>
    <dialog
        v-if="!saved"
        ref="modal"
        :aria-label="titles[action]"
        class="assistant-form m-auto w-[min(680px,calc(100vw-16px))] max-w-none overflow-hidden rounded-2xl border border-border bg-card text-left text-sm text-ink shadow-2xl backdrop:bg-black/35"
        @cancel.prevent="close"
        @keydown.esc.stop
        @keydown.stop
    >
        <div class="flex max-h-[min(880px,calc(100dvh-32px))] flex-col">
            <header
                class="flex shrink-0 items-center gap-3 border-b border-border px-5 py-4"
            >
                <div class="grow">
                    <p class="mb-1 text-xs font-medium text-brand-strong">
                        {{
                            review
                                ? 'Bước 2 / 2 · Kiểm tra lần cuối'
                                : 'Bước 1 / 2 · Bản soạn chưa lưu'
                        }}
                    </p>
                    <h2 class="text-lg font-semibold">{{ titles[action] }}</h2>
                </div>
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-lg hover:bg-subtle"
                    aria-label="Đóng bản soạn"
                    :disabled="busy"
                    @click="close"
                >
                    <IconX />
                </button>
            </header>
            <section
                ref="section"
                class="min-h-0 space-y-4 overflow-y-auto overscroll-contain px-5 py-4"
            >
                <details
                    v-if="photo || original"
                    class="rounded-xl border border-border p-3"
                >
                    <summary
                        class="cursor-pointer font-medium text-brand-strong"
                    >
                        Đối chiếu {{ photo ? 'ảnh gốc' : 'tin nhắn gốc' }}
                    </summary>
                    <a v-if="photo" :href="photo" target="_blank" rel="noopener"
                        ><img
                            :src="photo"
                            alt="Ảnh admin đã chọn"
                            class="mt-3 max-h-80 w-full object-contain"
                    /></a>
                    <p
                        v-if="original"
                        class="mt-2 leading-relaxed wrap-anywhere whitespace-pre-wrap"
                    >
                        {{ original }}
                    </p>
                </details>
                <div
                    v-if="receipt && extracted.length && !review"
                    class="space-y-1.5 rounded-xl bg-brand-tint px-3.5 py-3 text-brand-strong"
                >
                    <p class="text-xs font-semibold">
                        Bản soạn · {{ form?.lines.length }} dòng hàng
                    </p>
                    <div
                        v-for="(group, i) in extracted"
                        :key="i"
                        class="flex flex-wrap justify-between gap-x-3 text-sm wrap-anywhere"
                    >
                        <span class="min-w-0 wrap-anywhere"
                            >{{ group.product
                            }}<span
                                v-if="group.marking"
                                class="font-normal text-ink-2"
                            >
                                · {{ group.marking }}</span
                            >
                            <span class="block text-xs font-normal text-ink-2">
                                {{
                                    group.supplier
                                        ? 'NCC · ' + group.supplier
                                        : 'Chưa chọn nhà cung cấp'
                                }}
                            </span>
                        </span>
                        <strong class="font-semibold tabular-nums">{{
                            qty(group.total / 1000, group.pack)
                        }}</strong>
                    </div>
                </div>
                <details
                    v-if="raw.warnings"
                    :open="!review && !recalled.length"
                    class="rounded-xl bg-amber-50 p-3 text-amber-900"
                >
                    <summary class="cursor-pointer font-medium">
                        Lưu ý khi đọc nguồn ban đầu
                    </summary>
                    <p class="mt-1 wrap-anywhere whitespace-pre-line">
                        {{ raw.warnings }}
                    </p>
                </details>
                <template v-if="review">
                    <p
                        class="rounded-xl bg-brand-tint p-3 leading-relaxed text-brand-strong"
                    >
                        {{
                            announce
                                ? 'Sau khi xác nhận, nhân viên các vựa đã chọn sẽ nhận thông báo này.'
                                : receipt
                                  ? (review.draft_count ?? 1) > 1
                                      ? 'Bạn kiểm tra cả ' +
                                        review.draft_count +
                                        ' phiếu trước khi lưu nháp nhé. Mỗi phiếu cần được duyệt riêng khi gửi cho vựa.'
                                      : 'Chỉ lưu phiếu nháp. Bạn có thể mở phiếu để kiểm tra và gửi cho vựa sau.'
                                  : 'Sau khi xác nhận, thông tin này sẽ được lưu vào CRM.'
                        }}
                    </p>
                    <div
                        v-if="review.learning?.length"
                        class="space-y-1.5 rounded-xl border border-brand-line p-3 text-[13px]"
                    >
                        <p class="font-semibold text-brand-strong">
                            Mầm sẽ ghi nhớ sau khi bạn xác nhận
                        </p>
                        <p
                            v-for="(item, i) in review.learning"
                            :key="i"
                            class="wrap-anywhere"
                        >
                            {{ item }}
                        </p>
                    </div>
                    <ol class="divide-y divide-border">
                        <li
                            v-for="(item, i) in review.summary"
                            :key="i"
                            class="py-2.5 leading-relaxed wrap-anywhere whitespace-pre-wrap first:font-semibold"
                            :class="{
                                'font-semibold text-brand-strong':
                                    receipt && item.startsWith('Phiếu nháp '),
                            }"
                        >
                            {{ item }}
                        </li>
                    </ol>
                    <p class="text-xs text-ink-3">
                        Bản xem trước có hiệu lực 10 phút.
                    </p>
                </template>
                <fieldset
                    v-else-if="form && options"
                    :disabled="busy"
                    class="min-w-0 space-y-4"
                >
                    <div
                        v-if="canLearn"
                        class="space-y-2 rounded-xl border border-brand-line p-3 text-[13px]"
                    >
                        <div
                            v-if="recalled.length"
                            class="space-y-1.5 border-b border-border pb-2"
                        >
                            <p class="font-semibold text-brand-strong">
                                Mầm đã điền theo trí nhớ
                            </p>
                            <p
                                v-for="item in recalled"
                                :key="item"
                                class="wrap-anywhere"
                            >
                                {{ item }}
                            </p>
                            <p class="text-ink-3">
                                Bạn có thể sửa lại từng dòng bên dưới.
                            </p>
                        </div>
                        <label class="items-center gap-2">
                            <input
                                type="checkbox"
                                class="size-4 shrink-0 accent-brand"
                                v-model="form.remember"
                            />
                            Ghi nhớ cách gọi sau khi xác nhận lưu nháp
                        </label>
                        <p class="text-xs leading-relaxed text-ink-3">
                            Chỉ lưu cách gọi sản phẩm, nhà vườn và quy cách bạn
                            sửa cho tài khoản này. Không lưu ảnh hay đoạn chat
                            vào trí nhớ.
                        </p>
                    </div>
                    <div
                        v-if="receipt || customer"
                        class="grid gap-3 sm:grid-cols-2"
                    >
                        <label
                            >Vựa {{ receipt ? 'nhận hàng' : 'của khách' }}
                            <select v-model="form.stall_id">
                                <option :value="null">
                                    {{
                                        raw.stall
                                            ? 'Kiểm tra ' + raw.stall
                                            : 'Chọn vựa'
                                    }}
                                </option>
                                <option
                                    v-for="s in options.stalls"
                                    :key="s.id"
                                    :value="s.id"
                                >
                                    {{ s.code }} · {{ s.name }}
                                </option>
                            </select>
                        </label>
                        <label v-if="receipt"
                            >Ngày nhập<input
                                v-model="form.receipt_date"
                                type="date"
                            />
                            <span
                                v-if="
                                    !raw.receipt_date &&
                                    raw.lines?.length &&
                                    form.receipt_date === options.today
                                "
                                class="mt-1 block text-xs font-normal text-ink-3"
                                >Bạn đang chọn ngày hôm nay.</span
                            >
                            <button
                                v-if="!form.receipt_date"
                                type="button"
                                class="add"
                                @click="form.receipt_date = options.today"
                            >
                                Chọn hôm nay
                            </button>
                        </label>
                    </div>
                    <template v-if="receipt">
                        <div
                            v-if="missingProducts.length"
                            class="space-y-2 rounded-xl border border-border p-3"
                        >
                            <p class="font-medium">
                                Sản phẩm chưa khớp danh mục
                            </p>
                            <template
                                v-if="options.tools.includes('product_create')"
                            >
                                <p
                                    class="text-[13px] leading-relaxed text-ink-2"
                                >
                                    Bạn có thể thêm mới hoặc chọn sản phẩm khác
                                    ở từng dòng.
                                </p>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        v-for="line in missingProducts"
                                        :key="line.key"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg bg-brand-tint px-2.5 py-2 text-left text-[13px] font-semibold wrap-anywhere text-brand-strong hover:bg-brand-soft"
                                        :aria-label="
                                            'Thêm ' + line.source.product
                                        "
                                        @click="
                                            beginExtra(line, 'product_create')
                                        "
                                    >
                                        <IconPlus class="size-4 shrink-0" />{{
                                            line.source.product
                                        }}
                                    </button>
                                </div>
                            </template>
                            <p
                                v-else
                                class="text-[13px] leading-relaxed text-ink-2"
                            >
                                {{
                                    missingProducts
                                        .map((line) => line.source.product)
                                        .join(', ')
                                }}. Bạn kiểm tra lại danh mục hoặc nhờ người có
                                quyền thêm sản phẩm nhé.
                            </p>
                        </div>
                        <div
                            v-if="duplicates.length"
                            class="space-y-2 rounded-xl border border-brand-line bg-brand-tint p-3"
                        >
                            <p class="font-semibold text-brand-strong">
                                Cùng sản phẩm và nhà cung cấp
                            </p>
                            <p
                                v-for="(group, i) in duplicates"
                                :key="i"
                                class="text-[13px] leading-relaxed"
                            >
                                Dòng {{ group.rows.join(', ') }} ·
                                {{ group.product }} · {{ group.supplier }}
                            </p>
                            <label
                                >Cách lập phiếu
                                <select
                                    ref="handling"
                                    v-model="form.duplicate_handling"
                                    @change="error = ''"
                                >
                                    <option value="">Chọn cách xử lý</option>
                                    <option value="combine_equal">
                                        Gộp khi cùng quy cách và giá
                                    </option>
                                    <option value="separate">
                                        Tách các phần trùng sang phiếu riêng
                                    </option>
                                </select>
                            </label>
                            <p class="text-xs leading-relaxed text-ink-2">
                                Khi gộp, mình giữ số lượng và ghi chú từng phần.
                                Các phần khác quy cách hoặc giá sẽ sang phiếu
                                riêng.
                            </p>
                        </div>
                        <div
                            class="flex items-end gap-2"
                            v-if="form.lines.length > 1 && unnamed.length > 1"
                        >
                            <label class="min-w-0 grow"
                                >Nhà cung cấp cho {{ unnamed.length }} dòng
                                không ghi tên
                                <select v-model="sharedSupplier">
                                    <option :value="null">
                                        Chọn nhà cung cấp
                                    </option>
                                    <option
                                        v-for="s in options.suppliers"
                                        :key="s.id"
                                        :value="s.id"
                                    >
                                        {{ s.code }} · {{ s.name }}
                                    </option>
                                </select>
                            </label>
                            <button
                                type="button"
                                class="crm-btn crm-btn-secondary"
                                :disabled="!sharedSupplier"
                                @click="applySupplier"
                            >
                                Áp dụng
                            </button>
                        </div>
                        <p
                            v-if="remaining"
                            class="text-[13px] font-medium text-amber-800"
                        >
                            Còn {{ remaining }} dòng cần bổ sung.
                            {{
                                question?.index
                                    ? 'Dòng ' +
                                      question.index +
                                      ' · ' +
                                      question.prompt
                                    : ''
                            }}
                        </p>
                        <div
                            v-for="(line, i) in form.lines"
                            :key="line.key"
                            :data-part="i + 1"
                            class="space-y-3 rounded-xl border border-border bg-subtle p-3"
                        >
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <h3 class="min-w-0 font-semibold wrap-anywhere">
                                    Dòng {{ i + 1 }}
                                    <span class="font-normal text-ink-3">{{
                                        [
                                            line.source.product,
                                            line.source.quantity,
                                            line.source.packaging,
                                            line.source.supplier,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}</span>
                                </h3>
                                <button
                                    type="button"
                                    :aria-label="'Bỏ dòng ' + (i + 1)"
                                    class="shrink-0 rounded-lg p-2 hover:bg-card"
                                    @click="form.lines.splice(i, 1)"
                                >
                                    <IconTrash />
                                </button>
                            </div>
                            <p
                                v-if="line.source.source"
                                class="border-l-2 border-brand-line pl-2.5 text-[13px] wrap-anywhere text-ink-2"
                            >
                                “{{ line.source.source }}”
                            </p>
                            <div class="grid min-w-0 gap-3 sm:grid-cols-2">
                                <div class="min-w-0">
                                    <label
                                        >Sản phẩm
                                        <select
                                            v-model="line.product_id"
                                            @change="
                                                line.packaging_id = linePack(
                                                    options,
                                                    line.product_id,
                                                    line.source,
                                                )
                                            "
                                        >
                                            <option :value="null">
                                                {{
                                                    line.source.variant &&
                                                    line.source.product
                                                        ? 'Chọn mã cho ' +
                                                          line.source.product
                                                        : 'Chọn sản phẩm'
                                                }}
                                            </option>
                                            <option
                                                v-for="p in options.products"
                                                :key="p.id"
                                                :value="p.id"
                                            >
                                                {{ p.name }} · {{ p.base_unit }}
                                            </option>
                                        </select>
                                    </label>
                                    <button
                                        v-if="
                                            options.tools.includes(
                                                'product_create',
                                            )
                                        "
                                        type="button"
                                        class="add"
                                        @click="
                                            beginExtra(line, 'product_create')
                                        "
                                    >
                                        + Thêm sản phẩm
                                    </button>
                                </div>
                                <div class="min-w-0">
                                    <label
                                        >Nhà cung cấp
                                        <select v-model="line.supplier_id">
                                            <option :value="null">
                                                Chọn nhà cung cấp
                                            </option>
                                            <option
                                                v-for="s in options.suppliers"
                                                :key="s.id"
                                                :value="s.id"
                                            >
                                                {{ s.code }} · {{ s.name }}
                                            </option>
                                        </select>
                                    </label>
                                    <button
                                        v-if="
                                            line.supplier_id &&
                                            matchingSuppliers(line).length
                                        "
                                        type="button"
                                        class="add block text-left"
                                        @click="repeatSupplier(line)"
                                    >
                                        Áp dụng cho
                                        {{ matchingSuppliers(line).length }}
                                        dòng khác ghi “{{
                                            line.source.supplier
                                        }}”
                                    </button>
                                    <button
                                        v-if="
                                            options.tools.includes(
                                                'supplier_create',
                                            )
                                        "
                                        type="button"
                                        class="add"
                                        @click="
                                            beginExtra(line, 'supplier_create')
                                        "
                                    >
                                        + Thêm nhà cung cấp
                                    </button>
                                </div>
                                <label
                                    >Quy cách
                                    <select
                                        v-model="line.packaging_id"
                                        :disabled="!line.product_id"
                                    >
                                        <option :value="null">
                                            Chọn quy cách
                                        </option>
                                        <option
                                            v-for="k in packs(line)"
                                            :key="k.id"
                                            :value="k.id"
                                        >
                                            {{ k.label }} ·
                                            {{
                                                qty(
                                                    Number(k.base_qty),
                                                    options.products.find(
                                                        (p) =>
                                                            p.id ===
                                                            line.product_id,
                                                    )?.base_unit,
                                                )
                                            }}
                                        </option>
                                    </select>
                                </label>
                                <label
                                    >Số lượng<input
                                        v-model="line.expected_qty"
                                        type="number"
                                        step="0.001"
                                        min="0.001"
                                        inputmode="decimal"
                                        placeholder="Nhập số lượng"
                                /></label>
                            </div>
                            <details
                                :open="
                                    !!(
                                        line.source.unclear?.includes(
                                            'price',
                                        ) ||
                                        line.source.default_sale_price ||
                                        line.source.cost_price ||
                                        line.source.bao_price ||
                                        line.source.note
                                    )
                                "
                            >
                                <summary
                                    class="cursor-pointer text-[13px] font-medium text-brand-strong"
                                >
                                    Giá và ghi chú dòng hàng
                                </summary>
                                <label
                                    v-if="needsPrice(line) || line.deferPrice"
                                    class="mt-2 items-center gap-2 text-amber-800"
                                >
                                    <input
                                        type="checkbox"
                                        v-model="line.deferPrice"
                                    />
                                    Chưa rõ giá, để mình bổ sung sau
                                </label>
                                <div class="mt-2 grid gap-3 sm:grid-cols-3">
                                    <label
                                        >Giá bán (đ)<input
                                            v-model="line.default_sale_price"
                                            :disabled="line.deferPrice"
                                            type="number"
                                            min="0"
                                    /></label>
                                    <label
                                        >Giá báo (đ)<input
                                            v-model="line.bao_price"
                                            :disabled="line.deferPrice"
                                            type="number"
                                            min="0"
                                    /></label>
                                    <label v-if="options.cost"
                                        >Giá vốn (đ)<input
                                            v-model="line.cost_price"
                                            :disabled="line.deferPrice"
                                            type="number"
                                            min="0"
                                    /></label>
                                    <label class="sm:col-span-3"
                                        >Ghi chú dòng<input
                                            v-model="line.note"
                                            maxlength="500"
                                    /></label>
                                </div>
                            </details>
                        </div>
                        <button
                            type="button"
                            class="crm-btn crm-btn-secondary"
                            :disabled="form.lines.length >= 200"
                            @click="form.lines.push(receiptLine(options))"
                        >
                            <IconPlus />Thêm dòng hàng
                        </button>
                    </template>
                    <template v-else-if="announce">
                        <label
                            >Tiêu đề<input v-model="form.title" maxlength="150"
                        /></label>
                        <label
                            >Nội dung thông báo<textarea
                                v-model="form.body"
                                rows="5"
                                maxlength="2000"
                            />
                        </label>
                        <p class="font-medium">
                            Người nhận · Nhân viên của
                            {{ form.stall_ids.length }} vựa
                        </p>
                        <p v-if="form.unmatched" class="text-amber-800">
                            Chưa xác định đủ vựa. Bạn chọn lại người nhận nhé.
                        </p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label
                                v-for="s in options.stalls"
                                :key="s.id"
                                class="flex cursor-pointer items-center gap-2 rounded-lg border border-border p-3"
                            >
                                <input
                                    type="checkbox"
                                    v-model="form.stall_ids"
                                    :value="s.id"
                                />{{ s.code }} · {{ s.name }}
                            </label>
                        </div>
                        <button
                            type="button"
                            class="add"
                            @click="
                                form.stall_ids =
                                    form.stall_ids.length ===
                                    options.stalls.length
                                        ? []
                                        : options.stalls.map((s) => s.id)
                            "
                        >
                            {{
                                form.stall_ids.length === options.stalls.length
                                    ? 'Bỏ chọn tất cả'
                                    : 'Chọn tất cả vựa được phép'
                            }}
                        </button>
                    </template>
                    <template v-else>
                        <label
                            >{{
                                product
                                    ? 'Tên sản phẩm'
                                    : customer
                                      ? 'Tên khách hàng'
                                      : 'Tên nhà cung cấp'
                            }}<input v-model="form.name" maxlength="120"
                        /></label>
                        <template v-if="product">
                            <button
                                v-if="
                                    marking &&
                                    form.name === raw.name &&
                                    (form.name + ' ' + marking).length <= 120
                                "
                                type="button"
                                class="text-left text-[13px] font-semibold text-brand-strong"
                                @click="form.name = form.name + ' ' + marking"
                            >
                                Thêm “{{ marking }}” vào tên sản phẩm
                            </button>
                            <div
                                v-if="canUseTemplate && templateProduct"
                                class="space-y-1 rounded-xl bg-brand-tint p-3"
                            >
                                <button
                                    class="text-left font-semibold text-brand-strong"
                                    type="button"
                                    @click="useTemplate"
                                >
                                    Dùng quy cách của {{ templateProduct.name }}
                                </button>
                                <p class="text-xs leading-relaxed text-ink-2">
                                    Chỉ dùng nếu cùng đơn vị gốc và hệ số quy
                                    đổi. Bạn vẫn có thể chỉnh lại trước khi lưu.
                                </p>
                            </div>
                            <label
                                >Đơn vị gốc<input
                                    v-model="form.base_unit"
                                    maxlength="20"
                                    placeholder="kg, bó, quả…"
                            /></label>
                            <p class="text-[13px] text-ink-3">
                                Hệ số là số đơn vị gốc trong một đơn vị bán.
                            </p>
                            <div
                                v-for="(pack, i) in form.packagings"
                                :key="i"
                                class="grid grid-cols-2 items-end gap-2 rounded-xl bg-subtle p-3 sm:grid-cols-[2fr_1fr_1fr_auto]"
                            >
                                <label class="min-w-0"
                                    >Tên quy cách<input
                                        v-model="pack.label"
                                        maxlength="60"
                                        placeholder="Thùng 20 kg"
                                /></label>
                                <label
                                    >Đơn vị bán<input
                                        v-model="pack.unit_name"
                                        maxlength="20"
                                        placeholder="thùng"
                                /></label>
                                <label
                                    >Hệ số<input
                                        v-model="pack.base_qty"
                                        type="number"
                                        min="0.001"
                                        step="0.001"
                                        inputmode="decimal"
                                /></label>
                                <button
                                    type="button"
                                    :disabled="form.packagings.length === 1"
                                    class="crm-btn crm-btn-secondary"
                                    aria-label="Bỏ quy cách"
                                    @click="form.packagings.splice(i, 1)"
                                >
                                    <IconTrash />
                                </button>
                            </div>
                            <button
                                type="button"
                                class="crm-btn crm-btn-secondary"
                                :disabled="form.packagings.length >= 30"
                                @click="
                                    form.packagings.push({
                                        label: '',
                                        unit_name: '',
                                        base_qty: '',
                                    })
                                "
                            >
                                <IconPlus />Thêm quy cách
                            </button>
                        </template>
                        <template v-else>
                            <label
                                >Điện thoại<input
                                    v-model="form.phone"
                                    type="tel"
                                    maxlength="30"
                            /></label>
                            <label v-if="!customer"
                                >Địa chỉ<input
                                    v-model="form.address"
                                    maxlength="255"
                            /></label>
                        </template>
                    </template>
                    <label v-if="!announce"
                        >Ghi chú<textarea
                            v-model="form.note"
                            rows="2"
                            maxlength="500"
                            placeholder="Không bắt buộc"
                        />
                    </label>
                </fieldset>
                <p v-else-if="busy" role="status">Đang lấy danh mục CRM…</p>
            </section>
            <footer
                class="shrink-0 space-y-3 border-t border-border bg-card px-4 py-3"
            >
                <p
                    v-if="error"
                    role="alert"
                    class="max-h-24 overflow-auto text-sm whitespace-pre-wrap text-red-700"
                >
                    {{ error }}
                </p>
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <button
                        class="crm-btn crm-btn-secondary"
                        type="button"
                        :disabled="busy"
                        @click="review ? back() : close()"
                    >
                        {{ review ? 'Sửa lại' : nested ? 'Hủy' : 'Để sau' }}
                    </button>
                    <p
                        v-if="
                            review &&
                            page.props.auth.features.mam_v2 &&
                            !page.props.auth.user?.is_owner
                        "
                        class="text-sm text-ink-3"
                    >
                        Đây là bản xem trước. Chỉ chủ CRM có thể soát và xác
                        nhận trong cuộc trò chuyện của mình.
                    </p>
                    <button
                        v-else-if="review"
                        class="crm-btn crm-btn-primary"
                        type="button"
                        :disabled="busy"
                        @click="confirm"
                    >
                        <IconCheck />{{
                            busy
                                ? 'Đang xử lý…'
                                : announce
                                  ? 'Xác nhận gửi'
                                  : receipt
                                    ? (review.draft_count ?? 1) > 1
                                        ? 'Xác nhận lưu ' +
                                          review.draft_count +
                                          ' phiếu nháp'
                                        : 'Xác nhận lưu nháp'
                                    : 'Xác nhận lưu'
                        }}
                    </button>
                    <button
                        v-else-if="form"
                        class="crm-btn crm-btn-primary"
                        type="button"
                        :disabled="busy"
                        @click="preview"
                    >
                        {{ busy ? 'Đang kiểm tra…' : 'Xem trước' }}
                        <IconArrow />
                    </button>
                    <button
                        v-else
                        class="crm-btn crm-btn-primary"
                        type="button"
                        :disabled="busy"
                        @click="show"
                    >
                        Thử lại
                    </button>
                </div>
            </footer>
        </div>
    </dialog>
    <AssistantDraft
        v-if="extra"
        :draft="extra.draft"
        :base-product="extra.line.source.base_product"
        :marking="extra.line.source.marking"
        nested
        @saved="linked"
        @cancel="extra = undefined"
    />
</template>
<style scoped>
.assistant-form label {
    display: block;
    min-width: 0;
    font-size: 13px;
    font-weight: 500;
}
.assistant-form label:has(input[type='checkbox']) {
    display: flex;
}
.assistant-form input:not([type='checkbox']),
.assistant-form select,
.assistant-form textarea {
    display: block;
    width: 100%;
    min-width: 0;
    margin-top: 5px;
    padding: 9px 10px;
    border: 1px solid var(--color-border);
    border-radius: 10px;
    background: var(--color-card);
    font-size: 14px;
    font-weight: 400;
}
.assistant-form :is(input, textarea, select):focus {
    outline: 2px solid var(--color-brand);
    outline-offset: 1px;
}
.assistant-form .add {
    margin-top: 5px;
    color: var(--color-brand-strong);
    font-size: 13px;
    font-weight: 600;
}
@media (max-width: 640px) {
    .assistant-form input:not([type='checkbox']),
    .assistant-form select,
    .assistant-form textarea {
        font-size: 16px;
    }
}
</style>
