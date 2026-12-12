import { router } from '@inertiajs/vue3';
import { computed, ref, shallowRef } from 'vue';
import { needsManualInstall } from '@/lib/pwa';

// Thông báo đẩy của CRM trên trình duyệt (Web Push qua Firebase): sạp nhận hàng, chốt ca... hiện ngay trên máy,
// kể cả khi chưa mở CRM. Người dùng bật ở chuông trên thanh trên; lựa chọn lưu theo từng tài khoản trên trình duyệt này.
// - Bật: xin quyền thông báo của trình duyệt, đăng ký với Firebase bằng service worker của CRM (/sw.js), rồi gửi
//   mã nhận thông báo (Firebase Installation ID) lên máy chủ: PUT /push-installations/{mã cài đặt}.
// - Mỗi lần mở CRM mà đang bật thì đăng ký lại để máy chủ luôn giữ mã mới nhất.
// - Thông báo tới thì sw.js hiện lên màn hình và báo cho các cửa sổ CRM đang mở để cập nhật số trên chuông.
// Gói firebase chỉ được tải khi cần (bật hoặc đang bật), trang không bật thông báo không tốn gì.

export type PushConfig = {
    apiKey: string;
    projectId: string;
    messagingSenderId: string;
    appId: string;
    /** Khóa Web Push của dự án; null thì Firebase dùng khóa mặc định. */
    vapidKey: string | null;
};

/** unavailable: máy chủ chưa cài hoặc trình duyệt không hỗ trợ; blocked: người dùng đã chặn quyền thông báo. */
export type PushState = 'unavailable' | 'off' | 'on' | 'blocked';

const INSTALLATION_KEY = 'crm-push:installation';

const config = shallowRef<PushConfig | null>(null);
const userId = ref<number | null>(null);
const permission = ref<NotificationPermission>('default');
const enabled = ref(false);

/** Đang bật hoặc tắt, nút chờ. */
export const pushBusy = ref(false);
/** Câu báo khi bật không được. */
export const pushError = ref<string | null>(null);

/** Service worker chỉ đăng ký ở bản dựng (lib/pwa.ts), nên lúc chạy vp dev không có thông báo đẩy. */
function supported(): boolean {
    return (
        import.meta.env.PROD &&
        typeof window !== 'undefined' &&
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window
    );
}

export const pushState = computed<PushState>(() => {
    if (config.value === null || userId.value === null || !supported()) {
        return 'unavailable';
    }

    if (permission.value === 'denied') {
        return 'blocked';
    }

    return enabled.value && permission.value === 'granted' ? 'on' : 'off';
});

/**
 * iPhone, iPad: Safari chỉ cho nhận thông báo đẩy khi CRM đã được thêm vào màn hình chính và mở từ đó.
 * Đang mở trong Safari thường thì chỉ đường cho người dùng.
 */
export const pushNeedsInstall = computed(
    () =>
        config.value !== null &&
        pushState.value === 'unavailable' &&
        needsManualInstall.value,
);

function enabledKey(): string {
    return `crm-push:on:${userId.value}`;
}

function store(): Storage | null {
    try {
        return window.localStorage;
    } catch {
        // Trình duyệt chặn lưu trữ (chế độ riêng tư nghiêm ngặt): coi như chưa bật.
        return null;
    }
}

/** Mã của trình duyệt này, tạo một lần. Máy chủ dùng để nhận ra máy khi cập nhật hay gỡ đăng ký. */
function installationId(): string {
    const saved = store()?.getItem(INSTALLATION_KEY);

    if (saved) {
        return saved;
    }

    const id = crypto.randomUUID();
    store()?.setItem(INSTALLATION_KEY, id);

    return id;
}

export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function call(method: 'PUT' | 'DELETE', body?: object): Promise<void> {
    const response = await fetch(`/push-installations/${installationId()}`, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        credentials: 'same-origin',
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        throw new Error(String(response.status));
    }
}

type Firebase = {
    messaging: import('firebase/messaging').Messaging;
    register: typeof import('firebase/messaging').register;
};

let firebase: Promise<Firebase> | null = null;
/** Lần gửi mã lên máy chủ gần nhất, để nút Bật biết đã xong hay lỗi. */
let saving: Promise<void> = Promise.resolve();

