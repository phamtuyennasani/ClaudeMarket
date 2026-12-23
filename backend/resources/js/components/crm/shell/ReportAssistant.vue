<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { usePreferredReducedMotion, useTimeout } from '@vueuse/core';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import type { SalesAnswer } from '@/components/crm/shell/ReportAnswer.vue';
import MamControlPanel from './MamControlPanel.vue';
import MamRating from './MamRating.vue';
import MamSchedules, { type ScheduleDraft } from './MamSchedules.vue';
import MamLibrary from './MamLibrary.vue';
import MamReportPanel, { type Presentation } from './MamReportPanel.vue';
import ReportAnswer from '@/components/crm/shell/ReportAnswer.vue';
import AnalysisAnswer, { type Analysis } from './AnalysisAnswer.vue';
import AssistantBusinessMemory, {
    type MemoryDraft,
    type MemoryReply,
    type SavedReport,
} from './AssistantBusinessMemory.vue';
import InvestigationAnswer, {
    type Investigation,
} from './InvestigationAnswer.vue';
import AssistantDraft from './AssistantDraft.vue';
import AssistantHistory, { type ReopenedThread } from './AssistantHistory.vue';
import { mamPage } from './mamPage';
import AssistantFace from './AssistantFace.vue';
import AssistantMemory from './AssistantMemory.vue';
import { activeReviews, assistantRequest, titles } from './assistantDraft';
import { fold } from '@/lib/format';
import AssistantOperation from './AssistantOperation.vue';
import type { Task } from './assistantOperation';
import type { Action, Draft } from './assistantDraft';
import type { ReceiptReply } from './receiptQuestions';
import {
    IconArrow,
    IconCoins,
    IconDown,
    IconEdit,
    IconImage,
    IconLayers,
    IconReceipt,
    IconX,
    IconPackage,
    IconPlus,
    IconSend,
    IconStore,
    IconClock,
    IconHistory,
    IconLock,
} from '@/lib/icons';
import { xsrfToken } from '@/lib/push';
import { readMamResponse } from './mamStream';

type Suggestion =
    | { kind: 'lookup' | 'operation'; key: string; label: string }
    | { kind: 'draft'; key: Action; label: string };
type Lookup = {
    kind: 'lookup';
    open: boolean;
    count?: number;
    total_groups?: number;
    as_of?: string;
    message?: string;
    scope?: string;
    resource: string;
    title: string;
    source: string;
    rows: [
        string,
        string,
        (string | null)?,
        ({
            target?: string;
            tools?: Record<string, string>;
            read?: string;
        } | null)?,
    ][];
};
type ReadResult = (Lookup | Analysis | ({ kind: 'report' } & SalesAnswer)) & {
    presentation?: Presentation;
};
type Turn = {
    rating?: string;
    at?: string;
    historyError?: boolean;
    schedule?: ScheduleDraft | null;
    references?: {
        title: string;
        heading: string;
        version: number;
        excerpt: string;
        internal: boolean;
    }[];
    question: string;
    activity?: 'reply' | 'search' | 'analyze';
    progress?: string;
    step?: number;
    applied?: string[];
    investigation?: Investigation;
    brief?: {
        text: string;
        notes: string[];
        next?: string | null;
        source: 'ai' | 'crm';
    };
    showFigures?: boolean;
    memory?: MemoryReply;
    results?: ReadResult[];
    message?: string;
    suggestion?: Suggestion;
    copyable?: boolean;
    copyStatus?: 'done' | 'manual';
    draft?: Draft;
    clarification?: ReceiptReply;
    paused?: boolean;
    operation?: { task: Task; title: string };
    picture?: string;
    file?: File;
    error?: string;
    needsPeriod?: boolean;
};
const page = usePage();
const controlPanel = ref<InstanceType<typeof MamControlPanel>>();
const schedules = ref<InstanceType<typeof MamSchedules>>();
const canSchedule = computed(
    () =>
        page.props.auth.features.mam_schedules &&
        page.props.auth.user?.is_owner,
);
const library = ref<InstanceType<typeof MamLibrary>>();
const historyOpen = ref(false);
const privateChat = ref(false);
const thread = ref<string>();
const hasHistory = computed(() => page.props.auth.features.mam_history);
const currentPage = computed(() =>
    page.props.auth.features.mam_v4
        ? mamPage(page.url, page.props.filters)
        : null,
);
const assistantName = computed(() => page.props.auth.features.assistant_name);
const configured = ref<boolean>();
const ready = computed(
    () => configured.value ?? page.props.auth.features.report_ai_ready,
);
const v21 = computed(() => page.props.auth.features.mam_v21);
const canRemember = computed(() => v21.value && page.props.auth.user?.is_owner);
const businessMemory = ref<InstanceType<typeof AssistantBusinessMemory>>();
const open = ref(false);
const loading = ref(false);
const trigger = ref<HTMLButtonElement>();
const input = ref<HTMLTextAreaElement>();
const history = ref<HTMLElement>();
const draft = ref('');
const tooLong = computed(() => Array.from(draft.value.trim()).length > 6000);
const turns = ref<Turn[]>([]);
const lastTurn = computed(() => turns.value.at(-1));
const replying = computed(() => {
    if (!receipt.value && !toolsOpen.value && !lastTurn.value?.paused)
        return lastTurn.value?.clarification;
});
const toolsOpen = ref(false);
const search = ref('');
const menu = ref<Record<string, string>>({});
const reads = ref<Record<string, string>>({});
const reading = ref('');
const lookupQuery = ref('');
const lookupPeriod = ref('');
const dated = ref<string[]>([]);
const visibleReads = computed(() =>
    Object.entries(reads.value).filter(([, title]) =>
        fold(title).includes(fold(search.value)),
    ),
);
async function lookup(
    resource: string,
    query?: string,
    period?: string,
    title?: string,
) {
    if (loading.value) return;
    loading.value = true;
    context = null;
    toolsOpen.value = false;
    const turn = ref<Turn>({
        activity: 'search',
        question:
            (title ?? reads.value[resource] ?? 'Tra cứu CRM') +
            (query ? ' · ' + query : ''),
    });
    turns.value.push(turn.value);
    void showLatest();
    try {
        const result = await assistantRequest<Lookup & { context?: string }>(
            'lookup',
            { resource, query, period },
        );
        if (lastTurn.value !== turn.value) return;
        context = result.context ?? null;
        turn.value.results = [result];
    } catch (e) {
        turn.value.error =
            e instanceof Error ? e.message : 'Chưa tra được dữ liệu.';
    } finally {
        loading.value = false;
        void showLatest();
    }
}
function chooseRead(key: string) {
    reading.value = key;
    lookupQuery.value = '';
    lookupPeriod.value = '';
    if (
        !dated.value.includes(key) &&
        [
            'tasks',
            'shifts_open',
            'shifts_due',
            'shifts_pending',
            'receipts_overdue',
            'receipts_waiting',
            'receipts_short',
            'receipts_over',
            'receipts_missing_cost',
            'settings',
            'account',
            'devices',
        ].includes(key)
    )
        void lookup(key);
}
const menuError = ref('');
const visibleTools = computed(() =>
    Object.entries(menu.value).filter(([, title]) =>
        fold(title).includes(fold(search.value)),
    ),
);
watch(toolsOpen, async (show) => {
    search.value = '';
    reading.value = '';
    if (!show) return;
    menuError.value = '';
    try {
        const data = await assistantRequest<{
            operations: Record<string, string>;
            reads: Record<string, string>;
            dated: string[];
        }>('menu');
        menu.value = data.operations;
        reads.value = data.reads;
        dated.value = data.dated;
    } catch (e) {
        menuError.value =
            e instanceof Error ? e.message : 'Chưa tải được danh sách.';
    }
});
function run(operation: string, target?: string, label?: string) {
    toolsOpen.value = false;
    receipt.value = false;
    const title =
        label ??
        menu.value[operation] ??
        (
            {
                receipt_send: 'Gửi phiếu nháp cho vựa',
                receipt_receive: 'Nhận hàng thay vựa',
                receipt_short: 'Xác nhận nhận thiếu',
                receipt_prices: 'Nhập giá trên phiếu',
                receipt_complete: 'Hoàn tất phiếu nhập',
                ai_settings: 'Cấu hình AI',
            } as Record<string, string>
        )[operation] ??
        'Thao tác CRM';
    turns.value.push({
        question: title,
        operation: { title, task: { operation, target } },
    });
    void showLatest();
}
function saved(operation: string) {
    if (['ai_settings', 'ai_disconnect'].includes(operation)) {
        configured.value = operation === 'ai_settings';
        context = null;
    }
    void showLatest();
}
const receipt = ref(false);
const photo = ref<File>();
const preview = ref('');
const upload = ref<HTMLInputElement>();
const uploadError = ref('');
const actions = computed(() => {
    const can = page.props.auth.can;
    return (Object.keys(titles) as Action[]).filter(
        (key) =>
            ({
                product_create: can?.cat_products,
                supplier_create: can?.cat_suppliers,
                customer_create: can?.customers,
                receipt_create: can?.receipts,
                announcement_send: can?.notifications,
            })[key] === 2,
    );
});
const canReceive = computed(() => actions.value.includes('receipt_create'));
let context: string | null = null;
let pending: AbortController | undefined;

