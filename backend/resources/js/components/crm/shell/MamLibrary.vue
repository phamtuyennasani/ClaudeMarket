<script setup lang="ts">
import { computed, ref } from 'vue';
import { fold } from '@/lib/format';
import { IconPlus, IconX } from '@/lib/icons';
import { assistantRequest } from './assistantDraft';
import MamApproval from './MamApproval.vue';
import AssistantFace from './AssistantFace.vue';
type DocumentRow = {
    id: number | null;
    title: string;
    body: string;
    audience: string;
    version: number;
};
type Editable = Pick<DocumentRow, 'title' | 'body' | 'audience'> & {
    id?: number;
    version?: number;
};
defineProps<{ owner: boolean }>();
const dialog = ref<HTMLDialogElement>(),
    items = ref<DocumentRow[]>([]),
    topics = ref<Record<string, string>>({});
const edit = ref<Editable>(),
    remove = ref(false),
    loading = ref(false),
    pending = ref(false);
const error = ref(''),
    query = ref(''),
    notice = ref('');
const displayed = computed(() =>
    items.value.filter((item) =>
        fold(item.title + ' ' + item.body).includes(fold(query.value.trim())),
    ),
);
async function open(message = '') {
    edit.value = undefined;
    error.value = '';
    notice.value = message;
    query.value = '';
    items.value = [];
    loading.value = true;
    if (!dialog.value?.open) dialog.value?.showModal();
    try {
        const data = await assistantRequest<{
            topics: Record<string, string>;
            documents: DocumentRow[];
        }>('library');
        items.value = data.documents;
        topics.value = data.topics;
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        loading.value = false;
    }
}
function start(item?: DocumentRow, drop = false) {
    error.value = '';
    notice.value = '';
    remove.value = drop;
    edit.value = item?.id
        ? { ...item, id: item.id }
        : { title: '', body: '', audience: 'owner' };
}
const reading = ref(false);
async function importText(e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.item(0);
    input.value = '';
    const active = edit.value;
    if (!active || !file) return;
    error.value = '';
    reading.value = true;
    const previous = active.body;
    try {
        const { readMamFile } = await import('./mamFile');
        const body = await readMamFile(file);
        if (edit.value !== active || active.body !== previous) return;
        active.body = body;
        if (!active.title)
            active.title = file.name.replace(/\.\w+$/, '').slice(0, 120);
        notice.value =
            'Đã trích chữ trên thiết bị. Bạn kiểm tra lại nội dung và quyền xem trước khi lưu nhé.';
    } catch (e) {
        if (edit.value === active)
            error.value =
                e instanceof Error && /^[À-ỹA-Z][^]*[đạệớữ]/u.test(e.message)
                    ? e.message
                    : 'Mình chưa đọc được tệp. Kiểm tra định dạng và gỡ mật khẩu bảo vệ nếu có nhé.';
    } finally {
        reading.value = false;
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
        aria-label="Tài liệu của Mầm"
        class="m-auto w-[min(512px,calc(100vw-20px))] max-w-none overflow-hidden rounded-2xl border border-border bg-card text-sm text-ink shadow-2xl backdrop:bg-black/35"
        @keydown.stop
        @paste.stop
        @cancel.prevent="close"
    >
        <div class="flex max-h-[min(710px,calc(100dvh-40px))] flex-col">
            <header
                class="flex shrink-0 items-center gap-3 border-b border-border bg-brand-tint px-4 py-3"
            >
                <AssistantFace avatar />
                <div class="grow">
                    <h2 class="text-base font-semibold text-brand-strong">
                        Tài liệu của Mầm
                    </h2>
                    <p class="text-xs text-ink-2">
                        Hướng dẫn CRM và quy trình nội bộ
                    </p>
                </div>
                <button
                    type="button"
                    :disabled="pending"
                    aria-label="Đóng tài liệu"
                    class="rounded-lg p-2 hover:bg-brand-soft"
                    @click="close"
                >
                    <IconX />
                </button>
            </header>
            <div
                class="min-h-0 space-y-3 overflow-auto overscroll-contain p-4 leading-relaxed wrap-anywhere"
            >
                <p v-if="error" role="alert" class="text-red-700">
                    {{ error }}
                </p>
                <p
                    v-if="notice"
                    role="status"
                    class="rounded-lg bg-brand-tint p-2 text-brand-strong"
                >
                    {{ notice }}
                </p>
                <MamApproval
                    v-if="edit"
                    tool="mam_document"
                    :danger="remove"
                    :values="
                        remove
                            ? {
                                  id: edit.id,
                                  version: edit.version,
                                  remove: true,
                              }
                            : edit
                    "
                    :confirm-label="remove ? 'Xác nhận xóa' : 'Xác nhận lưu'"
                    @done="open"
                    @cancel="
                        edit = undefined;
                        error = '';
                    "
                    @pending="pending = $event"
                >
                    <template v-if="remove"
                        ><h3 class="font-semibold">
                            Xóa tài liệu “{{ edit.title }}”?
                        </h3>
                        <p>
                            Khi bạn xác nhận, Mầm sẽ ngừng tra cứu tài liệu này.
                        </p></template
                    >
                    <template v-else>
                        <label class="block"
                            >Tên tài liệu<input
                                v-model.trim="edit.title"
                                class="mt-1 block w-full rounded-lg border border-border bg-card p-2"
                                maxlength="120"
                                placeholder="Ví dụ Quy trình nhận hàng buổi sáng"
                        /></label>
                        <label class="block"
                            >Ai được xem<select
                                v-model="edit.audience"
                                class="mt-1 block w-full rounded-lg border border-border bg-card p-2"
                            >
                                <option
                                    v-for="(topic, k) in topics"
                                    :key="k"
                                    :value="k"
                                >
                                    {{
                                        k === 'owner'
                                            ? topic
                                            : 'Người có quyền xem ' + topic
                                    }}
                                </option>
                            </select></label
                        >
                        <label class="block"
                            >Nội dung hướng dẫn<textarea
                                v-model="edit.body"
                                rows="8"
                                maxlength="16000"
                                class="mt-1 block w-full rounded-lg border border-border bg-card p-2"
                                placeholder="Dùng dòng trống để tách từng phần, ## để đặt tiêu đề."
                            />
                        </label>
                        <label class="block text-xs text-ink-2"
                            >{{
                                reading
                                    ? 'Mầm đang đọc tệp…'
                                    : 'Đọc PDF, Word (.docx), .md hoặc .txt để thay nội dung trên'
                            }}<input
                                type="file"
                                accept=".txt,.md,.pdf,.docx"
                                :disabled="reading"
                                class="mt-1 block w-full text-xs file:mr-2 file:rounded-md file:bg-brand-tint file:px-2 file:py-1.5 file:text-brand-strong"
                                @change="importText"
                        /></label>
                        <p class="text-xs text-ink-3">
                            Tối đa 10 MB và 16.000 ký tự. PDF cần có lớp văn
                            bản. Chỉ lấy chữ, có thể mất bố cục và bảng. Mầm tra
                            nội dung nội bộ tại CRM. Quyền chia sẻ áp dụng cho
                            toàn bộ tài liệu. Chỉ nhập quy trình chung, tránh
                            thông tin riêng của từng vựa.
                        </p>
                    </template>
                </MamApproval>
                <template v-else>
                    <div class="flex items-center gap-2">
                        <input
                            v-model="query"
                            type="search"
                            placeholder="Tìm trong tài liệu"
                            aria-label="Tìm trong tài liệu"
                            class="min-w-0 grow rounded-lg border border-border bg-subtle p-2"
                        />
                        <button
                            v-if="owner && !loading"
                            type="button"
                            class="flex items-center gap-1 rounded-lg bg-brand px-3 py-2 font-medium text-white hover:bg-brand-hover"
                            @click="start()"
                        >
                            <IconPlus class="size-4" />Thêm tài liệu
                        </button>
                    </div>
                    <p v-if="loading">Đang tải tài liệu…</p>
                    <p v-else-if="!displayed.length && !error">
                        Chưa tìm thấy tài liệu phù hợp.
                    </p>
                    <details
                        v-for="item in displayed"
                        :key="item.id ?? item.audience"
                        class="rounded-xl border border-border bg-card px-3 py-2.5"
                    >
                        <summary class="cursor-pointer font-medium">
                            {{ item.title
                            }}<span
                                class="mt-1 block text-xs font-normal text-ink-3"
                                >{{ item.id ? 'Nội bộ' : 'Hướng dẫn CRM' }} ·
                                Bản {{ item.version }} ·
                                {{ topics[item.audience] }}</span
                            >
                        </summary>
                        <div class="mt-3 space-y-2 border-t border-border pt-2">
                            <p
                                v-for="(line, n) in item.body
                                    .split(/\r?\n/)
                                    .filter(Boolean)"
                                :key="n"
                                :class="{
                                    'font-semibold text-brand-strong':
                                        line.startsWith('#'),
                                }"
                            >
                                {{ line.replace(/^#+\s*/, '') }}
                            </p>
                        </div>
                        <div
                            v-if="owner && item.id"
                            class="mt-3 flex gap-3 border-t border-border pt-2"
                        >
                            <button
                                type="button"
                                class="font-semibold text-brand-strong"
                                @click="start(item)"
                            >
                                Chỉnh sửa</button
                            ><button
                                type="button"
                                class="ml-auto text-red-700"
                                @click="start(item, true)"
                            >
                                Xóa tài liệu
                            </button>
                        </div>
                    </details>
                </template>
            </div>
        </div>
    </dialog>
</template>
