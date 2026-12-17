<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { IconX, IconArrow, IconPlus, IconClock, IconChart } from '@/lib/icons';
import AssistantFace from './AssistantFace.vue';
import MamApproval from './MamApproval.vue';
import { assistantRequest } from './assistantDraft';

type Options = {
    time: string;
    frequency: 'daily' | 'weekly';
    weekday: number;
    mode: 'digest' | 'alerts';
    stall_id: number | null;
    recipients?: number[];
    history?: boolean;
    sections: string[];
    drop: number;
    expense: number;
    debt: number;
};
export type ScheduleDraft = Partial<Options>;
type Form = Options & { id?: number; version?: number; enabled: boolean };
type Result = {
    title: string;
    lines: string[];
    alerts: string[];
    source: string;
    as_of: string;
    notified: boolean;
    insight?: string;
};
type Schedule = {
    id: number;
    version: number;
    enabled: boolean;
    available: boolean;
    scope: string;
    label: string;
    options: Options;
    latest: Result | null;
    checked: string | null;
};
type Usage = {
    questions: number;
    calls: number;
    errors: number;
    seconds: number;
    metered: number;
    tokens: number;
    estimate: number | null;
    tools: { tool: string; amount: number }[];
};
type Dashboard = {
    readers?: { id: number; name: string }[];
    shared?: boolean;
    items: Schedule[];
    running: boolean;
    sections: Record<string, string>;
    stalls: { id: number; name: string; code: string }[];
    timezone: string;
    usage: Usage | null;
};
const weekdays = [
    'Thứ hai',
    'Thứ ba',
    'Thứ tư',
    'Thứ năm',
    'Thứ sáu',
    'Thứ bảy',
    'Chủ nhật',
];
const labels: Record<string, string> = {
    query_analytics: 'Thống kê theo yêu cầu',
    crm_lookup: 'Tra cứu',
    crm_guide: 'Hướng dẫn',
    crm_analyze: 'Phân tích',
    crm_reply: 'Trò chuyện',
    crm_operation: 'Soạn thao tác',
    crm_schedule: 'Lịch báo cáo',
    crm_investigate: 'Tìm nguyên nhân',
    crm_read_plan: 'Tra nhiều mục',
    current_record: 'Theo màn hình',
    sales_summary: 'Tổng kết bán hàng',
    product_sales: 'Bán theo sản phẩm',
    customer_debt: 'Công nợ',
    receipt_create: 'Lập phiếu',
    unresolved: 'Chưa chọn được công cụ',
};
const dialog = ref<HTMLDialogElement>(),
    editor = ref<Form>(),
    data = ref<Dashboard>();
const busy = ref(false),
    pending = ref(false),
    remove = ref(false),
    notice = ref(''),
    error = ref(''),
    usageOpen = ref(false);
const focusId = ref<number>();
const ordered = computed(() =>
    [...(data.value?.items ?? [])].sort(
        (a, b) =>
            Number(b.id === focusId.value) - Number(a.id === focusId.value),
    ),
);
const usage = computed(() => data.value?.usage);
const count = (v: number) =>
    v.toLocaleString('vi-VN', { maximumFractionDigits: 1 });
const active = computed(() => ordered.value.filter((i) => i.enabled).length);

