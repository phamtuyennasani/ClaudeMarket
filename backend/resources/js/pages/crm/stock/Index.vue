<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Combobox from '@/components/crm/Combobox.vue';
import Drawer from '@/components/crm/Drawer.vue';
import EmptyState from '@/components/crm/EmptyState.vue';
import FilterField from '@/components/crm/FilterField.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import RepackDialog from '@/components/crm/dialogs/RepackDialog.vue';
import PageHeader from '@/components/crm/PageHeader.vue';
import Pagination from '@/components/crm/Pagination.vue';
import SearchInput from '@/components/crm/SearchInput.vue';
import StallCode from '@/components/crm/StallCode.vue';
import StallSelect from '@/components/crm/StallSelect.vue';
import StatStrip from '@/components/crm/StatStrip.vue';
import type { Stat } from '@/components/crm/StatStrip.vue';
import StatusBadge from '@/components/crm/StatusBadge.vue';
import TabBar from '@/components/crm/TabBar.vue';
import { useAction } from '@/composables/useAction';
import { confirm } from '@/composables/useConfirm';
import { useFilters, visitWith } from '@/composables/useFilters';
import {
    date,
    dayMonth,
    money,
    moneyShort,
    qty,
    signed,
    time,
} from '@/lib/format';
import {
    IconAlert,
    IconDown,
    IconEdit,
    IconPackage,
    IconRight,
    IconSliders,
} from '@/lib/icons';
import { canAct } from '@/lib/nav';
import type {
    LotPackaging,
    LotRepack,
    LotRow,
    StallRef,
    SupplierOption,
} from '@/types';

// T06 Tồn kho: tồn theo vựa và sản phẩm, mở ra từng lô; bấm mã lô để xem N01 Chi tiết lô.
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kho' }, { title: 'Tồn kho', href: '/stock' }],
    },
});

type Group = {
    stall: StallRef | null;
    product_id: number;
    product_name: string;
    base_unit: string;
    lots_count: number;
    aging_lots_count: number;
    remaining_qty: number;
    lots: LotRow[];
};

type LotDetail = LotRow & {
    movements: {
        id: number;
        type: string;
        type_label: string;
        qty: number;
        balance_after: number;
        note: string | null;
        user: string | null;
        created_at: string;
    }[];
    own_packagings: LotPackaging[];
    repacks: LotRepack[];
    can: { change_default_price: boolean; adjust: boolean; repack: boolean };
};

const props = defineProps<{
    groups: Group[];
    summary: {
        lots_count: number;
        stalls_count: number;
        aging_lots_count: number;
        aging_top: { stall: string; count: number } | null;
        products_count: number;
        totals: { unit: string; qty: number }[];
        /** Chỉ có khi người xem có quyền giá vốn. */
        cost_value?: number;
        missing_cost_count?: number;
    };
    aging_days: number;
    updated_at: string;
    suppliers: SupplierOption[];
    lot: LotDetail | null;
    filters: {
        q: string | null;
        stall_id: string | null;
        product_id: string | null;
        supplier_id: string | null;
        aging: boolean;
        include_empty: boolean;
    };
}>();

const page = usePage();
const seesCost = computed(() => page.props.auth.sees_cost);
const mayAdjust = computed(() => canAct(page.props.auth, 'adjustments'));
const filters = useFilters(props.filters, { keep: ['lot'] });

const key = (group: Group) => `${group.stall?.id}:${group.product_id}`;
const opened = ref(new Set<string>());

// Danh sách đã tải hết về máy nên chia trang ngay tại đây, mỗi trang mười dòng sản phẩm.
const PER_PAGE = 10;
const pageNo = ref(1);
const meta = computed(() => ({
    current_page: pageNo.value,
    last_page: Math.max(1, Math.ceil(props.groups.length / PER_PAGE)),
    per_page: PER_PAGE,
    total: props.groups.length,
}));
const shown = computed(() =>
    props.groups.slice((pageNo.value - 1) * PER_PAGE, pageNo.value * PER_PAGE),
);

