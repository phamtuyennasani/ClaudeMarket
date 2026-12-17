<script setup lang="ts">
import { computed, ref } from 'vue';
import { IconX } from '@/lib/icons';
import AssistantFace from './AssistantFace.vue';
import { assistantRequest, activeReviews } from './assistantDraft';

type Decision = {
    id: number;
    title: string;
    state: string;
    time: string;
    nonce: string;
    signature: string;
};
type Trace = {
    day: string;
    trace: string | null;
    steps: string | null;
    tool: string;
    elapsed_ms: number;
    calls: number;
    failed: boolean;
    rating: string | null;
};
type Control = {
    decisions: Decision[];
    ratings: Record<string, string>;
    usage: {
        questions: number;
        calls: number;
        seconds: number;
        errors: number;
    } | null;
    recent: Trace[];
};
const states: Record<string, string> = {
    pending: 'Chờ duyệt',
    approved: 'Đã xác nhận',
    cancelled: 'Đã hủy',
    expired: 'Hết hạn',
};
const dialog = ref<HTMLDialogElement>(),
    data = ref<Control>(),
    tab = ref(0),
    selected = ref<Decision>(),
    busy = ref(false),
    error = ref(''),
    notice = ref(''),
    filter = ref('');
const tabs = ['Phê duyệt', 'Lượt hỏi', 'Phản hồi'];
const preview = computed(() =>
    selected.value ? activeReviews.get(selected.value.nonce) : undefined,
);
const reviews = computed(
    () =>
        data.value?.decisions.filter(
            (d) => !filter.value || d.state === filter.value,
        ) ?? [],
);
const traces = computed(
    () => data.value?.recent.filter((t) => tab.value !== 2 || t.rating) ?? [],
);
const steps: Record<string, string> = {
    query_analytics: 'Thống kê',
    crm_operation: 'Thao tác',
    crm_reply: 'Hội thoại',
    crm_guide: 'Tra tài liệu',
    crm_schedule: 'Lịch bản tin',
    crm_outlook: 'Phân tích và dự báo',
    crm_memory: 'Trí nhớ',
    crm_lookup: 'Tra cứu',
    unresolved: 'Chưa chọn được công cụ',
};
async function reload() {
    selected.value = undefined;
    data.value = await assistantRequest<Control>('control');
}
async function open() {
    if (!dialog.value?.open) dialog.value?.showModal();
    data.value = undefined;
    busy.value = true;
    notice.value = '';
    error.value = '';
    tab.value = 0;
    filter.value = '';
    try {
        await reload();
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}
function close() {
    if (!busy.value) {
        selected.value = undefined;
        dialog.value?.close();
    }
}
async function decide(approve: boolean) {
    const d = selected.value;
    if (
        !d ||
        busy.value ||
        d.state !== 'pending' ||
        (approve && !preview.value)
    )
        return;
    busy.value = true;
    error.value = '';
    notice.value = '';
    try {
        const response = await assistantRequest<{ message: string }>(
            approve ? 'confirm' : 'reject',
            approve
                ? { confirmed: true, token: preview.value?.token }
                : { confirmed: true, id: d.id, signature: d.signature },
        );
        activeReviews.delete(d.nonce);
        notice.value = response.message;
        await reload();
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        busy.value = false;
    }
}
defineExpose({ open });
</script>
<template>
    <dialog
        ref="dialog"
        aria-label="Quản trị Mầm"
        class="m-auto w-[min(560px,calc(100vw-20px))] max-w-none overflow-hidden rounded-2xl border border-border bg-card text-sm text-ink shadow-2xl backdrop:bg-black/35"
        @keydown.stop
        @cancel.prevent="close"
    >
        <div class="flex max-h-[min(760px,calc(100dvh-32px))] flex-col">
            <header
                class="flex shrink-0 items-center gap-3 border-b border-border bg-brand-tint px-4 py-3"
            >
                <AssistantFace avatar />
                <div class="grow">
                    <h2 class="font-semibold text-brand-strong">
                        Quản trị Mầm
                    </h2>
                    <p class="text-xs text-ink-3">
                        Hoạt động toàn CRM · 30 ngày
                    </p>
                </div>
                <button
                    aria-label="Đóng quản trị"
                    type="button"
                    @click="close"
                    :disabled="busy"
                    class="rounded-lg p-2 hover:bg-brand-soft"
                >
                    <IconX />
                </button>
            </header>
            <section
                class="space-y-4 overflow-y-auto overscroll-contain p-4 wrap-anywhere"
            >
                <p v-if="error" role="alert" class="text-red-700">
                    {{ error }}
                </p>
                <p
                    v-if="notice"
                    role="status"
                    class="rounded-lg bg-brand-tint p-3 text-brand-strong"
                >
                    {{ notice }}
                </p>
                <p v-if="busy" class="text-ink-3">Mầm đang đối chiếu…</p>
                <template v-if="data && !selected">
                    <div
                        v-if="data.usage"
                        class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                    >
                        <div
                            v-for="(value, name) in {
                                'Câu hỏi': data.usage.questions,
                                'Lượt gọi AI': data.usage.calls,
                                'Lượt lỗi': data.usage.errors,
                                'Trung bình': data.usage.seconds + ' giây',
                            }"
                            :key="name"
                            class="rounded-xl bg-subtle p-3"
                        >
                            <p class="text-xs text-ink-3">{{ name }}</p>
                            <strong class="text-lg tabular-nums">{{
                                value
                            }}</strong>
                        </div>
                    </div>
                    <nav
                        class="flex gap-1 rounded-xl bg-subtle p-1 text-[13px]"
                        aria-label="Mục quản trị Mầm"
                    >
                        <button
                            v-for="(label, i) in tabs"
                            type="button"
                            :key="label"
                            class="grow rounded-lg px-1 py-2"
                            :class="
                                tab === i
                                    ? 'bg-card font-semibold text-brand-strong shadow-sm'
                                    : 'text-ink-2'
                            "
                            :aria-pressed="tab === i"
                            @click="
                                tab = i;
                                notice = '';
                                error = '';
                            "
                        >
                            {{ label }}
                        </button>
                    </nav>
                    <div v-if="tab === 0" class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs text-ink-3"
                                >100 yêu cầu gần nhất của bạn · 90 ngày</span
                            >
                            <select
                                v-model="filter"
                                aria-label="Trạng thái duyệt"
                                class="rounded-lg border border-border bg-card p-2 text-xs"
                            >
                                <option value="">Tất cả</option>
                                <option
                                    v-for="(label, key) in states"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </div>
                        <p
                            v-if="!reviews.length"
                            class="py-4 text-center text-ink-3"
                        >
                            Chưa có yêu cầu nào ở mục này.
                        </p>
                        <div
                            v-for="item in reviews"
                            :key="item.id"
                            class="flex items-center gap-3 border-t border-border pt-3"
                        >
                            <div class="grow">
                                <div class="font-medium">{{ item.title }}</div>
                                <p class="text-xs text-ink-3">
                                    #{{ item.id }} · {{ item.time }}
                                </p>
                            </div>
                            <button
                                type="button"
                                v-if="item.state === 'pending'"
                                class="shrink-0 rounded-lg bg-brand px-3 py-2 text-xs font-medium text-white"
                                @click="
                                    selected = item;
                                    notice = '';
                                    error = '';
                                "
                            >
                                Xem lại
                            </button>
                            <span
                                v-else
                                class="shrink-0 text-xs"
                                :class="
                                    item.state === 'approved'
                                        ? 'text-brand-strong'
                                        : 'text-ink-3'
                                "
                                >{{ states[item.state] }}</span
                            >
                        </div>
                    </div>
                    <div v-else class="space-y-3">
                        <p class="text-xs leading-relaxed text-ink-3">
                            Trong 100 lượt hỏi gần nhất. Nhật ký không lưu tên
                            người hỏi hay nội dung chat.
                        </p>
                        <p
                            v-if="!traces.length"
                            class="py-4 text-center text-ink-3"
                        >
                            {{
                                tab === 2
                                    ? 'Chưa có góp ý.'
                                    : 'Chưa có lượt hỏi.'
                            }}
                        </p>
                        <div
                            v-for="(r, i) in traces"
                            :key="r.trace ?? i"
                            class="border-t border-border pt-3"
                        >
                            <div class="flex justify-between gap-2">
                                <span class="font-medium">{{
                                    steps[r.tool] ?? r.tool
                                }}</span
                                ><span
                                    class="shrink-0 text-xs"
                                    :class="
                                        r.failed
                                            ? 'text-red-700'
                                            : 'text-brand-strong'
                                    "
                                    >{{
                                        r.failed
                                            ? 'Lỗi'
                                            : r.rating
                                              ? data.ratings[r.rating]
                                              : 'Hoàn tất'
                                    }}</span
                                >
                            </div>
                            <p class="text-xs text-ink-3">
                                {{ r.day }} · {{ r.calls }} lượt AI ·
                                {{ r.elapsed_ms }} ms ·
                                {{ r.trace?.slice(0, 8) }}
                            </p>
                            <p v-if="r.steps" class="mt-1 text-xs text-ink-2">
                                {{ r.steps }}
                            </p>
                        </div>
                    </div>
                </template>
                <div v-else-if="selected" class="space-y-3">
                    <h3 class="font-semibold">
                        {{ selected.title }} · #{{ selected.id }}
                    </h3>
                    <div
                        v-if="preview"
                        class="space-y-2 rounded-xl bg-brand-tint p-3"
                    >
                        <p v-for="(item, i) in preview.summary" :key="i">
                            {{ item }}
                        </p>
                        <template v-if="preview.sample"
                            ><strong
                                >Bản mẫu · {{ preview.sample.title }}</strong
                            >
                            <p
                                v-for="item in [
                                    ...preview.sample.lines,
                                    ...preview.sample.alerts,
                                ]"
                                :key="item"
                            >
                                {{ item }}
                            </p></template
                        >
                    </div>
                    <p v-else>
                        Bản chi tiết chỉ hiện trong biểu mẫu gốc để bảo vệ dữ
                        liệu. Bạn có thể hủy yêu cầu này hoặc mở lại biểu mẫu để
                        duyệt.
                    </p>
                    <p class="text-xs text-ink-3">
                        Yêu cầu lúc {{ selected.time }}. Hủy sẽ vô hiệu hóa bản
                        xác nhận của yêu cầu này.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="mr-auto rounded-lg border border-border px-3 py-2"
                            :disabled="busy"
                            @click="
                                selected = undefined;
                                error = '';
                            "
                        >
                            Quay lại
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-red-200 px-3 py-2 text-red-700"
                            :disabled="busy"
                            @click="decide(false)"
                        >
                            Xác nhận hủy
                        </button>
                        <button
                            v-if="preview"
                            type="button"
                            class="rounded-lg bg-brand px-3 py-2 text-white"
                            :disabled="busy"
                            @click="decide(true)"
                        >
                            Xác nhận thực hiện
                        </button>
                    </div>
                </div>
            </section>
        </div>
    </dialog>
</template>
