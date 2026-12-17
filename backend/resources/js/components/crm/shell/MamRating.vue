<script setup lang="ts">
import { ref } from 'vue';
import { assistantRequest } from './assistantDraft';
const props = defineProps<{ token: string }>();
const opened = ref(false),
    pending = ref(false),
    rating = ref(''),
    done = ref(''),
    error = ref('');
async function send() {
    if (!rating.value || pending.value) return;
    pending.value = true;
    error.value = '';
    try {
        const r = await assistantRequest<{ message: string }>('rate', {
            token: props.token,
            rating: rating.value,
        });
        done.value = r.message;
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        pending.value = false;
    }
}
</script>
<template>
    <div class="mt-1.5 pl-1 text-xs text-ink-3">
        <p v-if="done" role="status">{{ done }}</p>
        <button
            v-else-if="!opened"
            type="button"
            @click="opened = true"
            class="py-1 hover:text-brand-strong"
        >
            Góp ý câu trả lời
        </button>
        <div
            v-else
            class="space-y-2 rounded-xl border border-border bg-card p-2"
        >
            <p>Chỉ gửi mức đánh giá, không kèm tin nhắn.</p>
            <div class="flex flex-wrap items-center gap-2">
                <select
                    aria-label="Đánh giá câu trả lời"
                    class="min-w-0 rounded-lg border border-border bg-card p-2 text-ink"
                    v-model="rating"
                >
                    <option value="">Chọn góp ý</option>
                    <option value="helpful">Hữu ích</option>
                    <option value="wrong_data">Sai số liệu</option>
                    <option value="wrong_tool">Hiểu sai yêu cầu</option>
                    <option value="incomplete">Thiếu thông tin</option>
                </select>
                <button
                    @click="send"
                    type="button"
                    :disabled="pending || !rating"
                    class="rounded-lg bg-brand px-3 py-2 text-white disabled:opacity-50"
                >
                    Gửi
                </button>
                <button
                    @click="opened = false"
                    type="button"
                    :disabled="pending"
                >
                    Hủy
                </button>
            </div>
            <p v-if="error" role="alert">{{ error }}</p>
        </div>
    </div>
</template>
