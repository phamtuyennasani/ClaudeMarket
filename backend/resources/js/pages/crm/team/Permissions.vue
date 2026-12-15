<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import Banner from '@/components/crm/Banner.vue';
import DetailList from '@/components/crm/DetailList.vue';
import Field from '@/components/crm/Field.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Segmented from '@/components/crm/Segmented.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { useCrumbs } from '@/composables/useCrumbs';
import { dateTime, phone } from '@/lib/format';
import { IconAlert, IconCheck, IconShield } from '@/lib/icons';
import type { AccountRow } from '@/types';

// T27 Phân quyền một nhân viên thương lái: phạm vi vựa, quyền giá vốn và mức quyền từng chức năng.
type Feature = {
    key: string;
    group: string;
    label: string;
    desc: string;
    max: number;
    needs_cost: boolean;
};

const props = defineProps<{
    member: AccountRow;
    levels: Record<string, number>;
    can_view_cost: boolean;
    stall_scope: 'all' | 'selected';
    stall_ids: number[];
    features: Feature[];
    templates: {
        key: string;
        label: string;
        can_view_cost: boolean;
        levels: Record<string, number>;
    }[];
    stalls: { id: number; code: string; name: string; is_active: boolean }[];
}>();

useCrumbs(() => [
    { title: 'Hệ thống' },
    { title: 'Nhân viên thương lái', href: '/team' },
    { title: props.member.name },
]);

const action = useAction();
const accountAction = useAction();

const form = reactive({
    levels: { ...props.levels } as Record<string, number>,
    cost: props.can_view_cost,
    scope: props.stall_scope,
    stall_ids: [...props.stall_ids],
});

const account = reactive({
    name: props.member.name,
    phone: props.member.phone ?? '',
});

watch(
    () => props.member,
    (member) => {
        account.name = member.name;
        account.phone = member.phone ?? '';
    },
);

const accountChanged = computed(
    () =>
        account.name.trim() !== props.member.name ||
        account.phone.trim() !== (props.member.phone ?? ''),
);

/** Họ tên và số điện thoại lưu cùng nút Lưu quyền, qua đường dẫn riêng của tài khoản. */
function saveAccount(then?: () => void) {
    accountAction.run(
        'put',
        `/team/${props.member.id}`,
        {
            name: account.name.trim(),
            phone: account.phone.trim(),
        },
        then,
    );
}

/** Mức quyền thực tế: mục cần giá vốn về 0 khi tắt quyền giá vốn, và không vượt mức tối đa của mục. */
function level(feature: Feature): number {
    if (feature.needs_cost && !form.cost) {
        return 0;
    }

    return Math.min(form.levels[feature.key] ?? 0, feature.max);
}

function setLevel(feature: Feature, value: number) {
    form.levels[feature.key] = value;
}

const groups = computed(() => {
    const out: { name: string; features: Feature[] }[] = [];

    for (const feature of props.features) {
        const last = out.at(-1);

        if (last && last.name === feature.group) {
            last.features.push(feature);
        } else {
            out.push({ name: feature.group, features: [feature] });
        }
    }

    return out;
});

const template = computed(
    () =>
        props.templates.find(
            (tpl) =>
                tpl.can_view_cost === form.cost &&
                props.features.every(
                    (feature) =>
                        (tpl.levels[feature.key] ?? 0) === level(feature),
                ),
        )?.key ?? 'custom',
);

function applyTemplate(key: string) {
    const tpl = props.templates.find((t) => t.key === key);

    if (tpl) {
        form.levels = { ...tpl.levels };
        form.cost = tpl.can_view_cost;
    }
}

const summary = computed(() => {
    const values = props.features.map(level);

    return {
        act: values.filter((v) => v === 2).length,
        view: values.filter((v) => v === 1).length,
        none: values.filter((v) => v === 0).length,
    };
});

const chosenStalls = computed(() =>
    props.stalls.filter((s) => form.stall_ids.includes(s.id)),
);

const dirty = ref(false);
watch(form, () => (dirty.value = true), { deep: true });