// Đang lọc hoặc ít dòng thì mở sẵn mọi nhóm; còn lại mở sẵn nhóm đầu để thấy ngay cách xem lô.
watch(
    () => props.groups,
    (groups) => {
        pageNo.value = Math.min(pageNo.value, meta.value.last_page);
        opened.value =
            groups.length <= 6 || filters.active.value
                ? new Set(groups.map(key))
                : new Set(groups.slice(0, 1).map(key));
    },
    { immediate: true },
);

function toggle(group: Group) {
    const next = new Set(opened.value);
    const id = key(group);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    opened.value = next;
}

const supplierOptions = computed(() =>
    props.suppliers.map((s) => ({ id: s.id, name: s.name, hint: s.code })),
);

const stats = computed<Stat[]>(() => {
    const s = props.summary;
    const items: Stat[] = [
        {
            label: filters.state.include_empty ? 'Số lô' : 'Lô còn hàng',
            value: `${s.lots_count} lô`,
            sub: `ở ${s.stalls_count} vựa`,
        },
        {
            label: `Lô tồn quá ${props.aging_days} ngày`,
            value: `${s.aging_lots_count} lô`,
            sub: s.aging_top
                ? `nhiều nhất ở ${s.aging_top.stall}, ${s.aging_top.count} lô`
                : 'không có lô nào tồn lâu',
            tone: s.aging_lots_count > 0 ? 'warn' : 'default',
        },
        {
            label: 'Tổng tồn quy đổi',
            value:
                s.totals.length === 0
                    ? '0'
                    : qty(Math.round(s.totals[0].qty), s.totals[0].unit),
            sub: `${s.totals.length > 1 ? `và ${s.totals.length - 1} đơn vị khác, ` : ''}${s.products_count} sản phẩm còn hàng`,
        },
    ];

    if (s.cost_value !== undefined) {
        items.push({
            label: 'Giá trị theo giá vốn',
            value: moneyShort(s.cost_value),
            sub: s.missing_cost_count
                ? `${s.missing_cost_count} lô chưa có giá vốn`
                : 'mọi lô đã có giá vốn',
        });
    }

    return items;
});

function openLot(id: number) {
    visitWith({ lot: id }, ['lot']);
}

function closeLot() {
    visitWith({ lot: null }, ['lot']);
}

// Đổi giá bán mặc định thay vựa (X18)
const action = useAction();
const newPrice = ref<number | null>(null);
/** Giá đang sửa: 'lot' là giá mặc định của lô, số là quy cách riêng của lô, null là không sửa. */
const editingPrice = ref<'lot' | number | null>(null);
const repackOpen = ref(false);

watch(
    () => props.lot?.id,
    () => {
        editingPrice.value = null;
        repackOpen.value = false;
        action.clear();
    },
);

/** Giá hiện tại của mục đang sửa. */
const currentPrice = computed(() =>
    typeof editingPrice.value === 'number'
        ? (props.lot?.own_packagings.find((p) => p.id === editingPrice.value)
              ?.sale_price ?? null)
        : (props.lot?.default_sale_price ?? null),
);

function startPrice(target: 'lot' | number) {
    editingPrice.value = target;
    newPrice.value = currentPrice.value;
}

