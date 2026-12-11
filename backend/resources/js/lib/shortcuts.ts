import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { ref } from 'vue';
import { isApplePlatform, keys } from '@/lib/keys';
import { CREATE, NAV, canAct, canOpen } from '@/lib/nav';
import type { CreateEntry, NavEntry } from '@/lib/nav';
import type { Auth } from '@/types';

// Phím tắt theo nhóm của CRM, phím của từng mục khai báo ở lib/nav.ts:
// - Đi tới trang: bấm G, nhả ra rồi bấm phím của trang (G rồi K mở Tồn kho). Chỉ chạy khi con trỏ không nằm trong ô
//   gõ chữ, để gõ chữ "g" vào ô tìm hay ô ghi chú không làm nhảy trang.
// - Tạo mới: giữ Ctrl (⌘ trên máy Mac) rồi bấm chữ của loại (Ctrl+I lập phiếu nhập hàng). Chạy được cả khi đang gõ
//   trong ô nhập. Trên máy Mac chỉ nhận ⌘: Control + chữ trong ô nhập là phím sửa chữ của macOS.
// - Thu gọn, mở thanh bên: Ctrl+Shift+S (⌘+Shift+S trên máy Mac). Chạy được cả khi đang gõ trong ô nhập. Không dùng
//   riêng Ctrl+Shift vì đó là phím chuyển kiểu gõ của Unikey, EVKey và phím đổi bàn phím của Windows.
// Đang mở hộp thoại thì các nhóm đều không chạy (tổ hợp có Ctrl/⌘ vẫn bị giữ lại, không rơi về trình duyệt).

export type ShortcutGroup = 'go' | 'create';

/** Phím mở đầu của nhóm Đi tới trang. */
export const GO_PREFIX = 'g';

export const GROUP_TITLE: Record<ShortcutGroup, string> = {
    go: 'Đi tới trang',
    create: 'Tạo mới',
};

/** Thời gian chờ phím thứ hai sau G. */
const WAIT_MS = 2000;

const apple = isApplePlatform();

/** Chữ in trên phím. */
export function keyCap(key: string): string {
    return key.toUpperCase();
}

/** Các phím hiện trên màn hình: [G, K] cho Đi tới trang, [⌘I] hoặc [Ctrl I] cho Tạo mới. */
export function shortcutCaps(group: ShortcutGroup, key: string): string[] {
    return group === 'go'
        ? [keyCap(GO_PREFIX), keyCap(key)]
        : [`${keys.mod}${apple ? '' : ' '}${keyCap(key)}`];
}

/** Cách đọc một phím tắt: "G rồi K", "⌘I", "Ctrl+I". */
export function shortcutText(group: ShortcutGroup, key: string): string {
    return group === 'go'
        ? `${keyCap(GO_PREFIX)} rồi ${keyCap(key)}`
        : `${keys.mod}${apple ? '' : '+'}${keyCap(key)}`;
}

const TEXTLESS_INPUTS = new Set([
    'checkbox',
    'radio',
    'button',
    'submit',
    'reset',
    'range',
    'color',
    'file',
    'image',
]);

/** Con trỏ đang ở chỗ gõ chữ: ô nhập, ô chọn, vùng soạn thảo. Ô đánh dấu, nút bấm thì không tính. */
export function isTypingTarget(target: EventTarget | null): boolean {
    if (target instanceof HTMLInputElement) {
        return !TEXTLESS_INPUTS.has(target.type);
    }

    if (
        target instanceof HTMLTextAreaElement ||
        target instanceof HTMLSelectElement
    ) {
        return true;
    }

    return target instanceof HTMLElement && target.isContentEditable;
}

/** Đang mở hộp thoại, ngăn kéo hay bảng chọn ngày: phím tắt nhường cho nó. */
function overlayOpen(): boolean {
    return (
        document.querySelector('[role="dialog"], [role="alertdialog"]') !== null
    );
}

/** Phím một chữ dùng được lúc này: không giữ Ctrl, ⌘, Alt, không đang gõ chữ hay mở hộp thoại. */
export function shortcutAllowed(event: KeyboardEvent): boolean {
    return (
        !event.ctrlKey &&
        !event.metaKey &&
        !event.altKey &&
        !event.isComposing &&
        !isTypingTarget(event.target) &&
        !overlayOpen()
    );
}

