<script lang="ts">
export type ReportAiStatus = {
    base_url: string;
    model: string;
    configured: boolean;
};
</script>
<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { confirm } from '@/composables/useConfirm';
import { IconLock } from '@/lib/icons';
import { xsrfToken } from '@/lib/push';

const page = usePage();
const props = defineProps<{ status: ReportAiStatus }>();
const active = ref(props.status);
const url = ref(props.status.base_url);
const model = ref(props.status.model);
const key = ref('');
const busy = ref('');
const message = ref('');
const failed = ref(false);
async function submit(mode: 'test' | 'save' | 'disconnect') {
    if (busy.value) return;
    if (
        mode === 'disconnect' &&
        !(await confirm({
            title: 'Ngắt kết nối AI?',
            body: 'Khóa đã lưu sẽ bị xóa. Trợ lý dừng tra cứu cho đến khi kết nối lại.',
            confirmText: 'Ngắt kết nối',
            tone: 'yellow',
        }))
    )
        return;
    busy.value = mode;
    failed.value = false;
    message.value = '';
    try {
        const response = await fetch('/settings/ai', {
            method: mode === 'disconnect' ? 'DELETE' : 'POST',
            credentials: 'same-origin',
            headers: {
                'X-XSRF-TOKEN': xsrfToken(),
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body:
                mode === 'disconnect'
                    ? undefined
                    : JSON.stringify({
                          base_url: url.value.trim(),
                          model: model.value.trim(),
                          api_key: key.value.trim() || null,
                          save: mode === 'save',
                      }),
        });
        const data = await response.json();
        if (!response.ok) {
            failed.value = true;
            message.value =
                data.errors?.base_url?.[0] ??
                data.errors?.api_key?.[0] ??
                data.errors?.model?.[0] ??
                ([422, 502, 503].includes(response.status)
                    ? data.message
                    : response.status === 429
                      ? 'Đã hết lượt thử trong phút này. Vui lòng thử lại sau.'
                      : 'Không thể cập nhật. Hãy kiểm tra phiên đăng nhập.');
            return;
        }
        if (mode === 'test') {
            message.value =
                'Mô hình đã chọn đúng công cụ báo cáo. Cấu hình chưa thay đổi.';
            return;
        }
        key.value = '';
        active.value = data;
        url.value = data.base_url;
        model.value = data.model;
        message.value =
            mode === 'save'
                ? 'Đã kết nối. Mở bong bóng để trò chuyện với trợ lý.'
                : 'Đã ngắt kết nối AI.';
        router.reload({ only: ['auth', 'reportAi'] });
    } catch {
        failed.value = true;
        message.value =
            'Không liên lạc được với CRM. Hãy tải lại trang và kiểm tra kết nối.';
    } finally {
        busy.value = '';
    }
}
</script>
<template>
    <section id="ai" class="crm-panel scroll-mt-20">
        <header
            class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3.5"
        >
            <h2 class="crm-panel-title">
                {{ page.props.auth.features.assistant_name }} · Trợ lý AI
            </h2>
            <span
                class="inline-flex items-center gap-1.5 text-xs font-medium"
                :class="active.configured ? 'text-brand-strong' : 'text-ink-3'"
            >
                <span
                    class="size-2 rounded-full"
                    :class="active.configured ? 'bg-brand' : 'bg-ink-3'"
                />
                {{ active.configured ? 'Đã cấu hình' : 'Chưa kết nối' }}
            </span>
        </header>
        <form
            class="space-y-4 px-5 py-4 text-sm"
            autocomplete="off"
            @submit.prevent="submit('save')"
        >
            <p class="leading-relaxed text-ink-2">
                Dùng dịch vụ tương thích OpenAI Chat Completions có hỗ trợ gọi
                công cụ. Để đọc phiếu, model cần hỗ trợ cả ảnh. Nhà cung cấp
                nhận tin nhắn, ảnh bạn chọn gửi, tối đa 3 lượt chat gần nhất và
                bộ lọc cần thiết.
                <template v-if="page.props.auth.features.mam_v21"
                    >Khi tìm nguyên nhân, AI nhận thêm xu hướng, mức biến động,
                    tình trạng tồn và nợ cùng mã vựa tạm để chọn bước tiếp theo.
                    AI chỉ biết loại quy tắc đã lưu. </template
                ><template v-if="page.props.auth.features.mam_brief"
                    >Để viết nhận xét, AI nhận thêm số liệu chọn lọc từ tối đa 4
                    dòng mỗi bảng, như doanh thu, lượng bán, tồn và dư nợ. CRM
                    thay tên khách, nhà cung cấp, mặt hàng và vựa bằng mã tạm.
                    Mỗi nhận xét có thể thêm một lượt gọi AI. </template
                ><template v-if="page.props.auth.features.mam_knowledge"
                    >Mầm có thể gửi đoạn hướng dẫn chuẩn đi kèm CRM cho AI diễn
                    giải. Nội dung thư viện bạn thêm được tra cứu tại CRM. </template
                ><template v-if="page.props.auth.features.mam_schedules"
                    >Bản tin và cảnh báo đã duyệt chạy tại CRM, không tốn lượt
                    AI theo lịch. </template
                ><template v-if="page.props.auth.features.mam_history"
                    >Lịch sử được mã hóa theo tài khoản, giữ 40 lượt gần nhất
                    trong mỗi cuộc trò chuyện trong 90 ngày kể từ lần cập nhật
                    cuối. Chat riêng tư không lưu lịch sử. </template
                >Chỉ chủ CRM có thể xác nhận thay đổi nghiệp vụ sau khi xem lại.
            </p>
            <fieldset
                :disabled="!!busy"
                class="grid gap-4 lg:grid-cols-[1.45fr_1fr_1fr]"
            >
                <label
                    class="grid content-start gap-1.5 text-[13px] font-medium"
                >
                    Base URL
                    <input
                        v-model="url"
                        class="crm-input w-full"
                        type="url"
                        required
                        maxlength="500"
                        placeholder="https://api.example.com/v1"
                        autocapitalize="off"
                        spellcheck="false"
                    />
                    <span class="text-xs font-normal text-ink-3"
                        >CRM tự thêm /chat/completions.</span
                    >
                </label>
                <label
                    class="grid content-start gap-1.5 text-[13px] font-medium"
                >
                    API key
                    <input
                        v-model="key"
                        class="crm-input w-full"
                        type="password"
                        maxlength="4096"
                        autocomplete="new-password"
                        :placeholder="
                            active.configured && url === active.base_url
                                ? 'Để trống để giữ khóa'
                                : 'Nhập khóa API'
                        "
                    />
                    <span
                        class="inline-flex items-center gap-1 text-xs font-normal text-ink-3"
                        ><IconLock class="size-3.5" /> Mã hóa trên máy chủ</span
                    >
                </label>
                <label
                    class="grid content-start gap-1.5 text-[13px] font-medium"
                >
                    Model
                    <input
                        v-model="model"
                        class="crm-input w-full"
                        required
                        maxlength="150"
                        placeholder="Tên model của dịch vụ"
                        spellcheck="false"
                        autocapitalize="off"
                    />
                    <span class="text-xs font-normal text-ink-3"
                        >Dùng đúng mã model của nhà cung cấp.</span
                    >
                </label>
            </fieldset>
            <p
                v-if="message"
                role="status"
                class="text-[13px] font-medium"
                :class="failed ? 'text-danger-fg' : 'text-brand-strong'"
            >
                {{ message }}
            </p>
            <div class="flex flex-wrap items-center gap-2.5">
                <p class="grow text-xs text-ink-3">
                    Mỗi lần thử hoặc lưu sẽ gửi một câu hỏi mẫu và có thể phát
                    sinh phí API.
                </p>
                <button
                    v-if="active.configured"
                    type="button"
                    class="crm-btn crm-btn-secondary"
                    :disabled="!!busy"
                    @click="submit('disconnect')"
                >
                    Ngắt kết nối
                </button>
                <button
                    type="button"
                    class="crm-btn crm-btn-secondary"
                    :disabled="!!busy"
                    @click="submit('test')"
                >
                    {{ busy === 'test' ? 'Đang thử…' : 'Thử kết nối' }}
                </button>
                <button
                    type="submit"
                    class="crm-btn crm-btn-primary"
                    :disabled="!!busy"
                >
                    {{ busy === 'save' ? 'Đang kiểm tra…' : 'Kiểm tra và lưu' }}
                </button>
            </div>
        </form>
    </section>
</template>