const examples = computed(() => {
    const can = page.props.auth.can;
    const tasks = can?.receipts || can?.shifts;
    const reason = 'Vì sao doanh thu 7 ngày qua thay đổi?';
    const top = 'Hàng nào bán chạy nhất tuần này?';
    const revenue = 'Doanh thu từng vựa hôm nay thế nào?';
    const analysis = can?.stock
        ? 'So sánh lượng bán 7 ngày qua với 7 ngày trước và tính tồn kho đủ bán bao lâu cho từng sản phẩm'
        : 'So sánh doanh thu từng vựa 7 ngày qua với 7 ngày trước';
    return [
        ...(v21.value
            ? [
                  {
                      icon: IconStore,
                      text: reason,
                      start: () => send(reason, 'analyze'),
                  },
              ]
            : []),
        ...(tasks
            ? [
                  {
                      icon: IconClock,
                      text: 'Xem việc cần xử lý',
                      start: () =>
                          lookup(
                              'tasks',
                              undefined,
                              undefined,
                              'Việc cần xử lý',
                          ),
                  },
              ]
            : []),
        ...(page.props.auth.features.mam_v2
            ? [
                  {
                      icon: IconLayers,
                      text: can?.stock
                          ? 'Tồn kho còn đủ bán mấy ngày?'
                          : 'So sánh doanh thu hai kỳ theo vựa',
                      start: () => send(analysis, 'search'),
                  },
              ]
            : []),
        { icon: IconPackage, text: top, start: () => send(top, 'search') },
        ...(canReceive.value
            ? [
                  {
                      icon: IconReceipt,
                      text: 'Lập phiếu từ ảnh hoặc tin nhắn',
                      start: () => choose('receipt_create'),
                  },
              ]
            : []),
        ...(can?.customers
            ? [
                  {
                      icon: IconCoins,
                      text: 'Xem sổ công nợ khách',
                      start: () =>
                          lookup(
                              'customer_ledger',
                              undefined,
                              undefined,
                              'Sổ công nợ khách',
                          ),
                  },
              ]
            : []),
        {
            icon: IconStore,
            text: revenue,
            start: () => send(revenue, 'search'),
        },
    ].slice(0, v21.value ? 6 : page.props.auth.features.mam_v2 ? 5 : 4);
});

function startSuggestion(item: Suggestion) {
    if (loading.value) return;
    if (item.kind === 'draft') {
        if (actions.value.includes(item.key)) choose(item.key);
    } else if (item.kind === 'operation') {
        run(item.key, undefined, item.label);
    } else {
        void lookup(item.key, undefined, undefined, item.label);
    }
}

// Chỉ nhấn mạnh cụm ngắn. Vue thoát ký tự của mọi đoạn, kể cả HTML do AI trả về.
function briefParts(text: string) {
    return text.split(
        /(-?\d+(?:\.\d{3})*(?:,\d+)?(?:%| (?:đơn|ngày|đ|kg|bó|thùng|bịch|kết)(?!\p{L})))/gu,
    );
}

function messageParts(text: string, copyable?: boolean) {
    return copyable ? [text] : text.split(/\*\*([^*\n]{1,100})\*\*/g);
}

async function copyMessage(turn: Turn) {
    if (!turn.copyable || !turn.message) return;
    try {
        await navigator.clipboard.writeText(turn.message);
        turn.copyStatus = 'done';
    } catch {
        turn.copyStatus = 'manual';
    }
}

const periods = [
    'Hôm nay',
    'Tuần này',
    'Tuần trước',
    'Tháng này',
    '7 ngày qua',
];
const followUps = computed(() => {
    const last = turns.value.at(-1);
    if (last?.needsPeriod) return periods;
    const answer = last?.results?.findLast(
        (result) => result.kind !== 'lookup',
    );
    if (answer?.kind === 'analysis') {
        const prompts = [];
        if (answer.can_restock)
            prompts.push(
                'Soạn phiếu nhập đủ bán ' +
                    (answer.target_days ?? answer.suggested_days ?? 5) +
                    ' ngày',
            );
        if (
            v21.value &&
            !last?.investigation &&
            !answer.conditions.length &&
            [
                'revenue',
                'profit',
                'orders_count',
                'net_profit',
                'new_debt',
            ].includes(answer.columns[0].key)
        )
            prompts.push('Vì sao chỉ số này thay đổi?');
        if (answer.rows.length > 5) prompts.push('Chỉ lấy 5 kết quả đầu');
        if (
            !answer.compare_from &&
            !['stock_qty', 'debt_balance', 'days_left', 'reorder_qty'].includes(
                answer.columns[0].key,
            )
        )
            prompts.push('So với kỳ liền trước thì sao?');
        return prompts;
    }
    if (answer?.kind !== 'report') return [];
    const { filters, sections } = answer;
    const snapshot = ['debt', 'stock'].includes(filters.group);
    if (filters.group === 'debt' && filters.customer) {
        return (answer.summary.debt_balance ?? 0) > 0
            ? ['Soạn lời nhắc thanh toán nhẹ nhàng để mình sao chép sang Zalo']
            : [];
    }
    const prompts = snapshot ? [] : ['Còn tuần trước?'];
    if (snapshot && sections.some((section) => section.count > 5))
        prompts.push('Chỉ lấy 5 kết quả đầu');
    if (filters.group === 'product') {
        if (filters.metric !== 'orders_count') prompts.unshift('Theo số đơn');
        if (filters.metric !== 'revenue')
            prompts.unshift('Tính theo doanh thu');
        if (filters.metric !== 'base_qty') prompts.unshift('Theo lượng bán');
        if (
            (page.props.auth.can?.stock ?? 0) > 0 &&
            sections.some((part) => part.rows.length)
        ) {
            prompts.push('Mặt hàng đầu bảng còn bao nhiêu trong kho?');
        }
    } else if (filters.group === 'summary') prompts.push('Theo từng ngày');
    else if (!snapshot) prompts.push('Còn 7 ngày qua?');
    if (v21.value && !snapshot) prompts.unshift('Vì sao chỉ số này thay đổi?');
    if (filters.stall_id) prompts.push('Tất cả vựa');
    else {
        const stall = page.props.auth.stalls?.[0];
        if (stall) prompts.push('Còn vựa ' + stall.code + '?');
    }
    const suggested = last?.brief?.next;
    return suggested
        ? [suggested, ...prompts.filter((p) => p !== suggested)]
        : prompts;
});

const reducedMotion = usePreferredReducedMotion();
const {
    isPending: smiling,
    start: smile,
    stop: rest,
} = useTimeout(1080, {
    controls: true,
    immediate: false,
});
const mood = computed(() => {
    if (reducedMotion.value === 'reduce') return;
    if (loading.value) return 'thinking';
    if (smiling.value) return open.value ? 'happy' : 'wink';
    if (open.value && (draft.value.trim() || preview.value)) return 'listening';
    return 'idle';
});

watch(loading, (busy) => {
    const turn = lastTurn.value;
    if (busy) rest();
    else if (turn && !turn.error && !turn.clarification) smile();
});

function greet(event: PointerEvent | FocusEvent) {
    if (loading.value || reducedMotion.value === 'reduce') return;
    if (
        'pointerType' in event
            ? event.pointerType === 'mouse'
            : trigger.value?.matches(':focus-visible')
    )
        smile();
}

async function toggle() {
    open.value = !open.value;
    if (open.value && !loading.value) smile();
    else rest();
    await nextTick();
    if (open.value) input.value?.focus({ preventScroll: true });
    else trigger.value?.focus({ preventScroll: true });
}

watch(
    () => page.url,
    async (url) => {
        const key = new URL(url, 'https://crm.invalid').searchParams.get(
            'mam_schedule',
        );
        if (
            !key ||
            !/^\d+$/.test(key) ||
            !page.props.auth.features.mam_schedules
        )
            return;
        await nextTick();
        open.value = true;
        await nextTick();
        void schedules.value?.open(null, Number(key));
    },
    { immediate: true },
);

