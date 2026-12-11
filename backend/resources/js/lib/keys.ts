// Tên phím hiện trên màn hình theo máy đang dùng. Máy Apple (macOS, iPad gắn bàn phím) dùng phím Command (⌘)
// thay cho Ctrl và ghi phím Enter là Return, đúng chữ in trên bàn phím. Chỗ bắt phím tắt vẫn nhận cả Ctrl lẫn ⌘,
// ở đây chỉ đổi chữ hiển thị.

type NavigatorWithHints = Navigator & {
    userAgentData?: { platform?: string };
};

export function isApplePlatform(): boolean {
    if (typeof navigator === 'undefined') {
        return false;
    }

    const nav = navigator as NavigatorWithHints;
    // iPad đời mới báo mình là "MacIntel", vẫn khớp.
    const platform =
        nav.userAgentData?.platform || nav.platform || nav.userAgent;

    return /mac|iphone|ipad|ipod/i.test(platform);
}

export type KeyLabels = {
    /** Phím tắt mở ô tìm chức năng. */
    search: string;
    /** Cùng phím tắt đó, viết theo thuộc tính aria-keyshortcuts. */
    searchAria: string;
    enter: string;
    /** Phím giữ kèm chữ trong các phím tắt Tạo mới: ⌘ trên máy Apple, Ctrl trên máy khác. */
    mod: string;
    /** Phím đó viết theo aria-keyshortcuts. */
    modAria: string;
    /** Phím tắt thu gọn, mở thanh bên. */
    sidebar: string;
    /** Cùng phím tắt đó, viết theo aria-keyshortcuts. */
    sidebarAria: string;
};

export function keyLabels(apple = isApplePlatform()): KeyLabels {
    return apple
        ? {
              search: '⌘K',
              searchAria: 'Meta+K',
              enter: 'Return',
              mod: '⌘',
              modAria: 'Meta',
              sidebar: '⇧⌘S',
              sidebarAria: 'Meta+Shift+S',
          }
        : {
              search: 'Ctrl K',
              searchAria: 'Control+K',
              enter: 'Enter',
              mod: 'Ctrl',
              modAria: 'Control',
              sidebar: 'Ctrl Shift S',
              sidebarAria: 'Control+Shift+S',
          };
}

/** Tên phím của máy đang mở trang, tính một lần lúc tải. */
export const keys = keyLabels();
