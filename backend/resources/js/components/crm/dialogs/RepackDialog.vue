<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import DetailList from '@/components/crm/DetailList.vue';
import Field from '@/components/crm/Field.vue';
import Modal from '@/components/crm/Modal.vue';
import MoneyInput from '@/components/crm/MoneyInput.vue';
import Segmented from '@/components/crm/Segmented.vue';
import { Spinner } from '@/components/ui/spinner';
import { useAction } from '@/composables/useAction';
import { date, money, qty } from '@/lib/format';
import { IconAlert, IconInfo } from '@/lib/icons';
import type { LotRow } from '@/types';

// Phân lại hàng thay vựa: bỏ phần hư, đóng phần còn lại sang quy cách riêng của đúng lô này.
const props = defineProps<{ open: boolean; lot: LotRow | null }>();

const emit = defineEmits<{ close: [] }>();

const action = useAction();
const spoiled = ref<number | ''>('');
const note = ref('');
const repack = ref(true);
const unitName = ref('bịch');
const baseQty = ref<number | ''>('');
const price = ref<number | null>(null);
const whole = ref(true);

watch(
    () => props.open,
    (open) => {
        if (open) {
            action.clear();
            spoiled.value = '';
            note.value = '';
            repack.value = true;
            unitName.value = 'bịch';
            baseQty.value = '';
            price.value = null;
            whole.value = true;
        }
    },
);

const base = computed(() => props.lot?.base_unit ?? '');
const left = computed(() => props.lot?.remaining_qty ?? 0);
const lost = computed(() => Number(spoiled.value) || 0);
const size = computed(() => Number(baseQty.value) || 0);
const after = computed(
    () => Math.round((left.value - lost.value) * 1000) / 1000,
);
const unit = computed(() => unitName.value.trim().toLowerCase());

/** "30 bịch" hoặc "29 bịch, lẻ 3 kg". */
const packs = computed(() => {
    if (size.value <= 0 || after.value < size.value) {
        return null;
    }

    const count = Math.floor(after.value / size.value + 1e-6);
    const odd = Math.round((after.value - count * size.value) * 1000) / 1000;

    return `${qty(count, unit.value)}${odd > 0 ? `, lẻ ${qty(odd, base.value)}` : ''}`;
});

/**
 * Chữ của hai nút: quy cách nào bày bán là chính sau khi lưu. Nút thứ hai giữ quy cách lô đang bày bán.
 * Hai quy cách trùng tên (bịch 5 kg, bịch 10 kg) thì ghi thêm khối lượng cho khỏi lẫn.
 */
const mainOptions = computed(() => {
    const current = props.lot?.sale_packaging ?? props.lot?.packaging;
    const currentUnit = current?.unit_name.toLowerCase() ?? '';
    const sameName = unit.value === currentUnit;
    const next = !unit.value
        ? 'quy cách mới'
        : !sameName
          ? unit.value
          : size.value > 0
            ? `${unit.value} ${qty(size.value, base.value)}`
            : `${unit.value} mới`;

    return [
        { value: true, label: `Bán theo ${next} là chính` },
        {
            value: false,
            label: `Bán theo ${sameName ? current?.label.toLowerCase() : currentUnit} là chính`,
        },
    ];
});

const spoiledError = computed(() =>
    lost.value > left.value
        ? `Lô chỉ còn ${qty(left.value, base.value)} trên sổ.`
        : action.errors.value.spoiled_qty,
);
const sizeError = computed(() =>
    size.value > 0 && size.value > after.value && after.value >= 0
        ? `Sau khi bỏ hàng hư lô còn ${qty(after.value, base.value)}, không đủ một ${unit.value || 'quy cách'}.`
        : action.errors.value['packaging.base_qty'],
);

const ready = computed(
    () =>
        lost.value >= 0 &&
        after.value >= 0 &&
        (lost.value === 0 || note.value.trim() !== '') &&
        (repack.value
            ? unit.value !== '' &&
              size.value > 0 &&
              size.value <= after.value &&
              (price.value ?? 0) > 0
            : lost.value > 0),
);