function continueHistory(saved: ReopenedThread) {
    reset();
    thread.value = saved.thread;
    context = saved.context;
    turns.value = saved.turns;
    void showLatest();
    void nextTick(() => input.value?.focus());
}

function newPrivateChat() {
    const typed = !historyOpen.value ? draft.value : '';
    reset();
    draft.value = typed;
    privateChat.value = true;
    void nextTick(() => input.value?.focus());
}

function reset() {
    activeReviews.clear();
    historyOpen.value = false;
    privateChat.value = false;
    thread.value = undefined;
    pending?.abort();
    clearPhoto();
    for (const turn of turns.value)
        if (turn.picture) URL.revokeObjectURL(turn.picture);
    receipt.value = false;
    toolsOpen.value = false;
    loading.value = false;
    context = null;
    draft.value = '';
    turns.value = [];
    input.value?.focus();
}

function edit(turn: Turn) {
    const last = turns.value.at(-1);
    if (last) last.needsPeriod = false;
    draft.value = turn.question;
    if (turn.file) attach(turn.file);
    input.value?.focus();
}

function clearPhoto() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = '';
    photo.value = undefined;
    uploadError.value = '';
}
function attach(file?: File) {
    if (!canReceive.value || !file || loading.value) return;
    clearPhoto();
    if (
        !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) ||
        file.size > 8 * 1024 * 1024
    ) {
        uploadError.value = 'Chọn ảnh JPG, PNG hoặc WebP tối đa 8 MB nhé.';
        return;
    }
    toolsOpen.value = false;
    receipt.value = true;
    photo.value = file;
    preview.value = URL.createObjectURL(file);
    input.value?.focus();
}
function choosePhoto() {
    attach(upload.value?.files?.[0]);
    if (upload.value) upload.value.value = '';
}
function paste(e: ClipboardEvent) {
    const file = e.clipboardData?.files?.[0];
    if (
        file &&
        canReceive.value &&
        !(e.target as HTMLElement)?.closest('dialog')
    ) {
        e.preventDefault();
        attach(file);
    }
}
function choose(tool: Action) {
    toolsOpen.value = false;
    if (tool === 'receipt_create' && ready.value) {
        receipt.value = true;
        input.value?.focus();
        return;
    }
    turns.value.push({ question: titles[tool], draft: { tool, fields: {} } });
    void showLatest();
}

async function showLatest() {
    await nextTick();
    const list = history.value;
    const last = list?.lastElementChild;
    if (list && last instanceof HTMLElement)
        list.scrollTop = lastTurn.value?.draft
            ? list.scrollHeight
            : last.offsetTop - 12;
}

const canSaveReport = computed(() => {
    const result = lastTurn.value?.results?.findLast(
        (r) => r.kind !== 'lookup',
    );
    return (
        canRemember.value &&
        (result?.kind === 'analysis' ||
            (result?.kind === 'report' &&
                !['stock', 'debt'].includes(result.filters.group)))
    );
});
function saveReport() {
    if (canSaveReport.value && context)
        showMemory({
            key: 'report',
            name: '',
            value: '',
            revision: 0,
            id: null,
            remove: false,
            context,
        });
}
let proposedTurn: Turn | undefined;
function showMemory(data?: MemoryDraft, turn?: Turn) {
    if (loading.value || !canRemember.value) return;
    proposedTurn = turn;
    businessMemory.value?.open(context, data);
}
function savedReport(result: SavedReport) {
    context = result.context;
    toolsOpen.value = false;
    turns.value.push({ question: result.applied[0], results: [result] });
    void showLatest();
}
function memorySaved(message: string) {
    if (proposedTurn?.memory?.draft) {
        proposedTurn.memory = undefined;
        proposedTurn.message = message;
        if (proposedTurn === lastTurn.value) void showLatest();
        proposedTurn = undefined;
    }
}
function goToResult(turn: number, index: number) {
    const result = history.value?.querySelector<HTMLElement>(
        '#mam-result-' + turn + '-' + index,
    );
    if (!result || !history.value) return;
    history.value.scrollTop = result.offsetTop - 12;
    result.focus({ preventScroll: true });
}

function clarify(turn: Turn, reply?: ReceiptReply) {
    turn.clarification = reply;
    if (turn === lastTurn.value) void showLatest();
}

