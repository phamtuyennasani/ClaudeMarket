// Service worker của CRM: đủ để trình duyệt cho cài CRM thành ứng dụng (PWA).
// - Trang (mở bằng thanh địa chỉ, tải lại): luôn lấy mới từ máy chủ, số liệu không bao giờ cũ. Mất mạng thì hiện
//   trang offline.html thay cho trang lỗi của trình duyệt.
// - Tệp dựng của Vite (/build/assets/*) có mã băm trong tên nên không đổi: lưu lại để mở nhanh, giữ tối đa
//   ASSET_LIMIT tệp mới nhất.
// - Yêu cầu Inertia, API, ảnh chứng từ, mọi thứ khác: đi thẳng tới máy chủ, không lưu.
// Đổi VERSION khi sửa tệp này hoặc offline.html để máy người dùng bỏ bản cũ.

const VERSION = 'crm-v1';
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