function loadFirebase(settings: PushConfig): Promise<Firebase> {
    firebase ??= (async () => {
        const [{ initializeApp }, { getMessaging, onRegistered, register }] =
            await Promise.all([
                import('firebase/app'),
                import('firebase/messaging'),
            ]);

        const messaging = getMessaging(
            initializeApp({
                apiKey: settings.apiKey,
                projectId: settings.projectId,
                messagingSenderId: settings.messagingSenderId,
                appId: settings.appId,
            }),
        );

        // Firebase báo mã sau mỗi lần register(), và cả khi mã đổi.
        onRegistered(messaging, (fid) => {
            saving = call('PUT', { fid, permission_status: 'authorized' });
            // Lỗi của lần gửi do register() tự chạy lại thì bỏ qua, lần mở CRM sau gửi lại.
            saving.catch(() => {});
        });

        return { messaging, register };
    })();

    // Tải gói lỗi (mất mạng giữa chừng) thì lần sau tải lại, không giữ lỗi cũ.
    firebase.catch(() => {
        firebase = null;
    });

    return firebase;
}

/** Đăng ký trình duyệt với Firebase và gửi mã lên máy chủ. */
async function registerBrowser(): Promise<void> {
    const settings = config.value;

    if (settings === null) {
        return;
    }

    const { messaging, register } = await loadFirebase(settings);

    await register(messaging, {
        // Dùng service worker của CRM, không cần tệp firebase-messaging-sw.js riêng.
        serviceWorkerRegistration: await navigator.serviceWorker.ready,
        vapidKey: settings.vapidKey ?? undefined,
    });
    await saving;
}

/** Bật thông báo đẩy trên trình duyệt này. Phải gọi từ một lần bấm của người dùng (trình duyệt mới cho hỏi quyền). */
export async function enablePush(): Promise<boolean> {
    if (pushState.value === 'unavailable' || pushBusy.value) {
        return false;
    }

    pushBusy.value = true;
    pushError.value = null;

    try {
        permission.value = await Notification.requestPermission();

        if (permission.value !== 'granted') {
            return false;
        }

        await registerBrowser();
        store()?.setItem(enabledKey(), '1');
        enabled.value = true;

        return true;
    } catch {
        pushError.value =
            'Chưa bật được thông báo trên trình duyệt này. Kiểm tra mạng rồi thử lại.';

        return false;
    } finally {
        pushBusy.value = false;
    }
}

/** Tắt thông báo đẩy trên trình duyệt này; thông báo vẫn vào chuông của CRM. */
export async function disablePush(): Promise<void> {
    if (pushBusy.value) {
        return;
    }

    pushBusy.value = true;
    pushError.value = null;
    store()?.removeItem(enabledKey());
    enabled.value = false;

    try {
        await call('DELETE');
    } catch {
        // Máy chủ chưa gỡ được (mất mạng): bật lại rồi tắt lần nữa, hoặc đăng xuất, đều gỡ.
        pushError.value =
            'Chưa tắt được trên máy chủ, trình duyệt này có thể còn nhận thông báo. Thử lại khi có mạng.';
    } finally {
        pushBusy.value = false;
    }
}

/**
 * Gọi khi khung CRM hiện lên: ghi nhận người đang đăng nhập, và nếu người đó đang bật thông báo trên trình duyệt
 * này thì đăng ký lại ngầm để máy chủ giữ mã mới nhất.
 */
export function initializePush(
    settings: PushConfig | null,
    currentUserId: number | null,
): void {
    config.value = settings;
    userId.value = currentUserId;

    if (settings === null || currentUserId === null || !supported()) {
        return;
    }

    permission.value = Notification.permission;
    enabled.value = store()?.getItem(enabledKey()) === '1';

    if (!enabled.value) {
        return;
    }

    if (permission.value === 'granted') {
        // Chờ trang dựng xong rồi mới tải gói firebase.
        window.setTimeout(() => void registerBrowser().catch(() => {}), 2500);
    } else if (permission.value === 'denied') {
        // Người dùng đã chặn quyền trong cài đặt trình duyệt: báo máy chủ thôi gửi tới máy này.
        void call('PUT', { fid: null, permission_status: 'denied' }).catch(
            () => {},
        );
    }
}

/**
 * Nghe tin từ service worker (public_html/sw.js). Gọi một lần lúc tải trang, ở mọi trang kể cả trang đăng nhập:
 * - crm-push: vừa có thông báo đẩy, tải lại số chưa đọc trên chuông và thanh bên.
 * - crm-open: người dùng bấm vào thông báo, mở trang của thông báo đó trong cửa sổ này.
 */
export function initializePushMessages(): void {
    if (typeof navigator === 'undefined' || !('serviceWorker' in navigator)) {
        return;
    }

    navigator.serviceWorker.addEventListener('message', (event) => {
        const data = event.data as { type?: string; url?: string } | null;

        if (data?.type === 'crm-push') {
            router.reload({ only: ['nav'] });
        } else if (
            data?.type === 'crm-open' &&
            typeof data.url === 'string' &&
            data.url.startsWith('/') &&
            !data.url.startsWith('//')
        ) {
            router.visit(data.url);
        }
    });
}