async function send(value: string, activity: Turn['activity'] = 'reply') {
    const question =
        value.trim() || (photo.value ? 'Lập phiếu nhập từ ảnh này.' : '');
    if (
        !ready.value ||
        !question ||
        loading.value ||
        Array.from(question).length > 6000
    )
        return;
    const reply = replying.value;
    if (reply) {
        loading.value = true;
        const turn = lastTurn.value;
        draft.value = '';
        try {
            await reply.respond(question);
        } finally {
            if (lastTurn.value === turn) {
                loading.value = false;
                void showLatest();
            }
        }
        return;
    }
    const request = new AbortController();
    pending = request;
    loading.value = true;
    draft.value = '';
    const turn = ref<Turn>({
        question,
        activity,
        picture: preview.value,
        file: photo.value,
    });
    const form = new FormData();
    form.append('question', question);
    if (context && !receipt.value) form.append('context', context);
    if (receipt.value) form.append('intent', 'receipt_create');
    if (photo.value) form.append('image', photo.value);
    const keepHistory =
        hasHistory.value &&
        !privateChat.value &&
        !photo.value &&
        !receipt.value;
    if (keepHistory && thread.value) form.append('thread', thread.value);
    if (currentPage.value && !photo.value && !receipt.value) {
        for (const [key, val] of Object.entries(currentPage.value.fields))
            form.append('page[' + key + ']', val);
    }
    preview.value = '';
    photo.value = undefined;
    receipt.value = false;
    uploadError.value = '';
    toolsOpen.value = false;
    turns.value.push(turn.value);
    void showLatest();
    try {
        const incoming = await fetch('/reports/ask', {
            method: 'POST',
            credentials: 'same-origin',
            signal: request.signal,
            headers: {
                'X-XSRF-TOKEN': xsrfToken(),
                'X-Mam-Stream': '1',
                'X-Mam-History': keepHistory ? '1' : '0',
                'X-Mam-Brief': page.props.auth.features.mam_brief ? '1' : '0',
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: form,
        });
        const response = await readMamResponse(incoming, (label, step) => {
            if (request.signal.aborted) return;
            turn.value.progress = label;
            turn.value.step = step;
        });
        if (request.signal.aborted) return;
        const data = response.headers
            .get('Content-Type')
            ?.includes('application/json')
            ? await response.json()
            : null;
        if (request.signal.aborted) return;
        if (response.ok && data?.thread) thread.value = data.thread;
        if (data?.rating_ticket) turn.value.rating = data.rating_ticket;
        if (data?.history_error) turn.value.historyError = true;
        if (response.ok && data?.applied?.length)
            turn.value.applied = data.applied;
        if (
            response.ok &&
            canSchedule.value &&
            data?.kind === 'schedule' &&
            data.context
        ) {
            context = data.context;
            turn.value.schedule = data.draft;
            turn.value.message = data.message;
            await nextTick();
            void schedules.value?.open(data.draft);
        } else if (
            response.ok &&
            canRemember.value &&
            data?.kind === 'memory' &&
            data.context
        ) {
            context = data.context;
            turn.value.memory = { items: data.items, draft: data.draft };
        } else if (
            response.ok &&
            data?.kind === 'draft' &&
            data.context &&
            actions.value.includes(data.tool)
        ) {
            context = data.context;
            turn.value.draft = { tool: data.tool, fields: data.fields };
        } else if (
            response.ok &&
            data?.kind === 'operation' &&
            data.context &&
            data.task?.operation
        ) {
            context = data.context;
            turn.value.operation = { title: data.title, task: data.task };
        } else if (
            response.ok &&
            data?.context &&
            ['lookup', 'report', 'analysis', 'batch'].includes(data.kind)
        ) {
            context = data.context;
            turn.value.investigation = data.investigation;
            if (data.brief?.text) {
                turn.value.brief = data.brief;
                turn.value.message = data.brief.text;
                turn.value.copyable = true;
                turn.value.showFigures =
                    data.brief.source === 'crm' ||
                    data.kind === 'lookup' ||
                    !!data.investigation?.missing.length ||
                    data.investigation?.stop === 'limit';
            }
            turn.value.results = data.kind === 'batch' ? data.results : [data];
        } else if (
            response.ok &&
            data?.kind === 'chat' &&
            data.message &&
            data.context
        ) {
            context = data.context;
            turn.value.message = data.message;
            turn.value.references = data.references;
            turn.value.suggestion = data.suggestion;
            turn.value.copyable = data.copyable;
            turn.value.needsPeriod = data.needs_period;
        } else if (response.status === 422) {
            turn.value.error =
                data?.errors?.image?.[0] ??
                data?.errors?.question?.[0] ??
                data?.errors?.context?.[0] ??
                data?.errors?.base_url?.[0] ??
                'Hãy kiểm tra lại câu hỏi.';
        } else if (response.status === 413) {
            turn.value.error =
                'Ảnh vượt giới hạn tải lên của máy chủ. Bạn chọn ảnh nhỏ hơn nhé.';
        } else if ([502, 503].includes(response.status)) {
            turn.value.error = data?.message ?? 'Chưa kết nối được dịch vụ AI.';
        } else if (
            response.status === 401 ||
            response.status === 419 ||
            response.redirected
        ) {
            turn.value.error =
                'Phiên đã hết hạn. Hãy tải lại trang và đăng nhập.';
        } else if (response.status === 403 || response.status === 404) {
            turn.value.error = 'Tài khoản này chưa được dùng trợ lý AI.';
        } else if (response.status === 429) {
            turn.value.error =
                'Mình đang nhận nhiều yêu cầu. Bạn thử lại sau một phút nhé.';
        } else {
            turn.value.error =
                'Mình chưa nhận được phản hồi. Bạn thử gửi lại nhé.';
        }
    } catch {
        if (!request.signal.aborted)
            turn.value.error =
                'Mình chưa kết nối được CRM. Bạn kiểm tra mạng rồi thử lại nhé.';
    } finally {
        if (!request.signal.aborted) {
            loading.value = false;
            void showLatest();
        }
    }
}

function enter(event: KeyboardEvent) {
    if (event.isComposing || event.shiftKey) return;
    event.preventDefault();
    void send(draft.value);
}

watch(ready, reset);
onBeforeUnmount(() => {
    pending?.abort();
    clearPhoto();
    for (const turn of turns.value)
        if (turn.picture) URL.revokeObjectURL(turn.picture);
});
</script>

<template>
    <Teleport to="body">
        <button
            v-show="!open"
            ref="trigger"
            type="button"
            class="assistant-green fixed right-4 bottom-5 z-30 grid size-14 place-items-center rounded-full border-2 border-white shadow-[0_6px_22px_rgba(16,93,64,.27)] transition-transform duration-200 focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 motion-safe:hover:scale-105 motion-safe:active:scale-95 sm:right-6 sm:bottom-6 sm:size-[60px] print:hidden"
            aria-label="Mở trợ lý AI"
            :title="'Trò chuyện với ' + assistantName"
            aria-controls="report-assistant"
            :aria-expanded="open"
            @pointerenter="greet"
            @focus="greet"
            @click="toggle"
        >
            <AssistantFace :mood="open ? undefined : mood" />
        </button>
        <section
            v-show="open"
            id="report-assistant"
            role="dialog"
            aria-label="Trợ lý AI"
            class="crm-pop fixed right-2 bottom-2 z-40 flex h-[min(652px,calc(100dvh-16px))] w-[min(412px,calc(100vw-16px))] origin-bottom-right flex-col overflow-hidden rounded-[22px] border border-border bg-canvas text-sm text-ink shadow-[0_16px_64px_rgba(9,45,33,0.24)] sm:right-6 sm:bottom-6 sm:max-h-[calc(100dvh-48px)] print:hidden"
            @keydown.esc.stop="historyOpen ? (historyOpen = false) : toggle()"
            @drop.prevent="attach($event.dataTransfer?.files?.[0])"
            @dragover.prevent
            @paste="paste"
        >
            <header
                class="assistant-green flex shrink-0 items-center gap-2.5 px-4 py-3.5 text-white"
            >
                <AssistantFace :mood="open ? mood : undefined" />
                <div class="grow">
                    <h2 class="text-base font-semibold">
                        {{ assistantName
                        }}{{
                            page.props.auth.features.mam_v4
                                ? ' 5.0'
                                : page.props.auth.features.mam_v3
                                  ? ' 3.0'
                                  : ''
                        }}
                    </h2>
                    <p class="text-xs text-emerald-50">
                        {{
                            ready
                                ? privateChat
                                    ? 'Chat riêng tư · Không lưu'
                                    : 'Trợ lý AI · Nông Sản Số'
                                : 'Chưa kết nối AI'
                        }}
                    </p>
                </div>
                <button
                    v-if="hasHistory"
                    type="button"
                    class="grid size-9 place-items-center rounded-full hover:bg-white/15 disabled:opacity-50"
                    :class="{ 'bg-white/15': historyOpen }"
                    title="Lịch sử trò chuyện"
                    :aria-expanded="historyOpen"
                    aria-label="Lịch sử trò chuyện"
                    :disabled="loading"
                    @click="historyOpen = !historyOpen"
                >
                    <IconHistory class="size-5" />
                </button>
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-full hover:bg-white/15"
                    title="Bắt đầu cuộc trò chuyện mới"
                    aria-label="Bắt đầu lại"
                    @click="reset"
                >
                    <IconPlus class="size-5" />
                </button>
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-full hover:bg-white/15"
                    title="Thu nhỏ"
                    aria-label="Thu nhỏ"
                    @click="toggle"
                >
                    <IconDown class="size-5" />
                </button>
            </header>
            <AssistantHistory
                v-if="historyOpen"
                :active="thread"
                :unsaved="
                    !!(
                        draft.trim() ||
                        photo ||
                        lastTurn?.operation ||
                        lastTurn?.draft ||
                        lastTurn?.memory?.draft ||
                        receipt
                    )
                "
                @close="historyOpen = false"
                @resume="continueHistory"
                @private-chat="newPrivateChat"
            />
            <div
                v-show="!historyOpen"
                ref="history"
                role="log"
                aria-label="Cuộc trò chuyện"
                aria-live="polite"
                class="relative min-h-0 grow space-y-5 overflow-y-auto overscroll-contain p-4"
            >
                <div
                    v-if="!ready && !turns.length"
                    class="mt-2 space-y-3 rounded-2xl border border-border bg-card p-5"
                >
                    <h3 class="text-base font-semibold">
                        Kết nối {{ assistantName }} với AI
                    </h3>
                    <p
                        v-if="page.props.auth.user?.is_owner"
                        class="leading-relaxed text-ink-3"
                    >
                        Bạn nhập Base URL, API key và model trong Cài đặt để
                        mình có thể trò chuyện và tra cứu dữ liệu CRM nhé.
                    </p>
                    <p v-else>
                        Chủ CRM cần cấu hình dịch vụ AI để bắt đầu tra cứu.
                    </p>
                    <button
                        v-if="page.props.auth.user?.is_owner"
                        type="button"
                        class="crm-btn crm-btn-primary"
                        @click="run('ai_settings')"
                    >
                        Cấu hình AI <IconArrow />
                    </button>
                </div>
                <div v-else-if="turns.length === 0" class="space-y-3 pt-2">
                    <div class="mb-5 px-1">
                        <h3 class="mb-1.5 text-lg font-semibold tracking-tight">
                            Chào bạn, mình là {{ assistantName }}!
                        </h3>
                        <p class="leading-relaxed text-ink-3">
                            Bạn muốn làm gì hôm nay?
                            <template
                                v-if="
                                    actions.length &&
                                    !page.props.auth.user?.is_owner
                                "
                                >Bạn có thể soạn và xem trước. Chỉ chủ CRM được
                                xác nhận thay đổi trong chat.</template
                            >
                            <template v-else-if="actions.length"
                                >Mình chỉ lưu hoặc gửi sau khi bạn xem lại và
                                xác nhận.</template
                            >
                        </p>
                    </div>
                    <button
                        v-if="
                            currentPage &&
                            !currentPage.fields.unsupported &&
                            (currentPage.fields.id ||
                                Object.keys(currentPage.fields).length > 1)
                        "
                        type="button"
                        class="flex w-full items-center gap-3 rounded-2xl border border-brand-line bg-brand-tint p-3 text-left text-[13px] leading-snug hover:bg-brand-soft"
                        :disabled="loading || receipt || !!draft.trim()"
                        @click="send(currentPage.prompt, 'search')"
                    >
                        <span class="grow"
                            ><span
                                class="mb-1 block text-xs font-semibold text-brand-strong"
                                >{{ currentPage.label }}</span
                            >{{ currentPage.prompt }}</span
                        >
                        <IconArrow class="text-brand-strong" />
                    </button>
                    <button
                        v-for="item in examples"
                        :key="item.text"
                        type="button"
                        class="group flex min-h-15 w-full items-center gap-3 rounded-2xl border border-border bg-card px-3 py-2.5 text-left font-medium shadow-xs transition-colors hover:border-brand-line disabled:opacity-60"
                        :disabled="loading || receipt || !!draft.trim()"
                        @click="item.start()"
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-xl bg-brand-soft text-brand-strong"
                        >
                            <component :is="item.icon" class="size-[18px]" />
                        </span>
                        <span class="grow">{{ item.text }}</span>
                        <IconArrow
                            class="text-ink-3 group-hover:text-brand-strong"
                        />
                    </button>
                </div>
                <div v-for="(turn, i) in turns" :key="i" class="space-y-3">
                    <p
                        v-if="turn.at"
                        class="text-center text-xs text-ink-3 tabular-nums"
                    >
                        Lịch sử · {{ turn.at }}
                    </p>
                    <a
                        v-if="turn.picture"
                        class="ml-auto block w-fit"
                        :href="turn.picture"
                        target="_blank"
                        rel="noopener"
                        ><img
                            class="max-h-32 max-w-44 rounded-xl object-contain"
                            :src="turn.picture"
                            alt="Ảnh lập phiếu"
                    /></a>
                    <p
                        class="ml-auto w-fit max-w-[90%] rounded-2xl rounded-br-sm bg-brand px-3.5 py-2.5 leading-relaxed wrap-anywhere whitespace-pre-wrap text-white"
                    >
                        {{ turn.question }}
                    </p>
                    <p
                        v-if="turn.historyError"
                        role="status"
                        class="text-xs text-ink-3"
                    >
                        Mình chưa lưu được lượt này vào lịch sử.
                    </p>
                    <p
                        v-if="turn.applied?.length"
                        class="rounded-lg bg-brand-soft px-3 py-2 text-xs leading-relaxed wrap-anywhere text-brand-strong"
                    >
                        Mầm đã áp dụng · {{ turn.applied.join(' · ') }}
                    </p>
                    <div v-if="turn.memory" class="flex items-start gap-2">
                        <AssistantFace avatar />
                        <div
                            class="min-w-0 grow space-y-2.5 rounded-2xl rounded-tl-sm border border-border bg-card p-3.5 leading-relaxed wrap-anywhere"
                        >
                            <template v-if="turn.memory.draft">
                                <p>
                                    {{
                                        turn.memory.draft.remove
                                            ? 'Bạn xem lại mục cần quên trước khi xác nhận nhé.'
                                            : 'Mình đã soạn xong. Bạn xem lại trước khi cho mình ghi nhớ nhé.'
                                    }}
                                </p>
                                <button
                                    type="button"
                                    class="rounded-lg bg-brand px-3 py-2 text-[13px] font-medium text-white hover:bg-brand-hover disabled:opacity-50"
                                    :disabled="loading"
                                    @click="showMemory(turn.memory.draft, turn)"
                                >
                                    Xem đề xuất
                                </button>
                            </template>
                            <template v-else>
                                <strong class="font-semibold"
                                    >Trí nhớ nghiệp vụ</strong
                                >
                                <p v-if="!turn.memory.items?.length">
                                    Mình chưa thấy mục nào phù hợp.
                                </p>
                                <p
                                    v-for="item in turn.memory.items?.slice(
                                        0,
                                        5,
                                    )"
                                    :key="item.id"
                                    class="border-t border-border pt-2 text-[13px] whitespace-pre-wrap"
                                >
                                    {{ item.description }}
                                </p>
                                <button
                                    type="button"
                                    class="py-1 font-medium text-brand-strong"
                                    :disabled="loading"
                                    @click="showMemory()"
                                >
                                    Quản lý trí nhớ
                                </button>
                            </template>
                        </div>
                    </div>
                    <AssistantDraft
                        v-else-if="turn.draft"
                        :draft="turn.draft"
                        :active="
                            i === turns.length - 1 &&
                            !receipt &&
                            !toolsOpen &&
                            !turn.paused
                        "
                        :original="turn.question"
                        :photo="turn.picture"
                        @clarify="clarify(turn, $event)"
                        @saved="showLatest"
                        @run="run"
                    />
                    <AssistantOperation
                        v-else-if="turn.operation"
                        :task="turn.operation.task"
                        :title="turn.operation.title"
                        @run="run"
                        @saved="saved(turn.operation.task.operation)"
                    />
                    <template v-else-if="turn.results">
                        <div v-if="turn.brief" class="flex items-start gap-2">
                            <AssistantFace avatar />
                            <div
                                class="min-w-0 grow rounded-2xl rounded-tl-sm border border-border bg-card px-3.5 pt-3 pb-1.5"
                            >
                                <p
                                    class="leading-relaxed wrap-anywhere whitespace-pre-wrap"
                                >
                                    <template
                                        v-for="(part, n) in briefParts(
                                            turn.brief.text,
                                        )"
                                        :key="n"
                                        ><strong
                                            v-if="n % 2"
                                            class="font-semibold tabular-nums"
                                            >{{ part }}</strong
                                        ><template v-else>{{
                                            part
                                        }}</template></template
                                    >
                                </p>
                                <p
                                    v-for="note in turn.brief.notes"
                                    :key="note"
                                    class="mt-1.5 text-xs leading-relaxed text-ink-2"
                                >
                                    {{ note }}
                                </p>
                                <p
                                    v-if="turn.brief.source === 'crm'"
                                    class="mt-1 text-xs text-ink-3"
                                >
                                    Tóm tắt từ CRM
                                </p>
                                <div
                                    class="mt-2 flex flex-wrap items-center justify-between gap-x-2 border-t border-border pt-1 text-[13px] font-semibold"
                                >
                                    <button
                                        type="button"
                                        class="flex items-center gap-1 py-1.5 text-brand-strong hover:underline"
                                        :aria-controls="'mam-figures-' + i"
                                        :aria-expanded="!!turn.showFigures"
                                        @click="
                                            turn.showFigures = !turn.showFigures
                                        "
                                    >
                                        {{
                                            turn.showFigures
                                                ? 'Thu gọn số liệu'
                                                : turn.results.length > 1
                                                  ? 'Xem ' +
                                                    turn.results.length +
                                                    ' bảng'
                                                  : turn.results.some(
                                                          (r) => r.presentation,
                                                      )
                                                    ? 'Xem số liệu và biểu đồ'
                                                    : 'Xem số liệu'
                                        }}
                                        <IconDown
                                            class="size-4"
                                            :class="{
                                                'rotate-180': turn.showFigures,
                                            }"
                                        />
                                    </button>
                                    <button
                                        type="button"
                                        class="py-1.5 text-ink-2 hover:underline"
                                        @click="copyMessage(turn)"
                                    >
                                        {{
                                            turn.copyStatus === 'done'
                                                ? 'Đã sao chép'
                                                : 'Sao chép'
                                        }}
                                    </button>
                                </div>
                                <p
                                    v-if="turn.copyStatus === 'manual'"
                                    role="status"
                                    class="text-xs text-ink-3"
                                >
                                    Bạn chọn đoạn trả lời ở trên để sao chép
                                    nhé.
                                </p>
                            </div>
                        </div>
                        <div
                            v-show="!turn.brief || turn.showFigures"
                            :id="'mam-figures-' + i"
                            class="space-y-3"
                        >
                            <InvestigationAnswer
                                v-if="
                                    turn.investigation &&
                                    turn.results[0]?.kind === 'analysis'
                                "
                                :first="turn.results[0]"
                                :report="turn.investigation"
                                @jump="goToResult(i, $event)"
                            />
                            <nav
                                v-else-if="turn.results.length > 1"
                                aria-label="Chuyển đến kết quả"
                                class="flex flex-wrap gap-1.5"
                            >
                                <button
                                    v-for="(result, n) in turn.results"
                                    :key="n"
                                    type="button"
                                    class="rounded-lg border border-brand-line bg-brand-tint px-2.5 py-1.5 text-left text-xs font-medium text-brand-strong"
                                    @click="goToResult(i, n)"
                                >
                                    {{ n + 1 }} ·
                                    {{
                                        result.kind === 'report'
                                            ? result.metric
                                            : result.title
                                    }}
                                </button>
                            </nav>
                            <div
                                v-for="(result, n) in turn.results"
                                :id="'mam-result-' + i + '-' + n"
                                :key="n"
                                tabindex="-1"
                                class="rounded-2xl focus-visible:outline-brand"
                            >
                                <MamReportPanel
                                    v-if="result.presentation"
                                    :sheet="result.presentation"
                                    class="mb-2"
                                />
                                <ReportAnswer
                                    v-if="result.kind === 'report'"
                                    :answer="result"
                                />
                                <AnalysisAnswer
                                    v-else-if="result.kind === 'analysis'"
                                    :answer="result"
                                />
                                <div
                                    v-else
                                    class="space-y-2 rounded-2xl rounded-tl-sm border border-border bg-card p-4"
                                >
                                    <h3
                                        class="flex items-center gap-2.5 font-semibold wrap-anywhere"
                                    >
                                        <AssistantFace avatar />
                                        {{ result.message ?? result.title }}
                                    </h3>
                                    <p
                                        v-if="result.scope"
                                        class="text-[13px] text-ink-3"
                                    >
                                        {{ result.scope }}
                                    </p>
                                    <p
                                        v-else-if="result.resource === 'tasks'"
                                        class="leading-relaxed text-ink-3"
                                    >
                                        {{
                                            result.rows.some(
                                                (row) => row[3]?.read,
                                            )
                                                ? 'Bạn chọn nhóm bên dưới để mình mở danh sách cần xử lý nhé.'
                                                : 'Hiện mình chưa thấy việc nào đang chờ trong các nhóm bên dưới.'
                                        }}
                                    </p>
                                    <p
                                        v-else-if="
                                            !result.message &&
                                            !result.open &&
                                            !result.rows.length
                                        "
                                    >
                                        Mình chưa tìm thấy kết quả phù hợp trong
                                        phạm vi bạn được xem.
                                    </p>
                                    <div
                                        v-for="(row, j) in result.rows"
                                        :key="j"
                                        class="border-t border-border pt-2 text-[13px] wrap-anywhere"
                                    >
                                        <button
                                            v-if="row[3]?.read"
                                            type="button"
                                            class="-my-2 flex min-h-10 w-full items-center justify-between gap-2 text-left font-semibold text-brand-strong hover:underline"
                                            :disabled="loading"
                                            @click="
                                                lookup(
                                                    row[3].read,
                                                    undefined,
                                                    undefined,
                                                    row[0],
                                                )
                                            "
                                        >
                                            {{ row[0] }}
                                            <span
                                                class="flex items-center gap-1"
                                                >{{ row[1] }}
                                                <IconArrow class="size-4"
                                            /></span>
                                        </button>
                                        <a
                                            v-else-if="row[2]"
                                            :href="row[2]"
                                            target="_blank"
                                            rel="noopener"
                                            class="font-medium text-brand-strong"
                                            >{{ row[0] }} ↗</a
                                        >
                                        <span
                                            v-else-if="
                                                result.resource === 'tasks'
                                            "
                                            class="flex justify-between text-ink-3"
                                        >
                                            {{ row[0] }}
                                            <span>{{ row[1] }}</span>
                                        </span>
                                        <span v-else class="font-medium">{{
                                            row[0]
                                        }}</span>
                                        <p
                                            v-if="result.resource !== 'tasks'"
                                            class="mt-0.5 text-pretty whitespace-pre-line text-ink-3"
                                        >
                                            {{ row[1] }}
                                        </p>
                                        <div
                                            v-if="result.resource !== 'tasks'"
                                            class="mt-1.5 flex flex-wrap gap-1.5"
                                        >
                                            <button
                                                v-if="
                                                    result.resource ===
                                                        'receipts' ||
                                                    result.resource.startsWith(
                                                        'receipts_',
                                                    )
                                                "
                                                type="button"
                                                :disabled="loading"
                                                class="rounded-lg bg-brand-tint px-2 py-1.5 text-xs font-semibold text-brand-strong"
                                                @click="
                                                    lookup(
                                                        'receipt_detail',
                                                        row[0].split(' · ')[0],
                                                        undefined,
                                                        'Chi tiết phiếu',
                                                    )
                                                "
                                            >
                                                Xem chi tiết
                                            </button>
                                            <button
                                                v-if="
                                                    result.resource ===
                                                    'customers'
                                                "
                                                type="button"
                                                :disabled="loading"
                                                class="rounded-lg bg-brand-tint px-2 py-1.5 text-xs font-semibold text-brand-strong"
                                                @click="
                                                    lookup(
                                                        'customer_ledger',
                                                        row[0].split(' · ')[0],
                                                        undefined,
                                                        'Sổ công nợ',
                                                    )
                                                "
                                            >
                                                Xem sổ nợ
                                            </button>
                                            <button
                                                v-for="(label, tool) in row[3]
                                                    ?.tools"
                                                :key="tool"
                                                type="button"
                                                :disabled="loading"
                                                class="rounded-lg bg-brand-tint px-2 py-1.5 text-xs font-semibold text-brand-strong"
                                                @click="
                                                    run(
                                                        tool,
                                                        row[3]?.target,
                                                        label,
                                                    )
                                                "
                                            >
                                                {{ label }}
                                            </button>
                                        </div>
                                    </div>
                                    <p
                                        v-if="
                                            result.total_groups !== undefined &&
                                            result.total_groups >
                                                result.rows.length
                                        "
                                        class="text-xs text-ink-3"
                                    >
                                        Hiện {{ result.rows.length }} trong
                                        {{ result.total_groups }} nhóm.
                                    </p>
                                    <p
                                        v-if="result.as_of"
                                        class="text-xs text-ink-3 tabular-nums"
                                    >
                                        Cập nhật lúc {{ result.as_of }}
                                    </p>
                                    <p
                                        v-if="
                                            result.count !== undefined &&
                                            result.count > result.rows.length
                                        "
                                        class="text-xs text-ink-3"
                                    >
                                        Đang hiển thị
                                        {{ result.rows.length }} trong số
                                        {{ result.count }} ca.
                                    </p>
                                    <p
                                        v-else-if="
                                            result.count === undefined &&
                                            result.total_groups === undefined &&
                                            result.rows.length === 20
                                        "
                                        class="text-xs text-ink-3"
                                    >
                                        Đang xem tối đa 20 dòng.
                                    </p>
                                    <a
                                        class="inline-flex items-center gap-1 text-[13px] font-semibold text-brand-strong"
                                        :href="result.source"
                                        target="_blank"
                                        rel="noopener"
                                        >Mở trong CRM <IconArrow
                                    /></a>
                                </div>
                            </div>
                        </div>
                    </template>
                    <div
                        v-else-if="turn.message"
                        class="flex items-start gap-2"
                    >
                        <AssistantFace avatar />
                        <div
                            class="min-w-0 rounded-2xl rounded-tl-sm border border-border bg-card px-3.5 py-2.5 leading-relaxed wrap-anywhere"
                        >
                            <p class="whitespace-pre-wrap">
                                <template
                                    v-for="(part, n) in messageParts(
                                        turn.message,
                                        turn.copyable,
                                    )"
                                    :key="n"
                                    ><strong
                                        v-if="n % 2"
                                        class="font-semibold"
                                        >{{ part }}</strong
                                    ><template v-else>{{
                                        part
                                    }}</template></template
                                >
                            </p>
                            <details
                                v-for="(source, j) in turn.references"
                                :key="j"
                                class="mt-2 border-t border-border pt-2 text-xs leading-relaxed"
                            >
                                <summary
                                    class="cursor-pointer font-semibold text-brand-strong"
                                >
                                    {{
                                        source.internal
                                            ? 'Nguồn nội bộ'
                                            : 'Nguồn CRM'
                                    }}
                                    · {{ source.title }} · Bản
                                    {{ source.version }}
                                </summary>
                                <p
                                    class="mt-2 font-medium"
                                    v-if="source.heading !== source.title"
                                >
                                    {{ source.heading }}
                                </p>
                                <p class="mt-1 whitespace-pre-wrap text-ink-2">
                                    {{ source.excerpt }}
                                </p>
                            </details>
                            <button
                                v-if="
                                    turn.schedule !== undefined && canSchedule
                                "
                                type="button"
                                class="mt-2 rounded-lg bg-brand-tint px-3 py-2 font-semibold text-brand-strong"
                                @click="schedules?.open(turn.schedule)"
                            >
                                {{
                                    turn.schedule
                                        ? 'Xem lịch đề xuất'
                                        : 'Xem bản tin và lịch'
                                }}
                            </button>
                            <button
                                v-if="turn.suggestion"
                                type="button"
                                class="mt-2 flex items-center gap-1.5 rounded-lg bg-brand-tint px-2.5 py-2 text-left text-[13px] font-semibold text-brand-strong hover:bg-brand-soft disabled:opacity-50"
                                :disabled="loading || receipt || !!draft.trim()"
                                @click="startSuggestion(turn.suggestion)"
                            >
                                {{ turn.suggestion.label }}
                                <IconArrow class="size-4 shrink-0" />
                            </button>
                            <button
                                v-if="turn.copyable"
                                type="button"
                                class="mt-2 block py-1 text-[13px] font-semibold text-brand-strong"
                                @click="copyMessage(turn)"
                            >
                                {{
                                    turn.copyStatus === 'done'
                                        ? 'Đã sao chép'
                                        : 'Sao chép nội dung'
                                }}
                            </button>
                            <p
                                v-if="turn.copyStatus === 'manual'"
                                role="status"
                                class="text-xs text-ink-3"
                            >
                                Trình duyệt đang chặn sao chép. Bạn chọn phần
                                nội dung ở trên rồi sao chép thủ công nhé.
                            </p>
                        </div>
                    </div>
                    <div v-else-if="turn.error" class="flex items-start gap-2">
                        <AssistantFace avatar />
                        <div
                            class="min-w-0 rounded-2xl rounded-tl-sm border border-border bg-card p-4 leading-relaxed wrap-anywhere"
                        >
                            <p>{{ turn.error }}</p>
                            <button
                                type="button"
                                class="mt-2 flex items-center gap-1 text-[13px] font-semibold text-brand-strong"
                                @click="edit(turn)"
                            >
                                <IconEdit class="size-3.5" /> Sửa câu hỏi
                            </button>
                        </div>
                    </div>
                    <p
                        v-else
                        class="flex items-center gap-2 pb-2 text-[13px] text-ink-3"
                        role="status"
                    >
                        <AssistantFace
                            avatar
                            :mood="open && loading ? mood : undefined"
                        />
                        <span class="wrap-anywhere">
                            {{ assistantName }}
                            {{
                                turn.progress ??
                                (turn.activity === 'analyze'
                                    ? 'đang đối chiếu số liệu'
                                    : turn.activity === 'search'
                                      ? 'đang tìm kiếm cho bạn'
                                      : 'đang trả lời')
                            }}
                            <span
                                v-if="turn.step"
                                class="ml-1 inline-flex items-center rounded-md bg-brand-soft px-1.5 py-0.5 text-xs font-medium text-brand-strong"
                            >
                                Bước {{ turn.step }}
                            </span>
                        </span>
                        <span aria-hidden="true" class="mam-dots flex gap-1">
                            <span
                                v-for="n in 3"
                                :key="n"
                                class="size-1.5 rounded-full bg-brand"
                            ></span>
                        </span>
                    </p>
                    <MamRating
                        v-if="turn.rating"
                        :key="turn.rating"
                        :token="turn.rating"
                    />
                </div>
            </div>
            <form
                v-show="!historyOpen"
                class="shrink-0 space-y-2.5 border-t border-border bg-card p-3"
                @submit.prevent="send(draft)"
            >
                <p
                    v-if="ready && !turns.length && !receipt && !toolsOpen"
                    class="px-1 text-xs text-ink-3"
                >
                    AI nhận tin nhắn và tối đa 3 lượt chat gần nhất.
                    <template v-if="page.props.auth.features.mam_brief"
                        >Khi viết nhận xét, AI nhận một số chỉ số đã ẩn tên.
                    </template>
                    <template v-else-if="v21"
                        >Khi tìm nguyên nhân, AI nhận thêm xu hướng ẩn danh.
                    </template>
                    <template v-if="hasHistory && !privateChat"
                        >CRM lưu câu hỏi và lời đáp ngắn trong 90 ngày.
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 font-semibold text-brand-strong hover:underline"
                            @click="newPrivateChat"
                        >
                            <IconLock class="size-3" />Chat riêng tư
                        </button></template
                    >
                    <template v-else
                        >Nhập mật khẩu và khóa riêng trong Công cụ.</template
                    >
                </p>
                <div
                    v-if="
                        (followUps.length || canSaveReport) &&
                        !receipt &&
                        !toolsOpen
                    "
                    class="flex max-h-[66px] flex-wrap gap-1.5 overflow-auto"
                >
                    <button
                        v-for="next in followUps"
                        :key="next"
                        type="button"
                        class="rounded-full border border-brand-line bg-brand-tint px-2.5 py-1.5 text-xs font-medium text-brand-strong hover:bg-brand-soft"
                        :disabled="loading || !!draft.trim()"
                        @click="send(next)"
                    >
                        {{ next }}
                    </button>
                    <button
                        v-if="canSaveReport"
                        type="button"
                        class="rounded-full border border-border px-2.5 py-1.5 text-xs font-medium text-brand-strong hover:bg-brand-tint"
                        :disabled="loading || !!draft.trim()"
                        @click="saveReport"
                    >
                        {{
                            (lastTurn?.results?.length ?? 0) > 1
                                ? 'Nhớ bộ lọc bảng cuối'
                                : 'Nhớ bộ lọc này'
                        }}
                    </button>
                </div>
                <input
                    ref="upload"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    class="hidden"
                    aria-label="Chọn ảnh lập phiếu"
                    @change="choosePhoto"
                />
                <div v-if="toolsOpen && reading" class="space-y-2">
                    <button
                        type="button"
                        class="text-sm font-semibold text-brand-strong"
                        @click="reading = ''"
                    >
                        ← {{ reads[reading] }}
                    </button>
                    <input
                        v-if="
                            ![
                                'dashboard',
                                'stall_revenue',
                                'overview_hub',
                            ].includes(reading)
                        "
                        type="search"
                        v-model="lookupQuery"
                        placeholder="Tên hoặc mã nếu có"
                        aria-label="Từ khóa tra cứu"
                        maxlength="120"
                        class="w-full rounded-lg border border-border bg-subtle px-3 py-2 text-sm"
                        @keydown.enter.prevent="
                            lookup(reading, lookupQuery, lookupPeriod)
                        "
                    />
                    <select
                        v-if="dated.includes(reading)"
                        v-model="lookupPeriod"
                        class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm"
                        aria-label="Kỳ tra cứu"
                    >
                        <option value="">7 ngày qua</option>
                        <option value="today">Hôm nay</option>
                        <option value="yesterday">Hôm qua</option>
                        <option value="this_week">Tuần này</option>
                        <option value="last_week">Tuần trước</option>
                        <option value="this_month">Tháng này</option>
                        <option value="last_month">Tháng trước</option>
                    </select>
                    <button
                        type="button"
                        class="w-full rounded-lg bg-brand-strong py-2.5 font-semibold text-white"
                        @click="lookup(reading, lookupQuery, lookupPeriod)"
                    >
                        Tra cứu trong chat
                    </button>
                </div>
                <div v-else-if="toolsOpen" class="space-y-2">
                    <input
                        type="search"
                        v-model="search"
                        placeholder="Tìm việc cần làm, ví dụ chốt ca…"
                        aria-label="Tìm công cụ"
                        class="w-full rounded-lg border border-border bg-subtle px-3 py-2 text-sm"
                        @keydown.enter.prevent
                    />
                    <div
                        class="grid max-h-[min(29dvh,250px)] grid-cols-2 gap-1.5 overflow-y-auto overscroll-contain"
                    >
                        <button
                            v-if="
                                page.props.auth.features.mam_v4 &&
                                page.props.auth.user?.is_owner &&
                                fold(
                                    'Quản trị Mầm duyệt lịch sử hoạt động phản hồi công cụ',
                                ).includes(fold(search))
                            "
                            type="button"
                            class="min-h-10 rounded-lg border border-brand-line bg-brand-tint p-2 text-left text-[13px] font-semibold text-brand-strong hover:bg-brand-soft"
                            :disabled="loading"
                            @click="controlPanel?.open()"
                        >
                            Quản trị Mầm
                        </button>
                        <button
                            v-if="
                                canSchedule &&
                                fold(
                                    'Bản tin cảnh báo lịch báo cáo tự động hoạt động Mầm',
                                ).includes(fold(search))
                            "
                            type="button"
                            class="flex min-h-10 items-center gap-1 rounded-lg border border-brand-line bg-brand-tint p-2 text-left text-[13px] font-semibold text-brand-strong hover:bg-brand-soft"
                            :disabled="loading"
                            @click="schedules?.open()"
                        >
                            Bản tin và cảnh báo
                        </button>
                        <button
                            v-if="
                                page.props.auth.features.mam_knowledge &&
                                fold('Thư viện tài liệu hướng dẫn').includes(
                                    fold(search),
                                )
                            "
                            type="button"
                            class="flex min-h-10 items-center gap-1 rounded-lg border border-brand-line bg-brand-tint p-2 text-left text-[13px] font-semibold text-brand-strong hover:bg-brand-soft"
                            :disabled="loading"
                            @click="library?.open()"
                        >
                            Tài liệu của Mầm
                        </button>
                        <button
                            v-if="
                                canRemember &&
                                fold('Trí nhớ nghiệp vụ').includes(fold(search))
                            "
                            type="button"
                            class="flex min-h-10 items-center gap-1 rounded-lg border border-brand-line bg-brand-tint p-2 text-left text-[13px] font-semibold text-brand-strong hover:bg-brand-soft"
                            :disabled="loading"
                            @click="showMemory()"
                        >
                            Trí nhớ nghiệp vụ
                        </button>
                        <AssistantMemory
                            v-if="
                                canReceive &&
                                page.props.auth.user?.is_owner &&
                                fold('Trí nhớ của Mầm').includes(fold(search))
                            "
                        />
                        <button
                            v-for="action in actions.filter((a) =>
                                fold(titles[a]).includes(fold(search)),
                            )"
                            :key="action"
                            type="button"
                            class="flex min-h-10 items-center gap-1 rounded-lg border border-border p-2 text-left text-[13px] font-medium hover:bg-brand-tint"
                            @click="choose(action)"
                        >
                            {{ titles[action] }}
                        </button>
                        <button
                            v-for="[key, label] in visibleTools"
                            :key="key"
                            type="button"
                            class="flex min-h-10 items-center gap-1 rounded-lg border border-border p-2 text-left text-[13px] font-medium hover:bg-brand-tint"
                            @click="run(key)"
                        >
                            {{ label }}
                        </button>
                        <p
                            v-if="visibleReads.length"
                            class="col-span-full mt-1.5 text-xs font-semibold text-ink-3"
                        >
                            Tra cứu và báo cáo
                        </p>
                        <button
                            v-for="[key, label] in visibleReads"
                            :key="'read-' + key"
                            type="button"
                            class="flex min-h-10 items-center gap-1 rounded-lg bg-brand-tint p-2 text-left text-[13px] font-medium text-brand-strong"
                            @click="chooseRead(key)"
                        >
                            {{ label }}
                        </button>
                    </div>
                    <p
                        v-if="menuError"
                        role="alert"
                        class="text-xs text-red-700"
                    >
                        {{ menuError }}
                    </p>
                    <p
                        v-else-if="
                            search &&
                            !visibleTools.length &&
                            !visibleReads.length &&
                            !actions.some((a) =>
                                fold(titles[a]).includes(fold(search)),
                            )
                        "
                        class="text-xs text-ink-3"
                    >
                        Chưa có công cụ phù hợp với từ khóa và quyền hiện tại.
                    </p>
                </div>
                <div
                    v-if="receipt"
                    class="flex items-start gap-2 rounded-xl bg-brand-tint p-2.5"
                >
                    <img
                        v-if="preview"
                        :src="preview"
                        class="size-14 shrink-0 rounded-lg object-cover"
                        alt="Ảnh đã chọn"
                    />
                    <div class="grow text-xs leading-relaxed">
                        <p class="font-semibold text-brand-strong">
                            Lập phiếu nhập · Chưa lưu
                        </p>
                        {{
                            preview
                                ? 'Khi gửi, AI sẽ đọc ảnh này và lời nhắn kèm theo.'
                                : 'Dán tin nhắn Zalo, Telegram hoặc chọn ảnh. Khi gửi, AI sẽ đọc nội dung bạn chọn.'
                        }}
                    </div>
                    <button
                        type="button"
                        aria-label="Hủy lập phiếu"
                        @click="
                            clearPhoto();
                            receipt = false;
                        "
                    >
                        <IconX />
                    </button>
                </div>
                <p v-if="tooLong" role="alert" class="text-xs text-red-700">
                    Tin nhắn dài hơn 6.000 ký tự. Bạn chia thành từng phần để
                    mình đọc đủ các dòng nhé.
                </p>
                <p
                    v-else-if="uploadError"
                    role="alert"
                    class="text-xs text-red-700"
                >
                    {{ uploadError }}
                </p>
                <div
                    class="flex flex-wrap gap-x-3 gap-y-1 px-0.5 text-xs font-semibold text-brand-strong"
                >
                    <button
                        v-if="
                            lastTurn?.draft?.tool === 'receipt_create' &&
                            (replying || lastTurn.paused) &&
                            !receipt &&
                            !toolsOpen
                        "
                        type="button"
                        :disabled="loading"
                        class="inline-flex items-center gap-1"
                        @click="lastTurn.paused = !lastTurn.paused"
                    >
                        <IconArrow class="size-4" />{{
                            replying ? 'Hỏi việc khác' : 'Bổ sung phiếu'
                        }}
                    </button>
                    <button
                        v-if="!receipt"
                        type="button"
                        class="inline-flex items-center gap-1"
                        :disabled="loading"
                        :aria-expanded="toolsOpen"
                        @click="toolsOpen = !toolsOpen"
                    >
                        <IconLayers class="size-4" />Công cụ
                    </button>
                    <button
                        v-if="
                            ready &&
                            canReceive &&
                            !receipt &&
                            !toolsOpen &&
                            !replying
                        "
                        type="button"
                        class="inline-flex items-center gap-1"
                        :disabled="loading"
                        @click="choose('receipt_create')"
                    >
                        <IconReceipt class="size-4" />Lập phiếu
                    </button>
                    <button
                        v-if="canReceive"
                        type="button"
                        class="inline-flex items-center gap-1"
                        :disabled="loading"
                        @click="upload?.click()"
                    >
                        <IconImage class="size-4" />{{
                            preview ? 'Đổi ảnh' : 'Chọn ảnh'
                        }}
                    </button>
                </div>
                <div
                    v-if="ready && !toolsOpen"
                    class="flex items-end gap-2 rounded-2xl border border-border bg-subtle p-2 focus-within:border-brand focus-within:bg-card focus-within:ring-2 focus-within:ring-brand-ring"
                >
                    <textarea
                        ref="input"
                        v-model="draft"
                        rows="2"
                        aria-label="Tin nhắn cho trợ lý"
                        class="max-h-28 min-w-0 grow resize-none border-0 bg-transparent px-1.5 py-1 text-base leading-5 outline-none placeholder:text-ink-3 sm:text-sm"
                        :placeholder="
                            replying
                                ? replying.placeholder
                                : receipt
                                  ? 'Dán tin nhắn hoặc ghi thêm vựa nhận…'
                                  : turns.length
                                    ? 'Nhắn tiếp cho ' + assistantName + '…'
                                    : 'Hỏi ' + assistantName + '…'
                        "
                        @keydown.enter="enter"
                    />
                    <button
                        type="submit"
                        aria-label="Gửi câu hỏi"
                        class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand text-white transition-colors hover:bg-brand-hover disabled:opacity-45"
                        :disabled="
                            loading || tooLong || (!draft.trim() && !photo)
                        "
                    >
                        <IconSend class="size-[18px]" />
                    </button>
                </div>
            </form>
            <MamControlPanel
                v-if="
                    page.props.auth.features.mam_v4 &&
                    page.props.auth.user?.is_owner
                "
                ref="controlPanel"
            />
            <MamSchedules
                v-if="page.props.auth.features.mam_schedules"
                ref="schedules"
            />
            <MamLibrary
                v-if="page.props.auth.features.mam_knowledge"
                ref="library"
                :owner="!!page.props.auth.user?.is_owner"
            />
            <AssistantBusinessMemory
                v-if="canRemember"
                ref="businessMemory"
                @report="savedReport"
                @saved="memorySaved"
            />
        </section>
    </Teleport>
</template>

<style scoped>
.assistant-green,
#report-assistant :deep(.mam-avatar) {
    background: linear-gradient(115deg, #10573f 0%, #0a8054 100%);
}
.mam-dots span {
    animation: mam-dot 1.2s ease-in-out infinite;
}
.mam-dots span:nth-child(2) {
    animation-delay: 0.14s;
}
.mam-dots span:nth-child(3) {
    animation-delay: 0.28s;
}
@keyframes mam-dot {
    0%,
    48%,
    100% {
        opacity: 0.45;
    }
    24% {
        opacity: 1;
        transform: translateY(-3px);
    }
}
</style>
