import { reactive } from 'vue';
import type { CrmIcon } from '@/lib/icons';

/**
 * Hộp xác nhận dùng chung (X01 đến X23). Ba mức: xanh là xác nhận thường, vàng là sửa dữ liệu đã có,
 * đỏ là không hoàn tác (có thêm ô tích "Tôi hiểu thao tác này không hoàn tác được").
 */
export type ConfirmTone = 'green' | 'yellow' | 'red';

export type ConfirmOptions = {
    title: string;
    /** Một dòng nói hậu quả của thao tác. */
    body?: string;
    tone?: ConfirmTone;
    /** Biểu tượng trong ô tròn; bỏ trống thì lấy theo mức. */
    icon?: CrmIcon;
    confirmText?: string;
    cancelText?: string;
    /** Nút thứ ba nằm giữa, ví dụ "Lưu nháp rồi rời". Bấm nút này thì confirmChoice trả về "alt". */
    altText?: string;
    /** Giá trị trước và sau, hiện thành hai dòng cuối của khung. */
    before?: string;
    after?: string;
    beforeLabel?: string;
    afterLabel?: string;
    /** Các dòng nhãn và giá trị nêu rõ đối tượng của thao tác. */
    details?: { label: string; value: string }[];
};

export type ConfirmAnswer = boolean | 'alt';

type State = ConfirmOptions & {
    open: boolean;
    resolve: ((answer: ConfirmAnswer) => void) | null;
};

export const confirmState = reactive<State>({
    open: false,
    title: '',
    resolve: null,
});

/** Mở hộp xác nhận và chờ người dùng chọn. Trả về true, false hoặc "alt" khi bấm nút thứ ba. */
export function confirmChoice(options: ConfirmOptions): Promise<ConfirmAnswer> {
    // Hộp trước chưa trả lời mà đã mở hộp mới thì coi hộp trước là hủy.
    confirmState.resolve?.(false);

    return new Promise((resolve) => {
        Object.assign(confirmState, {
            body: undefined,
            tone: 'green',
            icon: undefined,
            confirmText: undefined,
            cancelText: undefined,
            altText: undefined,
            before: undefined,
            after: undefined,
            beforeLabel: undefined,
            afterLabel: undefined,
            details: undefined,
            ...options,
            open: true,
            resolve,
        });
    });
}

/** Mở hộp xác nhận và chờ người dùng chọn. Trả về true khi đồng ý. */
export async function confirm(options: ConfirmOptions): Promise<boolean> {
    return (await confirmChoice(options)) === true;
}

export function answerConfirm(answer: ConfirmAnswer): void {
    const resolve = confirmState.resolve;
    confirmState.open = false;
    confirmState.resolve = null;
    resolve?.(answer);
}
