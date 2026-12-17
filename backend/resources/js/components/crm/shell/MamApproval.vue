<script setup lang="ts">
import { nextTick, ref } from 'vue';
import { assistantRequest } from './assistantDraft';
const props = defineProps<{
    tool: string;
    values: object;
    confirmLabel: string;
    danger?: boolean;
}>();
const emit = defineEmits<{
    done: [message: string];
    cancel: [];
    pending: [value: boolean];
}>();
const pending = ref(false),
    error = ref('');
const preview = ref<{
    token: string;
    summary: string[];
    sample?: {
        title: string;
        lines: string[];
        alerts: string[];
        as_of: string;
    };
}>();
const top = ref<HTMLElement>();
async function submit() {
    if (pending.value) return;
    error.value = '';
    pending.value = true;
    emit('pending', true);
    try {
        if (!preview.value) {
            preview.value = await assistantRequest('review', {
                tool: props.tool,
                nonce: crypto.randomUUID(),
                values: props.values,
            });
            await nextTick();
            top.value?.scrollIntoView({ block: 'start' });
        } else {
            const answer = await assistantRequest<{ message: string }>(
                'confirm',
                { token: preview.value.token, confirmed: true },
            );
            emit('done', answer.message);
        }
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Bạn thử lại nhé.';
    } finally {
        pending.value = false;
        emit('pending', false);
    }
}
function back() {
    error.value = '';
    if (preview.value) preview.value = undefined;
    else emit('cancel');
}
</script>
<template>
    <div ref="top" class="space-y-3">
        <div
            v-if="preview"
            class="space-y-2.5 rounded-xl border border-brand-line bg-brand-tint p-3 text-ink"
        >
            <h3 class="font-semibold text-brand-strong">
                Xem lại trước khi xác nhận
            </h3>
            <p
                v-for="(line, i) in preview.summary"
                :key="i"
                class="wrap-anywhere whitespace-pre-wrap"
            >
                {{ line }}
            </p>
            <div
                v-if="preview.sample"
                class="space-y-1.5 rounded-lg border border-border bg-card p-3 text-[13px]"
            >
                <p class="font-semibold">
                    Bản tin mẫu · {{ preview.sample.as_of }}
                </p>
                <p class="text-xs text-ink-3">{{ preview.sample.title }}</p>
                <p v-for="line in preview.sample.lines" :key="line">
                    {{ line }}
                </p>
                <p
                    class="font-semibold text-amber-800"
                    v-for="line in preview.sample.alerts"
                    :key="line"
                >
                    {{ line }}
                </p>
                <p class="pt-1 text-xs text-ink-3">
                    Số liệu được tính lại lúc chạy. Chưa gửi thông báo.
                </p>
            </div>
            <p class="text-xs text-ink-3">Bản xem trước có hiệu lực 10 phút.</p>
        </div>
        <fieldset v-else class="min-w-0 space-y-3" :disabled="pending">
            <slot />
        </fieldset>
        <p v-if="error" role="alert" class="whitespace-pre-wrap text-red-700">
            {{ error }}
        </p>
        <div class="flex items-center justify-between gap-2">
            <button
                type="button"
                :disabled="pending"
                class="rounded-lg border border-border px-3 py-2 hover:bg-subtle"
                @click="back"
            >
                {{ preview ? 'Quay lại' : 'Hủy' }}
            </button>
            <button
                v-if="preview"
                key="confirm"
                type="button"
                :disabled="pending"
                class="rounded-lg px-3 py-2 font-medium text-white disabled:opacity-50"
                :class="danger ? 'bg-red-700' : 'bg-brand hover:bg-brand-hover'"
                @click="submit"
            >
                {{ pending ? 'Đang thực hiện…' : confirmLabel }}
            </button>
            <button
                v-else
                key="review"
                type="button"
                :disabled="pending"
                class="rounded-lg bg-brand px-3 py-2 font-medium text-white hover:bg-brand-hover disabled:opacity-50"
                @click="submit"
            >
                {{ pending ? 'Đang kiểm tra…' : 'Xem lại' }}
            </button>
        </div>
    </div>
</template>
