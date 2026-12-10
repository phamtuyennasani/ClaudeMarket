import type { ComputedRef, Ref } from 'vue';
import { computed, ref } from 'vue';
import type { Appearance, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export type UseAppearanceReturn = {
    appearance: Ref<Appearance>;
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    updateAppearance: (value: Appearance) => void;
    cycleAppearance: () => void;
};

// Giao diện sáng, tối hoặc theo hệ điều hành. Lựa chọn lưu ở localStorage và cookie "appearance":
// cookie để máy chủ (HandleAppearance) gắn sẵn lớp .dark vào <html>, trang không nháy trắng trước khi tối.
const STORAGE_KEY = 'appearance';

/** Thứ tự khi bấm nút trên thanh trên: Sáng, Tối, Tự động rồi quay lại Sáng. */
export const APPEARANCE_ORDER: Appearance[] = ['light', 'dark', 'system'];

export const APPEARANCE_LABELS: Record<Appearance, string> = {
    light: 'Sáng',
    dark: 'Tối',
    system: 'Tự động',
};

const appearance = ref<Appearance>('system');
const systemDark = ref(false);

const resolvedAppearance = computed<ResolvedAppearance>(() => {
    if (appearance.value === 'system') {
        return systemDark.value ? 'dark' : 'light';
    }

    return appearance.value;
});

function isAppearance(value: unknown): value is Appearance {
    return value === 'light' || value === 'dark' || value === 'system';
}

function readCookie(): string | null {
    const match = document.cookie.match(/(?:^|;\s*)appearance=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : null;
}

function readStored(): Appearance {
    try {
        const saved = localStorage.getItem(STORAGE_KEY);

        if (isAppearance(saved)) {
            return saved;
        }
    } catch {
        // Trình duyệt chặn localStorage thì dùng cookie.
    }

    const cookie = readCookie();

    return isAppearance(cookie) ? cookie : 'system';
}

function persist(value: Appearance): void {
    try {
        localStorage.setItem(STORAGE_KEY, value);
    } catch {
        // Không lưu được vào localStorage thì cookie vẫn giữ lựa chọn.
    }

    document.cookie = `${STORAGE_KEY}=${value}; path=/; max-age=${60 * 60 * 24 * 365}; SameSite=Lax`;
}

/** Gắn hoặc gỡ lớp .dark; tắt chuyển động màu trong lúc đổi để cả trang đổi cùng lúc. */
function applyTheme(): void {
    const root = document.documentElement;
    const dark = resolvedAppearance.value === 'dark';

    if (root.classList.contains('dark') === dark) {
        return;
    }

    root.classList.add('crm-theme-switch');
    root.classList.toggle('dark', dark);
    requestAnimationFrame(() =>
        requestAnimationFrame(() =>
            root.classList.remove('crm-theme-switch'),
        ),
    );
}

/** Gọi một lần khi ứng dụng khởi động: đọc lựa chọn đã lưu, theo dõi hệ điều hành và các tab khác. */
export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const media = window.matchMedia('(prefers-color-scheme: dark)');

    systemDark.value = media.matches;
    appearance.value = readStored();
    applyTheme();

    media.addEventListener('change', (event) => {
        systemDark.value = event.matches;
        applyTheme();
    });

    // Đổi giao diện ở tab khác thì tab này theo luôn.
    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE_KEY && isAppearance(event.newValue)) {
            appearance.value = event.newValue;
            applyTheme();
        }
    });
}

export function useAppearance(): UseAppearanceReturn {
    function updateAppearance(value: Appearance): void {
        appearance.value = value;
        persist(value);
        applyTheme();
    }

    function cycleAppearance(): void {
        const index = APPEARANCE_ORDER.indexOf(appearance.value);

        updateAppearance(
            APPEARANCE_ORDER[(index + 1) % APPEARANCE_ORDER.length],
        );
    }

    return {
        appearance,
        resolvedAppearance,
        updateAppearance,
        cycleAppearance,
    };
}
