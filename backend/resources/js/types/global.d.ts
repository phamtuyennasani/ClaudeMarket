import type { Directive } from 'vue';
import type { PushConfig } from '@/lib/push';
import type { ServerTourState } from '@/lib/tourRunner';
import type { AppRelease, Auth, Flash, Nav } from '@/types/auth';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            nav: Nav;
            /** Cấu hình Firebase để bật thông báo đẩy trên trình duyệt; null khi máy chủ chưa cài. */
            push: PushConfig | null;
            /** Bản APK app vựa mới nhất trên máy chủ; null khi chưa có bản nào hoặc ở trang đăng nhập. */
            app_release: AppRelease | null;
            flash: Flash;
            /** Hướng dẫn từng bước: các hướng dẫn đã xem, có tự mở ở trang mới không; null ở trang đăng nhập. */
            tour: ServerTourState | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
