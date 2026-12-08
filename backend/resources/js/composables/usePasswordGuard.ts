import { ref } from 'vue';

// Mật khẩu chỉ nhận chữ không dấu, số và ký hiệu trên bàn phím: bỏ khoảng trắng,
// chữ có dấu tiếng Việt và mọi ký tự ngoài bảng ASCII ngay lúc gõ hoặc dán.
const BLOCKED = /[^\x21-\x7E]/g;

export const PASSWORD_BLOCKED_HINT =
    'Mật khẩu không nhận khoảng trắng và chữ có dấu. Hãy tắt bộ gõ tiếng Việt khi nhập.';

export function cleanPassword(value: string): string {
    return value.replace(BLOCKED, '');
}

export function usePasswordGuard() {
    // Bật lên sau lần đầu có ký tự bị bỏ, để hiện câu nhắc dưới ô nhập.
    const blocked = ref(false);

    // Gắn vào @input và @compositionend của ô mật khẩu. Trả về giá trị đã lọc.
    function guard(event: Event): string {
        const input = event.target as HTMLInputElement;

        // Bộ gõ đang ghép chữ thì chưa đụng vào, đợi compositionend mới lọc.
        if ((event as InputEvent).isComposing) {
            return input.value;
        }

        const clean = cleanPassword(input.value);

        if (clean !== input.value) {
            const caret = cleanPassword(
                input.value.slice(
                    0,
                    input.selectionStart ?? input.value.length,
                ),
            ).length;

            input.value = clean;
            input.setSelectionRange(caret, caret);
            blocked.value = true;
        }

        return clean;
    }

    return { blocked, guard };
}