async function savePrice() {
    const lot = props.lot;

    if (!lot || newPrice.value === null || newPrice.value <= 0) {
        return;
    }

    const ok = await confirm({
        title: 'Đổi giá bán mặc định thay vựa?',
        body: 'Vựa sẽ nhận thông báo. Giá mới chỉ áp dụng cho các đơn tạo sau, đơn đã bán không đổi.',
        tone: 'yellow',
        icon: IconEdit,
        confirmText: 'Đổi giá',
        details: [
            {
                label: 'Lô',
                value: [lot.product_name, lot.receipt_code, lot.stall?.name]
                    .filter(Boolean)
                    .join(', '),
            },
        ],
        before: money(currentPrice.value),
        after: money(newPrice.value),
        beforeLabel: 'Giá đang dùng',
        afterLabel: 'Giá mới',
    });

    if (ok) {
        action.run(
            'put',
            `/stock/lots/${lot.id}/default-price`,
            {
                default_sale_price: newPrice.value,
                packaging_id:
                    typeof editingPrice.value === 'number'
                        ? editingPrice.value
                        : null,
            },
            () => (editingPrice.value = null),
        );
    }
}

/** "bỏ hư 10 kg (dập), phân hết sang Bịch 5 kg giá 90.000đ". */
function repackText(item: LotRepack, lot: LotRow): string {
    const parts = [];

    if (item.spoiled_qty > 0) {
        parts.push(
            `bỏ hư ${qty(item.spoiled_qty, lot.base_unit)}${item.note ? ` (${item.note})` : ''}`,
        );
    }

    if (item.packaging_label) {
        parts.push(
            `${item.whole ? 'phân hết sang' : 'phân thêm'} ${item.packaging_label} giá ${money(item.sale_price)}`,
        );
    }

    return `${parts.join(', ')}. Còn ${qty(item.after_qty, lot.base_unit)}.`;
}

function perUnit(value: number | null | undefined, lot: LotRow): string {
    return value === null || value === undefined
        ? 'Chưa có'
        : `${money(value)} một ${lot.packaging.unit_name.toLowerCase()}`;
}

/** Màu nhãn của từng loại biến động, theo bộ mẫu. */
const MOVE_LOOK: Record<string, string> = {
    receive: 'bg-brand-soft text-brand-strong',
    sale: 'bg-info-bg text-info-fg',
    sale_edit: 'bg-info-bg text-info-fg',
    sale_return: 'bg-teal-bg text-teal-fg',
    shrinkage: 'bg-idle-bg text-idle-fg',
    adjustment: 'bg-violet-bg text-violet-fg',
};
</script>