async function save() {
    // Chỉ đổi họ tên hoặc số điện thoại thì lưu thẳng, không hỏi lại về quyền.
    if (!dirty.value) {
        if (accountChanged.value) {
            saveAccount();
        }

        return;
    }

    // X21
    const ok = await confirm({
        title: `Lưu quyền của ${props.member.name}?`,
        body: 'Quyền mới áp dụng ngay, kể cả khi nhân viên đang đăng nhập. Thay đổi được ghi vào nhật ký.',
        tone: 'yellow',
        icon: IconShield,
        confirmText: 'Lưu quyền',
        details: [
            { label: 'Được thao tác', value: `${summary.value.act} mục` },
            { label: 'Chỉ xem', value: `${summary.value.view} mục` },
            {
                label: 'Phạm vi vựa',
                value:
                    form.scope === 'all'
                        ? 'Tất cả vựa'
                        : chosenStalls.value.map((s) => s.name).join(', ') ||
                          'Chưa chọn vựa nào',
            },
            {
                label: 'Giá vốn',
                value: form.cost ? 'Được xem và nhập' : 'Không được xem',
            },
        ],
    });

    if (!ok) {
        return;
    }

    const data = {
        levels: Object.fromEntries(
            props.features.map((feature) => [feature.key, level(feature)]),
        ),
        can_view_cost: form.cost,
        stall_scope: form.scope,
        stall_ids: form.scope === 'selected' ? form.stall_ids : [],
    };
    const savePermissions = () =>
        action.run(
            'put',
            `/team/${props.member.id}/permissions`,
            data,
            () => (dirty.value = false),
        );

    // Tài khoản lưu trước; lỗi họ tên hay số điện thoại thì dừng, chưa đụng tới quyền.
    if (accountChanged.value) {
        saveAccount(savePermissions);
    } else {
        savePermissions();
    }
}

const LEVELS = [
    { value: 0, label: 'Không' },
    { value: 1, label: 'Chỉ xem' },
    { value: 2, label: 'Được thao tác' },
];
</script>

