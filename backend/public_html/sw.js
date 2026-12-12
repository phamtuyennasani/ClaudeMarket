// Service worker của CRM: đủ để trình duyệt cho cài CRM thành ứng dụng (PWA), và nhận thông báo đẩy.
// - Trang (mở bằng thanh địa chỉ, tải lại): luôn lấy mới từ máy chủ, số liệu không bao giờ cũ. Mất mạng thì hiện
//   trang offline.html thay cho trang lỗi của trình duyệt.
// - Tệp dựng của Vite (/build/assets/*) có mã băm trong tên nên không đổi: lưu lại để mở nhanh, giữ tối đa
//   ASSET_LIMIT tệp mới nhất.
// - Yêu cầu Inertia, API, ảnh chứng từ, mọi thứ khác: đi thẳng tới máy chủ, không lưu.
// - Thông báo đẩy (Web Push qua Firebase, xem resources/js/lib/push.ts): hiện lên màn hình kể cả khi CRM chưa mở;
//   bấm vào thì mở trang của thông báo đó.
// Đổi VERSION khi sửa tệp này hoặc offline.html để máy người dùng bỏ bản cũ.

const VERSION = 'crm-v2';
const SHELL = `shell-${VERSION}`;
const ASSETS = 'assets';
const ASSET_LIMIT = 120;
const OFFLINE_URL = '/offline.html';
const SHELL_FILES = [OFFLINE_URL, '/favicon.svg', '/icons/icon-192.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(SHELL)
            .then((cache) => cache.addAll(SHELL_FILES))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key !== SHELL && key !== ASSETS)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

async function trimAssets() {
    const cache = await caches.open(ASSETS);
    const keys = await cache.keys();

    await Promise.all(
        keys
            .slice(0, Math.max(0, keys.length - ASSET_LIMIT))
            .map((key) => cache.delete(key)),
    );
}

async function asset(request) {
    const cache = await caches.open(ASSETS);
    const hit = await cache.match(request);

    if (hit) {
        return hit;
    }

    const response = await fetch(request);

    if (response.ok) {
        await cache.put(request, response.clone());
        await trimAssets();
    }

    return response;
}

async function page(request) {
    try {
        return await fetch(request);
    } catch {
        return (
            (await caches.match(OFFLINE_URL)) ??
            new Response('Mất kết nối mạng.', {
                status: 503,
                headers: { 'Content-Type': 'text/plain; charset=utf-8' },
            })
        );
    }
}

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(page(request));

        return;
    }

    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(asset(request));
    }
});

// Thông báo đẩy. Firebase gửi tin dạng JSON: { notification: { title, body }, data: { notification_id, kind, url } }
// (máy chủ dựng ở App\Support\Push\FcmClient). Trình duyệt bắt mỗi tin đẩy phải hiện một thông báo, nên tin
// không đọc được vẫn hiện một dòng chung.
self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = {};
    }

    const notice = payload.notification ?? {};
    const data = payload.data ?? {};
    const title = notice.title || data.title || 'Thông báo mới';
    const options = {
        body: notice.body || data.body || '',
        icon: '/icons/icon-192.png',
        // Cùng một thông báo gửi lại thì thay bản cũ, không chồng thêm.
        tag: data.notification_id || undefined,
        data: {
            url: typeof data.url === 'string' ? data.url : '/notifications',
        },
    };

    event.waitUntil(
        Promise.all([
            self.registration.showNotification(title, options),
            // Cửa sổ CRM đang mở cập nhật số chưa đọc trên chuông.
            self.clients
                .matchAll({ type: 'window' })
                .then((clients) =>
                    clients.forEach((client) =>
                        client.postMessage({ type: 'crm-push' }),
                    ),
                ),
        ]),
    );
});

/** Đường dẫn trong CRM của thông báo; thứ gì không thuộc CRM thì về trang Thông báo. */
function noticePath(raw) {
    try {
        const url = new URL(raw, self.location.origin);

        if (url.origin === self.location.origin) {
            return url.pathname + url.search;
        }
    } catch {
        // Đường dẫn hỏng: dùng trang Thông báo.
    }

    return '/notifications';
}

// Bấm vào thông báo: có cửa sổ CRM đang mở thì đưa nó lên và mở trang của thông báo trong đó
// (resources/js/lib/push.ts nghe tin "crm-open"); chưa mở thì mở cửa sổ mới.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const path = noticePath(event.notification.data?.url ?? '/notifications');

    event.waitUntil(
        (async () => {
            const clients = await self.clients.matchAll({ type: 'window' });
            const client =
                clients.find((item) => item.visibilityState === 'visible') ??
                clients[0];

            if (client) {
                try {
                    await client.focus();
                    client.postMessage({ type: 'crm-open', url: path });

                    return;
                } catch {
                    // Trình duyệt không cho đưa cửa sổ lên: mở cửa sổ mới bên dưới.
                }
            }

            await self.clients.openWindow(path);
        })(),
    );
});
