import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { Flash } from '@/types/auth';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        toast[data.type](data.message);
    });

    // Tải lại một phần (only) mà không xin `flash` thì trang còn giữ câu thông báo của lần trước:
    // lần đó không hiện lại, kẻo một câu báo hiện hai lần.
    let keepsOldFlash = false;

    router.on('start', (event) => {
        const only = event.detail.visit.only;

        keepsOldFlash = only.length > 0 && !only.includes('flash');
    });

    // Thông báo "success" và "error" controller gắn vào phiên (back()->with('success', ...)),
    // tới đây qua dữ liệu chia sẻ `flash` sau mỗi lần chuyển trang thành công.
    router.on('success', (event) => {
        if (keepsOldFlash) {
            return;
        }

        const flash = event.detail.page.props.flash as Flash | undefined;

        if (flash?.success) {
            toast.success(flash.success);
        }

        if (flash?.error) {
            toast.error(flash.error);
        }
    });
}