<template>
    <Head :title="`Phân quyền ${member.name}`" />

    <PageHeader
        :title="`Phân quyền: ${member.name}`"
        :description="`Nhân viên thương lái, đăng nhập bằng số ${phone(member.phone)}. Quyền mới áp dụng ngay sau khi lưu.`"
    >
        <Link href="/team" class="crm-btn crm-btn-secondary">Hủy</Link>
        <button
            type="button"
            class="crm-btn crm-btn-primary"
            :disabled="
                action.busy.value ||
                accountAction.busy.value ||
                (!dirty && !accountChanged) ||
                account.name.trim().length < 2 ||
                account.phone.trim() === ''
            "
            @click="save"
        >
            <Spinner v-if="action.busy.value || accountAction.busy.value" />
            <IconCheck v-else />
            Lưu quyền
        </button>
    </PageHeader>

    <Banner v-if="action.message.value" tone="error">
        {{ action.message.value }}
    </Banner>

    <div class="flex flex-wrap items-start gap-4">
        <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-4">
            <section data-tour="perm-account" class="crm-panel">
                <h2 class="crm-panel-title px-5 py-3.5">Tài khoản</h2>
                <div class="flex flex-col gap-3 px-5 pb-[18px]">
                    <div
                        v-if="accountAction.errors.value.domain"
                        class="crm-note crm-note-danger"
                        role="alert"
                    >
                        <IconAlert />
                        <span>{{ accountAction.errors.value.domain }}</span>
                    </div>
                    <Field
                        label="Họ tên"
                        required
                        :error="accountAction.errors.value.name"
                    >
                        <input
                            v-model="account.name"
                            type="text"
                            maxlength="120"
                            class="crm-input"
                            :aria-invalid="
                                accountAction.errors.value.name
                                    ? 'true'
                                    : undefined
                            "
                        />
                    </Field>
                    <Field
                        label="Số điện thoại đăng nhập"
                        required
                        :error="accountAction.errors.value.phone"
                    >
                        <input
                            v-model="account.phone"
                            type="tel"
                            maxlength="20"
                            class="crm-input"
                            :aria-invalid="
                                accountAction.errors.value.phone
                                    ? 'true'
                                    : undefined
                            "
                        />
                    </Field>
                    <DetailList
                        :rows="[
                            {
                                label: 'Trạng thái',
                                value: member.is_active
                                    ? 'Hoạt động'
                                    : 'Đã khóa',
                            },
                            {
                                label: 'Đăng nhập gần nhất',
                                value: member.last_login_at
                                    ? dateTime(member.last_login_at)
                                    : 'Chưa đăng nhập',
                            },
                        ]"
                    />
                </div>
            </section>

            <section data-tour="perm-scope" class="crm-panel">
                <div class="flex flex-wrap items-baseline gap-2.5 px-5 py-3.5">
                    <h2 class="crm-panel-title">Phạm vi vựa</h2>
                    <span class="text-xs text-ink-3">
                        chỉ thấy số liệu của vựa được chọn
                    </span>
                </div>
                <div class="flex flex-col gap-1 px-5 pb-[18px]">
                    <label
                        class="flex h-[34px] cursor-pointer items-center gap-2 text-ink"
                    >
                        <input v-model="form.scope" type="radio" value="all" />
                        Tất cả vựa, kể cả vựa tạo sau này
                    </label>
                    <label
                        class="flex h-[34px] cursor-pointer items-center gap-2 text-ink"
                    >
                        <input
                            v-model="form.scope"
                            type="radio"
                            value="selected"
                        />
                        Chỉ các vựa được chọn
                    </label>
                    <div
                        v-if="form.scope === 'selected'"
                        class="flex flex-col pt-1 pl-[26px]"
                    >
                        <label
                            v-for="stall in stalls"
                            :key="stall.id"
                            class="flex h-[38px] cursor-pointer items-center gap-2.5 text-ink"
                        >
                            <input
                                v-model="form.stall_ids"
                                type="checkbox"
                                :value="stall.id"
                            />
                            <StallCode :stall="stall" with-name />
                            <span
                                v-if="!stall.is_active"
                                class="text-xs text-ink-3"
                            >
                                đã ngừng
                            </span>
                        </label>
                    </div>
                    <p
                        v-if="action.errors.value.stall_ids"
                        class="flex items-center gap-1 text-[12.5px] font-medium text-danger-fg"
                        role="alert"
                    >
                        <IconAlert />
                        {{ action.errors.value.stall_ids }}
                    </p>
                    <p class="mt-1.5 text-[12.5px] text-ink-3">
                        Phiếu nhập, tồn kho, đơn bán, ca, công nợ và báo cáo chỉ
                        gồm
                        {{
                            form.scope === 'selected'
                                ? `${chosenStalls.length} vựa này`
                                : 'mọi vựa'
                        }}. Sản phẩm và nhà cung cấp là danh mục chung.
                    </p>
                </div>
            </section>

            <section class="crm-panel">
                <h2 class="crm-panel-title px-5 py-3.5">
                    Giá vốn và lợi nhuận thương lái
                </h2>
                <div class="flex flex-col gap-3 px-5 pb-[18px]">
                    <div class="flex items-center gap-3">
                        <span id="cost-switch" class="flex-1 font-medium">
                            Được xem và nhập giá vốn
                        </span>
                        <button
                            type="button"
                            role="switch"
                            aria-labelledby="cost-switch"
                            :aria-checked="form.cost"
                            class="relative h-[26px] w-11 flex-none rounded-full transition-colors"
                            :class="form.cost ? 'bg-brand' : 'bg-toggle-off'"
                            @click="form.cost = !form.cost"
                        >
                            <span
                                class="absolute top-[3px] size-5 rounded-full bg-white shadow-[0_1px_2px_rgba(16,41,31,.3)] transition-[left]"
                                :class="
                                    form.cost ? 'left-[21px]' : 'left-[3px]'
                                "
                            />
                        </button>
                    </div>
                    <p class="text-[12.5px] text-ink-3">
                        <template v-if="form.cost">
                            Đang bật: thấy cột giá vốn và lợi nhuận thương lái ở
                            các trang được xem, nhập được giá vốn trên phiếu, và
                            cấp được hai mục Công nợ nhà cung cấp, Lợi nhuận đầu
                            mối.
                        </template>
                        <template v-else>
                            Đang tắt: không thấy cột giá vốn và lợi nhuận đầu
                            mối ở mọi trang, không nhập được giá vốn, và không
                            cấp được hai mục Công nợ nhà cung cấp, Lợi nhuận đầu
                            mối.
                        </template>
                    </p>
                </div>
            </section>
        </div>

        <div class="min-w-0 flex-[2.2_1_600px]">
            <section
                data-tour="perm-features"
                class="crm-panel overflow-hidden"
                style="--px: 14px; --py: 11px"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-2.5 px-5 py-3.5"
                >
                    <h2 class="crm-panel-title">Quyền theo chức năng</h2>
                    <div class="flex items-center gap-2.5">
                        <span class="text-[13px] text-ink-3">Mẫu quyền</span>
                        <Segmented
                            :options="[
                                ...templates.map((tpl) => ({
                                    value: tpl.key,
                                    label: tpl.label,
                                })),
                                { value: 'custom', label: 'Tùy chỉnh' },
                            ]"
                            :model-value="template"
                            @update:model-value="applyTemplate"
                        />
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="crm-table">
                        <thead>
                            <tr>
                                <th>Chức năng</th>
                                <th
                                    v-for="option in LEVELS"
                                    :key="option.value"
                                    class="w-[104px] !text-center"
                                >
                                    {{ option.label }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="group in groups" :key="group.name">
                                <tr>
                                    <td
                                        colspan="4"
                                        class="bg-subtle !py-2 text-xs font-semibold text-ink-3"
                                    >
                                        {{ group.name }}
                                    </td>
                                </tr>
                                <tr
                                    v-for="feature in group.features"
                                    :key="feature.key"
                                >
                                    <td class="wrap">
                                        <span
                                            class="flex flex-wrap items-center gap-x-3 gap-y-1.5"
                                        >
                                            <span class="flex flex-col">
                                                <span class="font-medium">
                                                    {{ feature.label }}
                                                </span>
                                                <span
                                                    class="text-xs text-ink-3"
                                                >
                                                    {{ feature.desc }}
                                                </span>
                                            </span>
                                            <StatusBadge
                                                v-if="feature.needs_cost"
                                                tone="violet"
                                            >
                                                Cần quyền giá vốn
                                            </StatusBadge>
                                        </span>
                                    </td>
                                    <td
                                        v-for="option in LEVELS"
                                        :key="option.value"
                                        class="w-[104px] text-center"
                                    >
                                        <input
                                            v-if="option.value <= feature.max"
                                            type="radio"
                                            :name="`level-${feature.key}`"
                                            :checked="
                                                level(feature) === option.value
                                            "
                                            :disabled="
                                                feature.needs_cost &&
                                                !form.cost &&
                                                option.value > 0
                                            "
                                            :aria-label="`${feature.label}: ${option.label}`"
                                            @change="
                                                setLevel(feature, option.value)
                                            "
                                        />
                                        <span v-else class="text-ink-3">–</span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div
                    class="flex flex-wrap gap-x-4 gap-y-2 border-t border-line px-5 py-3 text-[13px]"
                >
                    <span class="font-semibold text-ink">
                        {{ summary.act }} mục được thao tác,
                        {{ summary.view }} mục chỉ xem, {{ summary.none }} mục
                        không.
                    </span>
                    <span class="text-ink-3">
                        Tổng quan vựa luôn hiện, chỉ gồm các khối thuộc mục được
                        xem. Nhân viên thương lái và Cài đặt chỉ thương lái
                        dùng.
                    </span>
                </div>
            </section>
        </div>
    </div>
</template>