/** Đang giữ đúng phím Tạo mới của máy (⌘ trên Mac, Ctrl trên máy khác) và không giữ thêm phím nào. */
function createModifier(event: KeyboardEvent): boolean {
    const mod = apple
        ? event.metaKey && !event.ctrlKey
        : event.ctrlKey && !event.metaKey;

    return mod && !event.altKey && !event.shiftKey;
}

/** Chữ của phím vừa bấm. Bàn phím không ra chữ Latinh thì đọc theo vị trí phím. */
export function pressedKey(event: KeyboardEvent): string {
    const key = event.key.toLowerCase();

    if (/^[a-z]$/.test(key)) {
        return key;
    }

    const physical = /^Key([A-Z])$/.exec(event.code);

    return physical ? physical[1].toLowerCase() : key;
}

/** Các mục người dùng mở được bằng phím tắt, theo quyền. */
export function shortcutTargets(auth: Auth): {
    go: NavEntry[];
    create: CreateEntry[];
} {
    return {
        go: NAV.flatMap((group) => group.items).filter((item) =>
            canOpen(auth, item.feature),
        ),
        create: CREATE.filter((entry) => canAct(auth, entry.feature)),
    };
}

/** Vừa bấm G, đang chờ phím của trang: hiện dòng nhắc ở cuối màn hình. */
export const goPending = ref(false);

let timer: ReturnType<typeof setTimeout> | undefined;

/** Thôi chờ phím thứ hai. */
export function cancelPending() {
    clearTimeout(timer);
    goPending.value = false;
}

/** Ctrl/⌘ + chữ của một loại Tạo mới: mở trang tạo. Trả về true khi phím này là phím Tạo mới. */
function handleCreate(event: KeyboardEvent, auth: Auth): boolean {
    if (!createModifier(event) || event.isComposing) {
        return false;
    }

    const key = pressedKey(event);
    const entry = shortcutTargets(auth).create.find(
        (item) => item.shortcut === key,
    );

    if (!entry) {
        return false;
    }

    // Giữ phím lại kể cả khi đang mở hộp thoại, để trình duyệt không làm việc riêng của nó (Ctrl+D đánh dấu trang...).
    event.preventDefault();
    cancelPending();

    if (!overlayOpen()) {
        router.visit(entry.href);
    }

    return true;
}

/** Chữ của phím thu gọn, mở thanh bên, giữ kèm Ctrl (⌘ trên Mac) và Shift. */
export const SIDEBAR_KEY = 's';

/** Ctrl+Shift+S (⌘+Shift+S trên Mac): thu gọn hoặc mở thanh bên. Trả về true khi phím này là phím thanh bên. */
function handleSidebar(event: KeyboardEvent, toggle: () => void): boolean {
    const mod = apple
        ? event.metaKey && !event.ctrlKey
        : event.ctrlKey && !event.metaKey;

    if (
        !mod ||
        !event.shiftKey ||
        event.altKey ||
        event.isComposing ||
        pressedKey(event) !== SIDEBAR_KEY
    ) {
        return false;
    }

    // Giữ phím lại để trình duyệt không làm việc riêng (Edge chụp trang, Firefox chụp màn hình bằng Ctrl+Shift+S).
    event.preventDefault();
    cancelPending();

    if (!event.repeat && !overlayOpen()) {
        toggle();
    }

    return true;
}

/** Gắn phím tắt cho cả CRM. Khung trang gọi một lần. */
export function useShortcuts(
    auth: () => Auth,
    actions: { toggleSidebar: () => void },
) {
    useEventListener(window, 'keydown', (event: KeyboardEvent) => {
        if (
            event.defaultPrevented ||
            handleSidebar(event, actions.toggleSidebar) ||
            handleCreate(event, auth())
        ) {
            return;
        }

        if (!shortcutAllowed(event)) {
            cancelPending();

            return;
        }

        const key = pressedKey(event);

        if (goPending.value) {
            if (['shift', 'capslock'].includes(key)) {
                return;
            }

            cancelPending();
            const entry = shortcutTargets(auth()).go.find(
                (item) => item.shortcut === key,
            );

            if (key === 'escape' || entry) {
                event.preventDefault();
            }

            if (entry) {
                router.visit(entry.href);
            }

            return;
        }

        if (!event.repeat && key === GO_PREFIX) {
            event.preventDefault();
            goPending.value = true;
            clearTimeout(timer);
            timer = setTimeout(cancelPending, WAIT_MS);
        }
    });
}
