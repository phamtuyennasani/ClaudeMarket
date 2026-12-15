<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import DetailList from '@/components/crm/DetailList.vue';
import Modal from '@/components/crm/Modal.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { dateTime, phone } from '@/lib/format';
import { IconAlert } from '@/lib/icons';
import type { AccountRow } from '@/types';

// H16 và H21 Khóa tài khoản nhân viên vựa hoặc nhân viên thương lái.
const props = defineProps<{
    open: boolean;
    account: AccountRow | null;
    /** Đường dẫn khóa tài khoản. */
    url: string;
    kind: 'stall' | 'team';
}>();

const emit = defineEmits<{ close: [] }>();
const page = usePage();
const action = useAction();

watch(
    () => props.open,
    (open) => open && action.clear(),
);

const rows = computed(() => {
    const account = props.account;

    if (!account) {
        return [];
    }

    const lastLogin = {
        label: 'Đăng nhập gần nhất',
        value: account.last_login_at
            ? [dateTime(account.last_login_at), account.last_login_device]
                  .filter(Boolean)
                  .join(', ')
            : 'Chưa đăng nhập lần nào',
    };

    if (props.kind === 'stall') {
        return [
            { label: 'Vựa', value: account.stall?.name ?? null },
            { label: 'Số điện thoại', value: phone(account.phone) },
            lastLogin,
        ];
    }

    const stalls = page.props.auth.stalls ?? [];
    const scope =
        account.stall_scope === 'selected'
            ? (account.stall_ids ?? [])
                  .map((id) => stalls.find((stall) => stall.id === id)?.name)
                  .filter(Boolean)
                  .join(', ') || 'Chưa gán vựa nào'
            : 'Tất cả vựa';

    return [
        {
            label: 'Quyền',
            value: account.summary
                ? `${account.template_label ?? 'Tùy chỉnh'}, ${account.summary.act} mục được thao tác`
                : (account.template_label ?? null),
        },
        { label: 'Phạm vi vựa', value: scope },
        lastLogin,
    ];
});

function submit() {
    action.run('post', props.url, {}, () => emit('close'));
}
</script>

<template>
    <Modal
        :open="open"
        :title="account ? `Khóa tài khoản ${account.name}?` : 'Khóa tài khoản'"
        :width="480"
        :busy="action.busy.value"
        @close="emit('close')"
    >
        <div v-if="account" class="flex flex-col gap-3.5">
            <div
                v-if="action.message.value"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ action.message.value }}</span>
            </div>
            <DetailList :rows="rows" />
            <div class="crm-note crm-note-warn">
                <IconAlert />
                <span v-if="kind === 'stall'">
                    Tài khoản bị đăng xuất khỏi mọi thiết bị và không đăng nhập
                    lại được. Lịch sử thao tác của nhân viên vẫn giữ. Mở khóa
                    lại được bất cứ lúc nào.
                </span>
                <span v-else>
                    Tài khoản bị đăng xuất khỏi CRM và không đăng nhập lại được.
                    Quyền đã cấp và lịch sử thao tác vẫn giữ. Mở khóa lại được
                    bất cứ lúc nào.
                </span>
            </div>
        </div>

        <template #footer>
            <button
                type="button"
                class="crm-btn crm-btn-secondary"
                :disabled="action.busy.value"
                @click="emit('close')"
            >
                Hủy
            </button>
            <button
                type="button"
                class="crm-btn crm-btn-danger"
                :disabled="action.busy.value"
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Khóa tài khoản
            </button>
        </template>
    </Modal>
</template>