const rows = computed(() => [
    {
        label: 'Lô',
        value: props.lot
            ? [
                  props.lot.product_name,
                  props.lot.stall?.name,
                  `nhận ${date(props.lot.received_at)}`,
              ]
                  .filter(Boolean)
                  .join(', ')
            : null,
    },
    { label: 'Còn trên sổ', value: qty(left.value, base.value) },
    {
        label: 'Còn sau khi phân',
        value:
            after.value < 0
                ? '–'
                : `${qty(after.value, base.value)}${repack.value && packs.value ? `, đóng ${whole.value ? 'được' : 'tối đa'} ${packs.value}` : ''}`,
    },
    ...(lost.value > 0 && props.lot?.bao_price
        ? [
              {
                  label: 'Tiền hàng hư trừ vào lợi nhuận vựa',
                  value: money(
                      Math.round(
                          (lost.value * props.lot.bao_price) /
                              props.lot.packaging.base_qty,
                      ),
                  ),
              },
          ]
        : []),
]);

function submit() {
    if (!props.lot || !ready.value) {
        return;
    }

    action.run(
        'post',
        `/stock/lots/${props.lot.id}/repack`,
        {
            spoiled_qty: lost.value,
            note: note.value.trim() || null,
            packaging: repack.value
                ? {
                      unit_name: unit.value,
                      base_qty: size.value,
                      sale_price: price.value,
                  }
                : null,
            whole: whole.value,
        },
        () => emit('close'),
    );
}
</script>

<template>
    <Modal
        :open="open"
        title="Phân lại hàng"
        description="Bỏ phần hư, đóng phần còn lại sang quy cách khác. Chỉ áp dụng cho lô này."
        :width="540"
        :busy="action.busy.value"
        :errors="action.errors.value"
        @close="emit('close')"
    >
        <div
            v-if="action.errors.value.domain"
            class="crm-note crm-note-danger"
            role="alert"
        >
            <IconAlert />
            <span>{{ action.errors.value.domain }}</span>
        </div>
        <DetailList :rows="rows" />
        <Field :label="`Hàng hư bỏ đi (${base})`" :error="spoiledError">
            <input
                v-model.number="spoiled"
                type="number"
                min="0"
                step="0.001"
                inputmode="decimal"
                class="crm-input"
                placeholder="0"
                :aria-invalid="spoiledError ? 'true' : undefined"
            />
        </Field>
        <Field
            v-if="lost > 0"
            label="Lý do hư"
            required
            :error="action.errors.value.note"
        >
            <input
                v-model="note"
                maxlength="500"
                class="crm-input"
                placeholder="Ví dụ: để lâu, dập, thối"
            />
        </Field>
        <label class="flex cursor-pointer items-center gap-2">
            <input v-model="repack" type="checkbox" />
            Đóng phần còn lại sang quy cách khác
        </label>
        <template v-if="repack">
            <div class="flex flex-wrap gap-3">
                <Field
                    label="Tên quy cách"
                    required
                    class="flex-[1_1_120px]"
                    :error="action.errors.value['packaging.unit_name']"
                >
                    <input
                        v-model="unitName"
                        maxlength="20"
                        class="crm-input"
                        placeholder="bịch"
                    />
                </Field>
                <Field
                    :label="`Một ${unit || 'quy cách'} bao nhiêu ${base}`"
                    required
                    class="flex-[1_1_150px]"
                    :error="sizeError"
                >
                    <input
                        v-model.number="baseQty"
                        type="number"
                        min="0"
                        step="0.001"
                        inputmode="decimal"
                        class="crm-input"
                        :aria-invalid="sizeError ? 'true' : undefined"
                    />
                </Field>
                <Field
                    :label="`Giá bán một ${unit || 'quy cách'}`"
                    required
                    class="flex-[1_1_150px]"
                    :error="action.errors.value['packaging.sale_price']"
                >
                    <MoneyInput v-model="price" />
                </Field>
            </div>
            <Segmented
                v-model="whole"
                :options="mainOptions"
                class="self-start"
            />
        </template>
        <div class="crm-note crm-note-info">
            <IconInfo />
            <span>
                Phiếu nhập và tiền nhà cung cấp giữ nguyên. Hàng hư ghi vào hao
                hụt của ca đang mở, lưu rồi không hoàn tác được. Vựa nhận thông
                báo.
            </span>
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
                class="crm-btn crm-btn-primary"
                :disabled="action.busy.value || !ready"
                @click="submit"
            >
                <Spinner v-if="action.busy.value" />
                Lưu phân lại hàng
            </button>
        </template>
    </Modal>
</template>