function start(prefill: ScheduleDraft = {}, item?: Schedule, drop = false) {
    remove.value = drop;
    error.value = '';
    notice.value = '';
    editor.value = item
        ? {
              ...item.options,
              recipients: [...(item.options.recipients ?? [])],
              sections: [...item.options.sections],
              id: item.id,
              version: item.version,
              enabled: item.enabled,
          }
        : {
              recipients: [],
              history: false,
              frequency: 'daily',
              time: '07:00',
              weekday: 1,
              stall_id: null,
              mode: 'digest',
              sections: Object.keys(data.value?.sections ?? {}),
              debt: 5000000,
              drop: 20,
              expense: 10,
              enabled: true,
              ...prefill,
          };
    if (prefill.sections && editor.value)
        editor.value.sections = [...prefill.sections];
    void nextTick(() => {
        if (container.value) container.value.scrollTop = 0;
    });
}
const container = ref<HTMLElement>();
async function open(draft?: ScheduleDraft | null, id?: number, message = '') {
    if (pending.value && !message) return;
    busy.value = true;
    error.value = '';
    notice.value = message;
    data.value = undefined;
    usageOpen.value = false;
    editor.value = undefined;
    focusId.value = id;
    if (!dialog.value?.open) dialog.value?.showModal();
    try {
        data.value = await assistantRequest<Dashboard>(
            id ? 'schedules?shared=' + id : 'schedules',
        );
        if (draft) start(draft);
        if (id && !data.value.items.some((i) => i.id === id))
            error.value =
                'Lịch trong thông báo không còn hoạt động. Bạn có thể xem các lịch hiện tại.';
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}
function close() {
    if (!pending.value) dialog.value?.close();
}
defineExpose({ open });
</script>
<template>
    <dialog
        ref="dialog"
        aria-label="Bản tin và cảnh báo"
        class="m-auto w-[min(520px,calc(100vw-20px))] max-w-none overflow-hidden rounded-2xl border border-border bg-card text-sm text-ink shadow-2xl backdrop:bg-black/35"
        @keydown.stop
        @paste.stop
        @cancel.prevent="close"
    >
        <div class="flex max-h-[min(748px,calc(100dvh-36px))] flex-col">
            <header
                class="flex shrink-0 items-center gap-3 border-b border-border bg-brand-tint px-4 py-3"
            >
                <AssistantFace avatar />
                <div class="grow">
                    <h2 class="text-base font-semibold text-brand-strong">
                        Bản tin và cảnh báo
                    </h2>
                    <p class="text-xs text-ink-2">
                        {{
                            data?.shared
                                ? 'Bản tin được chia sẻ'
                                : 'Chủ CRM duyệt lịch'
                        }}
                        · Giờ Việt Nam
                    </p>
                </div>
                <button
                    type="button"
                    aria-label="Đóng bản tin"
                    :disabled="pending"
                    class="rounded-lg p-2 hover:bg-brand-soft"
                    @click="close"
                >
                    <IconX />
                </button>
            </header>
            <section
                ref="container"
                class="min-h-0 space-y-3 overflow-y-auto overscroll-contain p-4 leading-relaxed wrap-anywhere"
            >
                <p
                    role="status"
                    v-if="notice"
                    class="rounded-xl bg-brand-tint p-2.5 text-brand-strong"
                >
                    {{ notice }}
                </p>
                <p role="alert" v-if="error" class="text-red-700">
                    {{ error }}
                </p>
                <p v-if="busy">Đang tải lịch…</p>
                <template v-else-if="data">
                    <MamApproval
                        v-if="editor"
                        tool="mam_schedule"
                        :values="
                            remove
                                ? {
                                      id: editor.id,
                                      version: editor.version,
                                      remove: true,
                                  }
                                : editor
                        "
                        :danger="remove"
                        :confirm-label="
                            remove
                                ? 'Xác nhận xóa'
                                : editor.enabled
                                  ? 'Xác nhận bật lịch'
                                  : 'Xác nhận tạm dừng'
                        "
                        @done="open(null, undefined, $event)"
                        @cancel="editor = undefined"
                        @pending="pending = $event"
                    >
                        <p v-if="remove" class="font-medium">
                            Bạn muốn xóa lịch lúc {{ editor.time }} và bản tin
                            gần nhất?
                        </p>
                        <div v-else class="space-y-3">
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <h3 class="font-semibold">
                                    {{
                                        editor.id
                                            ? 'Chỉnh sửa lịch'
                                            : 'Tạo lịch mới'
                                    }}
                                </h3>
                                <label
                                    class="flex items-center gap-2 font-medium text-brand-strong"
                                    ><input
                                        type="checkbox"
                                        v-model="editor.enabled"
                                        class="accent-brand"
                                    />Bật lịch</label
                                >
                            </div>
                            <div
                                class="grid grid-cols-2 rounded-xl bg-subtle p-1"
                            >
                                <button
                                    v-for="(label, key) in {
                                        digest: 'Bản tin định kỳ',
                                        alerts: 'Chỉ cảnh báo',
                                    }"
                                    :key="key"
                                    type="button"
                                    class="rounded-lg py-2 text-[13px] font-medium"
                                    :class="
                                        editor.mode === key
                                            ? 'bg-card text-brand-strong shadow-sm'
                                            : 'text-ink-2'
                                    "
                                    :aria-pressed="editor.mode === key"
                                    @click="editor.mode = key"
                                >
                                    {{ label }}
                                </button>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <label
                                    >Tần suất<select
                                        class="field"
                                        v-model="editor.frequency"
                                    >
                                        <option value="daily">Hằng ngày</option>
                                        <option value="weekly">
                                            Hằng tuần
                                        </option>
                                    </select></label
                                >
                                <label
                                    >Giờ nhận<input
                                        class="field"
                                        type="time"
                                        v-model="editor.time"
                                /></label>
                                <label v-if="editor.frequency === 'weekly'"
                                    >Ngày nhận<select
                                        class="field"
                                        v-model.number="editor.weekday"
                                    >
                                        <option
                                            v-for="(day, i) in weekdays"
                                            :value="i + 1"
                                            :key="day"
                                        >
                                            {{ day }}
                                        </option>
                                    </select></label
                                >
                                <label
                                    :class="{
                                        'col-span-2':
                                            editor.frequency === 'daily',
                                    }"
                                    >Phạm vi<select
                                        class="field"
                                        v-model="editor.stall_id"
                                    >
                                        <option :value="null">
                                            Tất cả vựa
                                        </option>
                                        <option
                                            v-if="
                                                editor.stall_id &&
                                                !data.stalls.some(
                                                    (s) =>
                                                        s.id ===
                                                        editor?.stall_id,
                                                )
                                            "
                                            :value="editor.stall_id"
                                            disabled
                                        >
                                            Vựa không còn hoạt động
                                        </option>
                                        <option
                                            v-for="s in data.stalls"
                                            :key="s.id"
                                            :value="s.id"
                                        >
                                            {{ s.code }} · {{ s.name }}
                                        </option>
                                    </select></label
                                >
                            </div>
                            <fieldset class="grid grid-cols-2 gap-2">
                                <legend class="mb-1.5 font-medium">
                                    Nội dung theo dõi
                                </legend>
                                <label
                                    v-for="(name, k) in data.sections"
                                    :key="k"
                                    class="flex items-center gap-2 text-[13px]"
                                    ><input
                                        type="checkbox"
                                        v-model="editor.sections"
                                        class="size-4 accent-brand"
                                        :value="k"
                                    />{{ name }}</label
                                >
                            </fieldset>
                            <div
                                class="space-y-2 rounded-xl border border-border p-3 text-[13px]"
                            >
                                <p class="font-semibold">Điều kiện cảnh báo</p>
                                <label
                                    v-if="editor.sections.includes('sales')"
                                    class="flex items-start gap-2 text-[13px]"
                                >
                                    <input
                                        v-model="editor.history"
                                        type="checkbox"
                                        class="mt-1 accent-brand"
                                    />
                                    So doanh thu và số đơn với cùng thứ trong 8
                                    tuần trước
                                </label>
                                <label
                                    class="row"
                                    v-if="editor.sections.includes('sales')"
                                    >Doanh thu giảm từ (%)<input
                                        class="field"
                                        type="number"
                                        v-model.number="editor.drop"
                                        min="1"
                                        max="100"
                                /></label>
                                <label
                                    class="row"
                                    v-if="editor.sections.includes('expenses')"
                                    >Tỷ lệ chi từ (%)<input
                                        class="field"
                                        type="number"
                                        v-model.number="editor.expense"
                                        min="1"
                                        max="100"
                                /></label>
                                <label
                                    class="row"
                                    v-if="editor.sections.includes('debts')"
                                    >Nợ mỗi khách từ (đ)<input
                                        class="field"
                                        type="number"
                                        v-model.number="editor.debt"
                                        min="1"
                                        max="999999999999"
                                /></label>
                                <p class="text-xs text-ink-3">
                                    Mầm cũng nhắc các việc cần xử lý trong những
                                    mục bạn chọn.
                                    {{
                                        editor.mode === 'alerts'
                                            ? 'Chỉ gửi khi có cảnh báo.'
                                            : 'Vẫn gửi bản tin khi không có cảnh báo.'
                                    }}
                                </p>
                            </div>
                            <fieldset
                                v-if="data.readers?.length"
                                class="space-y-2 rounded-xl border border-border p-3"
                            >
                                <legend class="px-1 font-medium">
                                    Gửi thêm cho nhân viên CRM
                                </legend>
                                <p class="text-xs text-ink-3">
                                    Mặc định chỉ mình bạn nhận. Chọn tối đa 20
                                    người có quyền xem tất cả mục và vựa đã
                                    chọn.
                                </p>
                                <div
                                    class="grid max-h-36 gap-2 overflow-y-auto"
                                >
                                    <label
                                        v-for="reader in data.readers"
                                        :key="reader.id"
                                        class="flex items-center gap-2"
                                    >
                                        <input
                                            type="checkbox"
                                            :value="reader.id"
                                            v-model="editor.recipients"
                                            class="accent-brand"
                                        />{{ reader.name }} #{{ reader.id }}
                                    </label>
                                </div>
                                <button
                                    type="button"
                                    v-if="editor.recipients?.length"
                                    class="text-xs text-brand-strong"
                                    @click="editor.recipients = []"
                                >
                                    Bỏ chọn {{ editor.recipients.length }} người
                                </button>
                            </fieldset>
                            <p class="text-xs text-ink-3">
                                Bạn sẽ nhận
                                {{
                                    editor.frequency === 'daily'
                                        ? 'số liệu ngày hôm qua'
                                        : 'số liệu 7 ngày đến hết hôm qua'
                                }}
                                và tình hình hiện tại. Chưa có thay đổi cho đến
                                khi bạn xác nhận.
                            </p>
                        </div>
                    </MamApproval>
                    <template v-else>
                        <div
                            v-if="!data.shared"
                            class="flex items-center justify-between gap-2"
                        >
                            <span class="font-medium"
                                >{{ active }} lịch đang bật</span
                            >
                            <button
                                type="button"
                                class="flex items-center gap-1 rounded-lg bg-brand px-3 py-2 font-medium text-white hover:bg-brand-hover"
                                @click="start()"
                            >
                                <IconPlus class="size-4" />Tạo lịch
                            </button>
                        </div>
                        <p
                            v-if="active && !data.running"
                            role="status"
                            class="rounded-xl bg-amber-50 px-3 py-2 text-[13px] text-amber-900"
                        >
                            Mầm chưa ghi nhận lần chạy lịch thành công trong 5
                            phút qua. Bản tin có thể đến trễ. Bạn kiểm tra lịch
                            chạy trên máy chủ nhé.
                        </p>
                        <div
                            v-if="!ordered.length"
                            class="space-y-2 rounded-xl border border-border bg-subtle p-4"
                        >
                            <IconClock class="size-6 text-brand-strong" />
                            <h3 class="font-semibold">
                                Để Mầm nhắc việc mỗi sáng
                            </h3>
                            <p class="text-[13px] text-ink-2">
                                Bạn có thể nhận bản tin doanh thu và công nợ
                                hoặc chỉ nhận tin khi có việc cần xử lý. Mầm sẽ
                                gửi vào hộp thư CRM từ giờ hẹn tiếp theo sau khi
                                bạn duyệt.
                            </p>
                        </div>
                        <article
                            v-for="item in ordered"
                            :key="item.id"
                            class="space-y-2.5 rounded-xl border p-3"
                            :class="
                                item.id === focusId
                                    ? 'border-brand'
                                    : 'border-border'
                            "
                        >
                            <div class="flex items-start gap-2">
                                <h3 class="grow font-semibold">
                                    {{ item.label }}
                                </h3>
                                <span
                                    :class="
                                        item.enabled
                                            ? 'bg-brand-tint text-brand-strong'
                                            : 'bg-subtle text-ink-3'
                                    "
                                    class="shrink-0 rounded-md px-2 py-1 text-[11px] font-medium"
                                    >{{
                                        data.shared
                                            ? 'Chỉ xem'
                                            : item.enabled
                                              ? 'Đang bật'
                                              : 'Tạm dừng'
                                    }}</span
                                >
                            </div>
                            <p class="text-xs text-ink-3">
                                {{ item.scope }} ·
                                {{
                                    item.options.sections
                                        .map((k) => data?.sections[k])
                                        .join(', ')
                                }}
                            </p>
                            <p
                                v-if="!item.available"
                                class="text-[13px] text-warn-fg"
                            >
                                Vựa không còn hoạt động. Mầm sẽ bỏ qua lịch này
                                cho đến khi vựa hoạt động lại hoặc bạn chọn vựa
                                khác.
                            </p>
                            <div
                                v-else-if="item.latest"
                                class="space-y-2 rounded-xl bg-subtle p-3 text-[13px]"
                            >
                                <p class="text-xs text-ink-3">
                                    {{
                                        item.latest.notified
                                            ? 'Đã báo'
                                            : 'Đã kiểm tra'
                                    }}
                                    · {{ item.latest.as_of }}
                                </p>
                                <strong class="block">{{
                                    item.latest.title
                                }}</strong>
                                <p
                                    v-for="line in item.latest.lines"
                                    :key="line"
                                >
                                    {{ line }}
                                </p>
                                <div
                                    v-if="item.latest.alerts.length"
                                    class="space-y-1.5 rounded-lg bg-warn-bg px-3 py-2 text-warn-fg"
                                >
                                    <p class="font-semibold">Cần chú ý</p>
                                    <p
                                        v-for="line in item.latest.alerts"
                                        :key="line"
                                    >
                                        {{ line }}
                                    </p>
                                </div>
                                <p v-else class="text-brand-strong">
                                    Chưa có cảnh báo.
                                </p>
                                <div
                                    v-if="item.latest.insight"
                                    class="space-y-1 border-l-2 border-brand-line pl-3"
                                >
                                    <p class="font-semibold">
                                        Nhận định của Mầm
                                    </p>
                                    <p class="whitespace-pre-line">
                                        {{ item.latest.insight }}
                                    </p>
                                    <p class="text-xs text-ink-3">
                                        AI viết từ các số ở trên. Bạn đối
                                        chiếu báo cáo gốc khi cần.
                                    </p>
                                </div>
                                <a
                                    class="inline-flex items-center gap-1 font-semibold text-brand-strong"
                                    :href="item.latest.source"
                                    target="_blank"
                                    rel="noopener"
                                    >Xem báo cáo gốc <IconArrow
                                /></a>
                            </div>
                            <div
                                v-if="!data.shared"
                                class="flex items-center gap-4 border-t border-border pt-2 text-[13px] font-medium"
                            >
                                <button
                                    type="button"
                                    class="text-brand-strong"
                                    @click="start({}, item)"
                                >
                                    Chỉnh sửa
                                </button>
                                <button
                                    type="button"
                                    class="text-brand-strong"
                                    @click="
                                        start(
                                            {},
                                            { ...item, enabled: !item.enabled },
                                        )
                                    "
                                >
                                    {{ item.enabled ? 'Tạm dừng' : 'Bật lại' }}
                                </button>
                                <button
                                    type="button"
                                    class="ml-auto text-red-700"
                                    @click="start({}, item, true)"
                                >
                                    Xóa lịch
                                </button>
                            </div>
                        </article>
                        <div
                            v-if="usage"
                            class="rounded-xl border border-border"
                        >
                            <button
                                type="button"
                                :aria-expanded="usageOpen"
                                class="flex w-full items-center gap-2 p-3 text-left font-semibold"
                                @click="usageOpen = !usageOpen"
                            >
                                <IconChart
                                    class="size-4 text-brand-strong"
                                />Hoạt động của Mầm
                                <span
                                    class="ml-auto text-xs font-normal text-ink-3"
                                    >30 ngày {{ usageOpen ? '−' : '+' }}</span
                                >
                            </button>
                            <div v-if="usageOpen" class="space-y-3 px-3 pb-3">
                                <div class="grid grid-cols-2 gap-1.5">
                                    <div
                                        v-for="(value, key) in {
                                            'Câu hỏi': count(usage.questions),
                                            'Lượt gọi AI': count(usage.calls),
                                            'Lượt hỏi bị lỗi': count(
                                                usage.errors,
                                            ),
                                            'Thời gian trung bình':
                                                count(usage.seconds) + ' giây',
                                        }"
                                        :key="key"
                                        class="rounded-lg bg-subtle p-2.5"
                                    >
                                        <p class="text-xs text-ink-3">
                                            {{ key }}
                                        </p>
                                        <strong class="text-lg tabular-nums">{{
                                            value
                                        }}</strong>
                                    </div>
                                </div>
                                <div class="text-xs leading-relaxed text-ink-3">
                                    {{
                                        usage.metered
                                            ? count(usage.tokens) +
                                              ' token từ ' +
                                              usage.metered +
                                              '/' +
                                              usage.calls +
                                              ' lượt gọi.'
                                            : 'Chưa nhận được số token.'
                                    }}
                                </div>
                                <p
                                    v-if="usage.tools.length"
                                    class="font-medium"
                                >
                                    Công cụ theo lượt hỏi
                                </p>
                                <div
                                    v-for="tool in usage.tools"
                                    :key="tool.tool"
                                    class="flex justify-between gap-2 text-[13px]"
                                >
                                    <span>{{
                                        labels[tool.tool] ?? tool.tool
                                    }}</span
                                    ><span
                                        class="text-brand-strong tabular-nums"
                                        >{{ tool.amount }}</span
                                    >
                                </div>
                                <p class="text-xs text-ink-3">
                                    Toàn CRM, kể cả chat riêng tư. Thống kê
                                    không lưu nội dung hoặc danh tính người hỏi.
                                </p>
                            </div>
                        </div>
                    </template>
                </template>
            </section>
        </div>
    </dialog>
</template>
<style scoped>
.field {
    display: block;
    width: 100%;
    min-width: 0;
    border: 1px solid var(--color-border);
    background: var(--color-card);
    border-radius: 0.5rem;
    margin-top: 0.25rem;
    padding: 0.45rem 0.6rem;
    font-size: 14px;
}
.row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}
.row .field {
    width: 42%;
    margin-top: 0;
    text-align: right;
    font-variant-numeric: tabular-nums;
}
</style>
