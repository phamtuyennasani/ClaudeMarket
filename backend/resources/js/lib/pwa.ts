import { computed, ref, shallowRef } from 'vue';

// Cài CRM thành ứng dụng (PWA). Trình duyệt hỗ trợ (Chrome, Edge, trình duyệt Android) báo "beforeinstallprompt":
// giữ sự kiện lại để nút Cài ứng dụng trên thanh trên tự mở hộp cài của trình duyệt. Safari trên iPhone, iPad không
// có hộp cài, người dùng phải tự bấm Chia sẻ rồi Thêm vào Màn hình chính, nên nút hiện hướng dẫn.
// Đã mở CRM như ứng dụng (cửa sổ riêng, không thanh địa chỉ) thì nút ẩn đi.

type BeforeInstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

function standalone(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true
    );
}

/** Safari trên iPhone, iPad: không có hộp cài, phải thêm vào màn hình chính bằng tay. */
function iosSafari(): boolean {
    if (typeof navigator === 'undefined') {
        return false;
    }

    const ua = navigator.userAgent;
    // iPad đời mới báo mình là máy Mac, nhận ra nhờ có màn hình cảm ứng.
    const ios =
        /iphone|ipad|ipod/i.test(ua) ||
        (/macintosh/i.test(ua) && navigator.maxTouchPoints > 1);

    // Trình duyệt khác trên iOS (Chrome, Firefox) cũng dùng lõi Safari nhưng không có mục Thêm vào Màn hình chính.
    return ios && !/crios|fxios|edgios/i.test(ua);
}

const deferred = shallowRef<BeforeInstallPromptEvent | null>(null);
const installed = ref(standalone());

/** Trình duyệt cho mở hộp cài ngay. */
export const canPrompt = computed(
    () => !installed.value && deferred.value !== null,
);

/** Phải hướng dẫn cài bằng tay (Safari trên iPhone, iPad). */
export const needsManualInstall = computed(
    () => !installed.value && deferred.value === null && iosSafari(),
);

/** Mở hộp cài của trình duyệt. Trả về true khi người dùng đồng ý cài. */
export async function promptInstall(): Promise<boolean> {
    const event = deferred.value;

    if (!event) {
        return false;
    }

    // Mỗi sự kiện chỉ mở hộp cài được một lần; từ chối thì chờ trình duyệt báo lại.
    deferred.value = null;
    await event.prompt();
    const { outcome } = await event.userChoice;

    return outcome === 'accepted';
}

/** Đăng ký service worker và nghe sự kiện cài. Gọi một lần lúc tải trang. */
export function initializePwa(): void {
    if (typeof window === 'undefined') {
        return;
    }

    window.addEventListener('beforeinstallprompt', (event) => {
        // Không để trình duyệt tự hiện thanh mời cài, CRM có nút riêng.
        event.preventDefault();
        deferred.value = event as BeforeInstallPromptEvent;
    });

    window.addEventListener('appinstalled', () => {
        deferred.value = null;
        installed.value = true;
    });

    // Chỉ đăng ký ở bản dựng: lúc chạy vp dev, service worker giữ tệp cũ làm sai bản đang sửa.
    if ('serviceWorker' in navigator && import.meta.env.PROD) {
        window.addEventListener('load', () => {
            void navigator.serviceWorker.register('/sw.js').catch(() => {
                // Trang không chạy qua HTTPS hay trình duyệt chặn: CRM vẫn chạy bình thường, chỉ không cài được.
            });
        });
    }
}
