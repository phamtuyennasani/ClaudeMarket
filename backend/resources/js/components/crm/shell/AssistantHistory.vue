<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import {
    IconHistory,
    IconLeft,
    IconLock,
    IconRight,
    IconSearch,
} from '@/lib/icons';
import { fold } from '@/lib/format';
import { assistantRequest } from './assistantDraft';

type Row = {
    id: string;
    title: string;
    preview: string;
    at: string;
    count: number;
};
export type ReopenedThread = {
    thread: string;
    context: string;
    turns: { question: string; message: string; at: string }[];
};
const props = defineProps<{ active?: string; unsaved: boolean }>();
const emit = defineEmits<{
    close: [];
    resume: [thread: ReopenedThread];
    privateChat: [];
}>();
const rows = ref<Row[]>([]);
const search = ref('');
const busy = ref(true);
const error = ref('');
const pending = ref<Row | 'private'>();
const shown = computed(() =>
    rows.value.filter((row) =>
        fold(row.title + ' ' + row.preview).includes(fold(search.value.trim())),
    ),
);

async function load() {
    busy.value = true;
    error.value = '';
    try {
        rows.value = (await assistantRequest<{ rows: Row[] }>('history')).rows;
    } catch {
        error.value = 'Mình chưa tải được lịch sử. Bạn thử lại nhé.';
    } finally {
        busy.value = false;
    }
}
async function choose(row: Row | 'private', confirmed = false) {
    if (busy.value) return;
    if (row !== 'private' && row.id === props.active) {
        emit('close');
        return;
    }
    if (props.unsaved && !confirmed) {
        pending.value = row;
        return;
    }
    pending.value = undefined;
    if (row === 'private') {
        emit('privateChat');
        return;
    }
    busy.value = true;
    try {
        emit(
            'resume',
            await assistantRequest<ReopenedThread>('history/' + row.id),
        );
    } catch {
        error.value =
            'Cuộc trò chuyện không còn khả dụng. Bạn tải lại danh sách nhé.';
    } finally {
        busy.value = false;
    }
}
onMounted(load);
</script>

<template>
    <section class="flex min-h-0 grow flex-col" aria-label="Lịch sử trò chuyện">
        <div class="space-y-3 border-b border-border bg-card px-4 py-3">
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="-ml-1 grid size-8 place-items-center rounded-full hover:bg-subtle"
                    aria-label="Quay lại cuộc trò chuyện"
                    @click="emit('close')"
                >
                    <IconLeft class="size-5" />
                </button>
                <h3 class="grow text-base font-semibold">Lịch sử trò chuyện</h3>
                <button
                    type="button"
                    class="flex items-center gap-1.5 rounded-lg bg-brand-tint px-2 py-2 text-xs font-semibold text-brand-strong hover:bg-brand-soft"
                    :disabled="busy"
                    @click="choose('private')"
                >
                    <IconLock class="size-3.5" />Chat riêng tư
                </button>
            </div>
            <label
                class="flex items-center gap-2 rounded-xl border border-border bg-canvas px-3 focus-within:ring-2 focus-within:ring-brand"
            >
                <IconSearch class="text-ink-3" />
                <input
                    v-model="search"
                    type="search"
                    placeholder="Tìm trong các cuộc trò chuyện gần đây"
                    aria-label="Tìm cuộc trò chuyện"
                    class="min-w-0 grow bg-transparent py-2.5 outline-none"
                />
            </label>
        </div>
        <div
            class="min-h-0 grow overflow-y-auto overscroll-contain px-3 py-2"
            :aria-busy="busy"
        >
            <div
                v-if="pending"
                class="space-y-3 rounded-xl border border-border bg-card p-4"
            >
                <h4 class="font-semibold">Chuyển cuộc trò chuyện?</h4>
                <p class="text-ink-2">
                    Nội dung đang soạn sẽ mất. Mầm chưa thực hiện thay đổi nào.
                </p>
                <div class="flex gap-3">
                    <button
                        type="button"
                        class="rounded-lg bg-brand px-3 py-2 font-semibold text-white"
                        @click="choose(pending, true)"
                    >
                        Chuyển cuộc trò chuyện</button
                    ><button type="button" @click="pending = undefined">
                        Ở lại
                    </button>
                </div>
            </div>
            <p
                v-else-if="busy"
                role="status"
                class="p-5 text-center text-ink-3"
            >
                Đang mở lịch sử…
            </p>
            <div v-else-if="error" role="alert" class="space-y-2 p-4">
                {{ error }}
                <button
                    type="button"
                    class="font-medium text-brand-strong"
                    @click="load"
                >
                    Tải lại
                </button>
            </div>
            <div
                v-else-if="!shown.length"
                class="flex flex-col items-center gap-2 px-6 py-10 text-center"
            >
                <IconHistory class="mb-2 size-7 text-brand-strong" />
                <p class="font-semibold">
                    {{
                        search
                            ? 'Không tìm thấy cuộc trò chuyện'
                            : 'Chưa có cuộc trò chuyện nào'
                    }}
                </p>
                <p class="text-[13px] leading-relaxed text-ink-3">
                    {{
                        search
                            ? 'Thử một tên hoặc từ khóa khác nhé.'
                            : 'Khi bạn hỏi Mầm, lời đáp ngắn sẽ xuất hiện ở đây để bạn có thể hỏi tiếp.'
                    }}
                </p>
            </div>
            <button
                v-for="row in !pending && !busy && !error ? shown : []"
                :key="row.id"
                type="button"
                :class="row.id === active ? 'bg-brand-tint' : 'hover:bg-card'"
                class="mb-1 flex w-full items-center gap-2 rounded-xl px-3 py-3 text-left transition-colors focus-visible:outline-brand"
                @click="choose(row)"
            >
                <span class="min-w-0 grow space-y-1">
                    <span class="block truncate font-semibold">{{
                        row.title
                    }}</span>
                    <span
                        class="line-clamp-2 text-[13px] leading-relaxed wrap-anywhere text-ink-2"
                        >{{ row.preview }}</span
                    >
                    <span class="block text-xs text-ink-3 tabular-nums"
                        ><span
                            v-if="row.id === active"
                            class="font-semibold text-brand-strong"
                            >Đang mở · </span
                        >{{ row.at }} · {{ row.count }} lượt</span
                    >
                </span>
                <IconRight class="text-ink-3" />
            </button>
        </div>
        <p
            class="border-t border-border bg-card px-4 py-3 text-xs leading-relaxed text-ink-3"
        >
            Chỉ bạn xem được 50 cuộc trò chuyện gần nhất. Mỗi cuộc giữ tối đa 40
            lượt trong 90 ngày kể từ lần cập nhật cuối. Ảnh và bản soạn không
            lưu ở đây.
        </p>
    </section>
</template>
