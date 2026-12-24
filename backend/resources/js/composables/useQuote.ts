import { onScopeDispose, ref, shallowRef } from 'vue';

export type QuoteError = {
    /** Mã lỗi nghiệp vụ của máy chủ; "NETWORK" khi không gọi được. */
    code: string;
    message: string;
};

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** Gọi một lệnh JSON của CRM. Lỗi nào cũng trả về thành câu tiếng Việt để hiện ngay trong ngăn. */
export async function fetchJson<T>(
    url: string,
    body?: unknown,
): Promise<{ data: T; error: null } | { data: null; error: QuoteError }> {
    try {
        const response = await fetch(url, {
            method: body === undefined ? 'GET' : 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            credentials: 'same-origin',
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        const json = await response.json();

        return response.ok
            ? { data: json as T, error: null }
            : {
                  data: null,
                  error: {
                      code: json.code ?? String(response.status),
                      message:
                          response.status >= 500 || !json.message
                              ? 'Máy chủ đang lỗi. Thử lại sau ít phút.'
                              : json.message,
                  },
              };
    } catch {
        return {
            data: null,
            error: {
                code: 'NETWORK',
                message:
                    'Chưa kết nối được máy chủ. Kiểm tra mạng rồi thử lại.',
            },
        };
    }
}

/**
 * Tính thử trên máy chủ trong lúc đang nhập: chờ ngừng gõ rồi mới hỏi, câu trả lời của lần hỏi cũ về muộn
 * thì bỏ. `result` chỉ có giá trị khi khớp với các số đang nhập.
 */
export function useQuote<T>(delay = 350) {
    const result = shallowRef<T | null>(null);
    const error = ref<QuoteError | null>(null);
    const loading = ref(false);
    let ticket = 0;
    let timer: ReturnType<typeof setTimeout> | undefined;

    function clear() {
        ticket++;
        clearTimeout(timer);
        result.value = null;
        error.value = null;
        loading.value = false;
    }

    function ask(url: string, body: unknown) {
        clear();
        loading.value = true;
        const asked = ticket;

        timer = setTimeout(async () => {
            const answer = await fetchJson<T>(url, body);

            if (asked === ticket) {
                result.value = answer.data;
                error.value = answer.error;
                loading.value = false;
            }
        }, delay);
    }

    onScopeDispose(clear);

    return { result, error, loading, ask, clear };
}