<template>
    <Head title="Tồn kho" />

    <PageHeader
        title="Tồn kho"
        :description="`Số trên sổ của các vựa, cập nhật lúc ${time(updated_at)}`"
    >
        <Link
            v-if="mayAdjust"
            href="/adjustments?new=1"
            class="crm-btn crm-btn-secondary"
        >
            <IconSliders />
            Điều chỉnh tồn
        </Link>
    </PageHeader>

    <StatStrip :items="stats" />

    <section class="crm-panel" style="--px: 12px; --py: 10px">
        <TabBar
            :tabs="[
                { value: 'current', label: 'Tồn hiện tại' },
                { value: 'closed', label: 'Tồn đã chốt theo ngày' },
            ]"
            model-value="current"
            @update:model-value="
                (tab) => tab === 'closed' && router.visit('/stock/closed')
            "
        />

        <div class="crm-filters">
            <FilterField label="Tìm sản phẩm">
                <SearchInput
                    v-model="filters.state.q"
                    placeholder="Tên sản phẩm"
                    @update:model-value="filters.applyLater()"
                />
            </FilterField>
            <FilterField label="Vựa" :basis="160" :max="200">
                <StallSelect
                    :model-value="filters.state.stall_id"
                    @update:model-value="
                        (id) => filters.set('stall_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <FilterField label="Nhà cung cấp" :basis="160" :max="200">
                <Combobox
                    :model-value="
                        filters.state.supplier_id
                            ? Number(filters.state.supplier_id)
                            : null
                    "
                    :options="supplierOptions"
                    placeholder="Tất cả"
                    search-label="Tìm nhà cung cấp"
                    clearable
                    @update:model-value="
                        (id) =>
                            filters.set('supplier_id', id ? String(id) : null)
                    "
                />
            </FilterField>
            <label class="flex h-[34px] cursor-pointer items-center gap-2">
                <input
                    type="checkbox"
                    :checked="filters.state.aging"
                    @change="
                        filters.set(
                            'aging',
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                Chỉ lô tồn quá {{ aging_days }} ngày
            </label>
            <label class="flex h-[34px] cursor-pointer items-center gap-2">
                <input
                    type="checkbox"
                    :checked="filters.state.include_empty"
                    @change="
                        filters.set(
                            'include_empty',
                            ($event.target as HTMLInputElement).checked,
                        )
                    "
                />
                Hiện cả lô đã hết
            </label>
        </div>

        <EmptyState
            v-if="groups.length === 0"
            :filtered="filters.active.value"
            :icon="IconPackage"
            title="Chưa có lô nào còn hàng"
            description="Lô được tạo khi vựa nhận hàng từ phiếu nhập."
            @reset="filters.reset()"
        />

        <div v-else class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Sản phẩm và lô</th>
                        <th>Vựa</th>
                        <th>Nhà cung cấp</th>
                        <th>Ngày nhận</th>
                        <th class="r">Còn lại</th>
                        <th class="r">Quy đổi</th>
                        <th v-if="seesCost" class="r">Giá vốn</th>
                        <th class="r">Giá cho lái</th>
                        <th class="r">Giá bán mặc định</th>
                        <th v-if="mayAdjust" />
                    </tr>
                </thead>
                <tbody>
                    <template v-for="group in shown" :key="key(group)">
                        <tr class="is-link" @click="toggle(group)">
                            <td>
                                <button
                                    type="button"
                                    class="flex items-center gap-2 text-left"
                                    :aria-expanded="opened.has(key(group))"
                                    @click.stop="toggle(group)"
                                >
                                    <component
                                        :is="
                                            opened.has(key(group))
                                                ? IconDown
                                                : IconRight
                                        "
                                        width="14"
                                        height="14"
                                        class="flex-none text-ink-3"
                                    />
                                    <span class="font-semibold">
                                        {{ group.product_name }}
                                    </span>
                                    <span class="text-xs text-ink-3">
                                        {{ group.lots_count }} lô
                                    </span>
                                    <StatusBadge
                                        v-if="group.aging_lots_count > 0"
                                        tone="warn"
                                    >
                                        {{ group.aging_lots_count }} lô tồn quá
                                        {{ aging_days }} ngày
                                    </StatusBadge>
                                </button>
                            </td>
                            <td>
                                <StallCode :stall="group.stall" with-name />
                            </td>
                            <td />
                            <td class="text-ink-3">
                                Cũ nhất
                                {{ dayMonth(group.lots[0]?.received_at) }}
                            </td>
                            <td />
                            <td class="r font-semibold">
                                {{ qty(group.remaining_qty, group.base_unit) }}
                            </td>
                            <td
                                :colspan="
                                    (seesCost ? 3 : 2) + (mayAdjust ? 1 : 0)
                                "
                            />
                        </tr>
                        <template v-if="opened.has(key(group))">
                            <tr
                                v-for="row in group.lots"
                                :key="row.id"
                                class="is-sub is-link"
                                @click="openLot(row.id)"
                            >
                                <td>
                                    <button
                                        type="button"
                                        class="crm-link pl-[22px]"
                                        @click.stop="openLot(row.id)"
                                    >
                                        {{ row.code ?? `Lô ${row.id}` }}
                                    </button>
                                </td>
                                <td />
                                <td>{{ row.supplier_name ?? '–' }}</td>
                                <td>
                                    {{ date(row.received_at) }}
                                    <StatusBadge
                                        v-if="
                                            row.is_aging &&
                                            row.remaining_qty > 0
                                        "
                                        tone="warn"
                                        class="ml-1.5"
                                    >
                                        {{ row.age_days }} ngày
                                    </StatusBadge>
                                </td>
                                <td class="r">
                                    <template v-if="row.sale_packaging">
                                        {{
                                            qty(
                                                row.sale_packaging
                                                    .remaining_units,
                                            )
                                        }}
                                        {{
                                            row.sale_packaging.label.toLowerCase()
                                        }}
                                    </template>
                                    <template v-else>
                                        {{ qty(row.remaining_units) }}
                                        {{ row.packaging.label.toLowerCase() }}
                                    </template>
                                </td>
                                <td class="r">
                                    {{ qty(row.remaining_qty, row.base_unit) }}
                                </td>
                                <td v-if="seesCost" class="r">
                                    <StatusBadge
                                        v-if="(row.cost_price ?? null) === null"
                                        tone="amber"
                                    >
                                        Chưa có
                                    </StatusBadge>
                                    <template v-else>
                                        {{ money(row.cost_price) }}
                                    </template>
                                </td>
                                <td class="r">
                                    <StatusBadge
                                        v-if="row.bao_price === null"
                                        tone="amber"
                                    >
                                        Chưa có
                                    </StatusBadge>
                                    <template v-else>
                                        {{ money(row.bao_price) }}
                                    </template>
                                </td>
                                <td class="r">
                                    {{
                                        money(
                                            row.sale_packaging
                                                ? row.sale_packaging.sale_price
                                                : row.default_sale_price,
                                        )
                                    }}
                                </td>
                                <td v-if="mayAdjust" class="r">
                                    <Link
                                        :href="`/adjustments?new=1&lot_id=${row.id}`"
                                        class="crm-btn crm-btn-secondary crm-btn-sm"
                                        @click.stop
                                    >
                                        Điều chỉnh
                                    </Link>
                                </td>
                            </tr>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>

        <Pagination
            v-if="groups.length > 0"
            :meta="meta"
            unit="dòng sản phẩm"
            local
            @page="(n) => (pageNo = n)"
        />
    </section>

    <!-- N01 Chi tiết lô -->
    <Drawer
        :open="lot !== null"
        :title="lot ? `Lô ${lot.code ?? lot.id}` : 'Chi tiết lô'"
        :description="
            lot
                ? [
                      lot.product_name,
                      lot.packaging.label,
                      lot.stall?.name,
                      `nhận ${date(lot.received_at)}${lot.supplier_name ? ` từ ${lot.supplier_name}` : ''}`,
                  ]
                      .filter(Boolean)
                      .join(', ')
                : undefined
        "
        :width="620"
        @close="closeLot"
    >
        <template v-if="lot">
            <div
                v-if="action.message.value"
                class="crm-note crm-note-danger"
                role="alert"
            >
                <IconAlert />
                <span>{{ action.message.value }}</span>
            </div>

            <div class="crm-stats [&>*]:basis-[150px]">
                <div class="crm-stat">
                    <div class="crm-stat-label">Thực nhận</div>
                    <div class="crm-stat-value">
                        {{ qty(lot.received_units, lot.packaging.unit_name) }}
                    </div>
                    <div class="crm-stat-sub">
                        {{ qty(lot.received_qty, lot.base_unit)
                        }}<template v-if="lot.adjusted_qty !== 0"
                            >, điều chỉnh
                            {{ signed(lot.adjusted_qty, lot.base_unit) }}
                        </template>
                    </div>
                </div>
                <div class="crm-stat">
                    <div class="crm-stat-label">Đã bán</div>
                    <div class="crm-stat-value">
                        {{ qty(lot.sold_units, lot.packaging.unit_name) }}
                    </div>
                    <div class="crm-stat-sub">
                        {{ money(lot.sold_amount) }}
                    </div>
                </div>
                <div class="crm-stat">
                    <div class="crm-stat-label">Còn lại</div>
                    <div class="crm-stat-value">
                        {{ qty(lot.remaining_units, lot.packaging.unit_name) }}
                    </div>
                    <div class="crm-stat-sub">
                        {{ qty(lot.remaining_qty, lot.base_unit)
                        }}<template v-if="lot.stock_only_qty !== 0"
                            >, chỉ đổi tồn
                            {{
                                signed(lot.stock_only_qty, lot.base_unit)
                            }} </template
                        ><template v-if="lot.sale_packaging"
                            >, bán theo
                            {{ lot.sale_packaging.label.toLowerCase() }} được
                            {{
                                qty(
                                    lot.sale_packaging.remaining_units,
                                    lot.sale_packaging.unit_name,
                                )
                            }}
                        </template>
                    </div>
                </div>
            </div>

            <div class="crm-details">
                <div v-if="seesCost">
                    <span>Giá vốn</span>
                    <span>{{ perUnit(lot.cost_price, lot) }}</span>
                </div>
                <div>
                    <span>Giá cho lái</span>
                    <span>{{ perUnit(lot.bao_price, lot) }}</span>
                </div>
                <div class="items-center">
                    <span>Giá bán mặc định</span>
                    <span
                        v-if="editingPrice === 'lot'"
                        class="flex items-center gap-2"
                        @keydown.enter.prevent="savePrice"
                    >
                        <MoneyInput
                            v-model="newPrice"
                            v-focus
                            class="w-32"
                            compact
                        />
                        <button
                            type="button"
                            class="crm-btn crm-btn-primary crm-btn-sm"
                            :disabled="
                                action.busy.value ||
                                newPrice === null ||
                                newPrice <= 0 ||
                                newPrice === lot.default_sale_price
                            "
                            @click="savePrice"
                        >
                            Lưu
                        </button>
                        <button
                            type="button"
                            class="crm-btn crm-btn-secondary crm-btn-sm"
                            @click="editingPrice = null"
                        >
                            Thôi
                        </button>
                    </span>
                    <span v-else>
                        {{ perUnit(lot.default_sale_price, lot)
                        }}<template v-if="lot.can.change_default_price"
                            >,
                            <button
                                type="button"
                                class="crm-link"
                                @click="startPrice('lot')"
                            >
                                đổi giá thay vựa
                            </button>
                        </template>
                    </span>
                </div>
                <div
                    v-for="own in lot.own_packagings"
                    :key="own.id"
                    class="items-center"
                >
                    <span>{{ own.label }}, riêng của lô này</span>
                    <span
                        v-if="editingPrice === own.id"
                        class="flex items-center gap-2"
                        @keydown.enter.prevent="savePrice"
                    >
                        <MoneyInput
                            v-model="newPrice"
                            v-focus
                            class="w-32"
                            compact
                        />
                        <button
                            type="button"
                            class="crm-btn crm-btn-primary crm-btn-sm"
                            :disabled="
                                action.busy.value ||
                                newPrice === null ||
                                newPrice <= 0 ||
                                newPrice === own.sale_price
                            "
                            @click="savePrice"
                        >
                            Lưu
                        </button>
                        <button
                            type="button"
                            class="crm-btn crm-btn-secondary crm-btn-sm"
                            @click="editingPrice = null"
                        >
                            Thôi
                        </button>
                    </span>
                    <span v-else>
                        {{ money(own.sale_price) }} một
                        {{ own.unit_name.toLowerCase()
                        }}<template v-if="lot.can.change_default_price"
                            >,
                            <button
                                type="button"
                                class="crm-link"
                                @click="startPrice(own.id)"
                            >
                                đổi giá thay vựa
                            </button>
                        </template>
                    </span>
                </div>
                <div>
                    <span>Giá bán bình quân thực tế</span>
                    <span>{{ perUnit(lot.avg_sale_price, lot) }}</span>
                </div>
                <div v-if="lot.stall_profit !== undefined">
                    <span>Lợi nhuận của vựa trên lô</span>
                    <span>
                        {{
                            lot.stall_profit === null
                                ? 'Chưa có giá cho lái'
                                : money(lot.stall_profit)
                        }}<template
                            v-if="
                                lot.stall_profit !== null &&
                                (lot.spoiled_qty ?? 0) > 0
                            "
                            >, đã trừ
                            {{ qty(lot.spoiled_qty, lot.base_unit) }} hàng hư
                        </template>
                    </span>
                </div>
                <div v-if="lot.receipt_id">
                    <span>Phiếu nhập</span>
                    <span>
                        <Link
                            :href="`/receipts/${lot.receipt_id}`"
                            class="crm-link"
                        >
                            {{ lot.receipt_code }}
                        </Link>
                    </span>
                </div>
            </div>

            <template v-if="lot.repacks.length > 0">
                <div class="text-[13px] font-semibold">Phân lại hàng</div>
                <ul class="flex flex-col gap-1.5 text-[13px]">
                    <li v-for="item in lot.repacks" :key="item.id">
                        <span class="text-ink-3">
                            {{ dayMonth(item.created_at) }}
                            {{ time(item.created_at)
                            }}<template v-if="item.user"
                                >, {{ item.user }}</template
                            >:
                        </span>
                        {{ repackText(item, lot) }}
                    </li>
                </ul>
            </template>

            <div class="text-[13px] font-semibold">Lịch sử biến động</div>
            <div class="-mx-5 overflow-x-auto" style="--px: 10px; --py: 9px">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Thời gian</th>
                            <th>Loại</th>
                            <th class="r">Số lượng</th>
                            <th class="r">Tồn sau</th>
                            <th>Chứng từ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="move in lot.movements" :key="move.id">
                            <td>
                                {{ dayMonth(move.created_at) }}
                                {{ time(move.created_at) }}
                            </td>
                            <td>
                                <span
                                    class="inline-flex rounded-md px-2 py-0.5 text-xs font-semibold"
                                    :class="
                                        MOVE_LOOK[move.type] ??
                                        'bg-idle-bg text-idle-fg'
                                    "
                                >
                                    {{ move.type_label }}
                                </span>
                            </td>
                            <td
                                class="r font-medium"
                                :class="
                                    move.qty < 0
                                        ? 'text-danger-fg'
                                        : move.qty > 0
                                          ? 'text-brand-strong'
                                          : 'text-ink-3'
                                "
                            >
                                {{ signed(move.qty).replace('-', '−') }}
                            </td>
                            <td class="r">{{ qty(move.balance_after) }}</td>
                            <td class="wrap">
                                {{ move.note ?? ''
                                }}<span v-if="move.user" class="text-ink-3"
                                    >{{ move.note ? ', ' : ''
                                    }}{{ move.user }}</span
                                >
                            </td>
                        </tr>
                        <tr v-if="lot.movements.length === 0">
                            <td colspan="5" class="text-center text-ink-3">
                                Chưa có biến động nào.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-ink-3">
                Số lượng và tồn sau tính theo {{ lot.base_unit }}.
            </p>
        </template>

        <template v-if="lot" #footer>
            <Link
                v-if="lot.receipt_id"
                :href="`/receipts/${lot.receipt_id}`"
                class="crm-btn crm-btn-secondary"
            >
                Mở phiếu nhập
            </Link>
            <button
                v-if="lot.can.repack"
                type="button"
                class="crm-btn crm-btn-secondary"
                @click="repackOpen = true"
            >
                <IconPackage />
                Phân lại hàng
            </button>
            <Link
                v-if="lot.can.adjust && lot.remaining_qty >= 0"
                :href="`/adjustments?new=1&lot_id=${lot.id}`"
                class="crm-btn crm-btn-primary"
            >
                <IconSliders />
                Điều chỉnh tồn
            </Link>
        </template>
    </Drawer>

    <RepackDialog :open="repackOpen" :lot="lot" @close="repackOpen = false" />
</template>
