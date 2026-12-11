import { createInertiaApp } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { initializeTheme } from '@/composables/useAppearance';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializePwa } from '@/lib/pwa';

const appName = import.meta.env.VITE_APP_NAME || 'ClaudeMarket';

// Giao diện sáng, tối hoặc theo hệ điều hành, theo lựa chọn đã lưu. Gọi trước khi dựng trang.
initializeTheme();

// Service worker và nút cài CRM thành ứng dụng (lib/pwa.ts).
initializePwa();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        return name.startsWith('auth/') ? AuthLayout : AppLayout;
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    // Gắn lên thành phần bọc ô nhập (ô tiền) thì đưa con trỏ vào ô nhập bên trong.
                    const target = el.matches('input, textarea, select, button')
                        ? el
                        : el.querySelector<HTMLElement>(
                              'input, textarea, select',
                          );

                    target?.focus();
                }
            },
        });
    },
    progress: {
        color: '#0D8558',
    },
});

// This will listen for flash toast data from the server...
initializeFlashToast();
