/**
 * Tiến độ và một phản hồi cuối. Không hiển thị token, văn bản hay JSON thô do AI gửi.
 * Giữ đường JSON để tương thích tab cũ và các lỗi trả trước khi mở luồng.
 */
export async function readMamResponse(
    response: Response,
    progress: (label: string, step?: number) => void,
): Promise<Response> {
    if (
        !response.ok ||
        !response.headers.get('Content-Type')?.includes('application/x-ndjson')
    )
        return response;
    const reader = response.body?.getReader();
    if (!reader) throw new Error('Thiếu luồng phản hồi.');
    const decoder = new TextDecoder();
    let pending = '';
    try {
        for (;;) {
            const { value, done } = await reader.read();
            pending += decoder.decode(value, { stream: !done });
            const lines = pending.split('\n');
            pending = lines.pop() ?? '';
            for (const line of lines) {
                if (!line.trim()) continue;
                const frame = JSON.parse(line);
                if (typeof frame.progress === 'string') {
                    progress(
                        frame.progress,
                        Number.isInteger(frame.step) ? frame.step : undefined,
                    );
                } else if (
                    Number.isInteger(frame.status) &&
                    frame.answer != null
                ) {
                    return new Response(JSON.stringify(frame.answer), {
                        status: frame.status,
                        headers: { 'Content-Type': 'application/json' },
                    });
                }
            }
            if (done) throw new Error('Phản hồi chưa đầy đủ.');
        }
    } finally {
        reader.releaseLock();
    }
}
