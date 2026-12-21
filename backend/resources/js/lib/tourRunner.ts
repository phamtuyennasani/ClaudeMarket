import { driver } from 'driver.js';
import type { DriveStep, Driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { reactive } from 'vue';
import { xsrfToken } from '@/lib/push';
import { MAIN_TOUR, PAGE_TOURS, mainTour } from '@/lib/tours';
import type { TourStep } from '@/lib/tours';
import type { Auth } from '@/types';

// Bộ chạy hướng dẫn từng bước, dựng trên Driver.js. Nội dung ở lib/tours.ts; chỗ tự mở ở TourHost.vue.
// Trạng thái (đã xem hướng dẫn nào, có tự mở không) lưu trên máy chủ để người dùng đổi máy vẫn giữ;
// ở đây giữ một bản trên trình duyệt, cập nhật ngay khi bấm rồi mới gửi lên.

export type ServerTourState = { seen: string[]; auto: boolean };

export const tourState = reactive({
    seen: new Set<string>(),
    auto: true,
    /** Khóa của hướng dẫn đang mở, null khi không mở. */
    active: null as string | null,
});

let synced = false;

/** Nhận trạng thái máy chủ chia sẻ (props.tour) sau mỗi lần chuyển trang. Cờ tự mở chỉ lấy lần đầu, vì trình duyệt đi trước. */
export function syncTourState(server: ServerTourState | null): void {
    if (server === null) {
        return;
    }

    server.seen.forEach((key) => tourState.seen.add(key));

    if (!synced) {
        tourState.auto = server.auto;
        synced = true;
    }
}

async function send(
    method: 'POST' | 'PUT',
    url: string,
    body: object,
): Promise<void> {
    try {
        await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify(body),
        });
    } catch {
        // Mất mạng thì thôi: tệ nhất là hướng dẫn hiện lại một lần ở lần đăng nhập sau.
    }
}

export function markTourSeen(key: string): void {
    if (tourState.seen.has(key)) {
        return;
    }

    tourState.seen.add(key);
    void send('POST', '/tours/seen', { key });
}

export function setTourAuto(auto: boolean): void {
    tourState.auto = auto;
    void send('PUT', '/tours/auto', { auto });
}

let current: Driver | null = null;

export function isTourActive(): boolean {
    return current?.isActive() ?? false;
}

export function stopTour(): void {
    current?.destroy();
}

function visible(element: Element | null): element is HTMLElement {
    return (
        element instanceof HTMLElement &&
        element.getClientRects().length > 0 &&
        getComputedStyle(element).visibility !== 'hidden'
    );
}

type RunOptions = {
    /** Gọi khi người dùng đi hết các bước và bấm Xong (không gọi khi đóng giữa chừng). */
    onDone?: () => void;
    /** Nút phụ ở chân bước đầu tiên. */
    extra?: { label: string; onClick: () => void };
};

/** Chạy một hướng dẫn. Đóng giữa chừng hay đi hết đều tính là đã xem. Trả về false khi không còn bước nào để hiện. */
export function runTour(
    key: string,
    steps: TourStep[],
    auth: Auth,
    options: RunOptions = {},
): boolean {
    stopTour();

    const prepared: DriveStep[] = [];

    for (const step of steps) {
        if (step.when && !step.when(auth)) {
            continue;
        }

        let element: HTMLElement | undefined;

        if (step.element) {
            // Bộ chọn có thể ghi nhiều nút đích: lấy nút đầu tiên đang hiện (trên điện thoại là nút Tiện ích).
            const found = [...document.querySelectorAll(step.element)].find(
                visible,
            );

            if (found) {
                element = found;
            } else if (!step.keepWhenHidden) {
                continue;
            }
        }

        prepared.push({
            element,
            popover: {
                title: step.title,
                description: step.body,
                side: element ? step.side : undefined,
                align: element ? step.align : undefined,
                // Bước đầu không có gì để quay lại: chỉ để nút Tiếp và nút đóng.
                showButtons:
                    prepared.length === 0
                        ? ['next', 'close']
                        : ['next', 'previous', 'close'],
            },
        });
    }

    if (prepared.length === 0) {
        return false;
    }

    let finished = false;
    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    const tour = driver({
        steps: prepared,
        animate: !reduceMotion,
        smoothScroll: !reduceMotion,
        overlayColor: '#0b1a12',
        // Giao diện tối thì nền vốn đã tối: phủ đậm hơn để vùng được chiếu sáng vẫn nổi lên.
        overlayOpacity: document.documentElement.classList.contains('dark')
            ? 0.72
            : 0.55,
        stagePadding: 6,
        stageRadius: 10,
        popoverOffset: 12,
        popoverClass: 'crm-tour',
        // Không bấm được vào vùng đang chiếu sáng, để không lỡ tay chuyển trang giữa chừng; bấm ra ngoài cũng không đóng.
        disableActiveInteraction: true,
        overlayClickBehavior: 'none',
        showButtons: ['next', 'previous', 'close'],
        showProgress: prepared.length > 1,
        progressText: '{{current}}/{{total}}',
        nextBtnText: 'Tiếp',
        prevBtnText: 'Quay lại',
        doneBtnText: 'Xong',
        closeBtnLabel: 'Đóng hướng dẫn',
        onPopoverRender: (popover, { state }) => {
            if (options.extra && state.activeIndex === 0) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'crm-tour-extra';
                button.textContent = options.extra.label;
                button.addEventListener('click', options.extra.onClick);
                popover.description.after(button);
            }
        },
        onDoneClick: () => {
            finished = true;
            tour.destroy();
        },
        onDestroyed: (_element, _step, { reason }) => {
            // Bấm phím → ở bước cuối cũng là đi hết, Driver.js báo lý do "done".
            finished ||= reason === 'done';

            if (current === tour) {
                current = null;
                tourState.active = null;
            }

            markTourSeen(key);

            if (finished) {
                options.onDone?.();
            }
        },
    });

    current = tour;
    tourState.active = key;
    tour.drive();

    return true;
}

/** Phần giới thiệu. Đi hết thì chạy tiếp hướng dẫn của trang đang mở, nếu chưa xem và đang bật tự mở. */
export function startMainTour(auth: Auth, component: () => string): boolean {
    return runTour(MAIN_TOUR, mainTour(auth), auth, {
        extra: {
            label: 'Tôi đã quen CRM, tắt hướng dẫn',
            onClick: () => {
                setTourAuto(false);
                stopTour();
            },
        },
        onDone: () => {
            const name = component();

            if (tourState.auto && !tourState.seen.has(name)) {
                window.setTimeout(() => startPageTour(name, auth), 250);
            }
        },
    });
}

export function startPageTour(component: string, auth: Auth): boolean {
    const tour = PAGE_TOURS[component];

    return tour ? runTour(component, tour.steps, auth) : false;
}
