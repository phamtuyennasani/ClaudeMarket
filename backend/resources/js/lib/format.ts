// Định dạng số, tiền và ngày cho CRM. Máy chủ trả tiền là số nguyên đồng, số lượng là số thập phân,
// ngày là "năm-tháng-ngày" và thời điểm là ISO 8601 theo giờ nghiệp vụ.

const TZ = 'Asia/Ho_Chi_Minh';

const integer = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 });
const decimal = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
const oneDigit = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 });

/** Giá trị trống trên bảng. */
export const DASH = '—';

/** 1515000 thành "1.515.000đ". Chưa có số thì là gạch ngang, không phải 0. */
export function money(value: number | null | undefined): string {
    return value === null || value === undefined
        ? DASH
        : `${integer.format(value)}đ`;
}

/** Số tiền không kèm chữ đ, dùng trong ô nhập và cột đã ghi đơn vị ở tiêu đề. */
export function number(value: number | null | undefined): string {
    return value === null || value === undefined ? DASH : integer.format(value);
}

/** Số lớn viết gọn cho ô chỉ số: "18,4 triệu", "1,2 tỷ", "515 nghìn". */
export function moneyShort(value: number | null | undefined): string {
    if (value === null || value === undefined) {
        return DASH;
    }

    const abs = Math.abs(value);

    if (abs >= 1_000_000_000) {
        return `${oneDigit.format(value / 1_000_000_000)} tỷ`;
    }

    if (abs >= 1_000_000) {
        return `${oneDigit.format(value / 1_000_000)} triệu`;
    }

    if (abs >= 10_000) {
        return `${integer.format(value / 1_000)} nghìn`;
    }

    return `${integer.format(value)}đ`;
}

/** Số điện thoại mười số viết tách nhóm cho dễ đọc: "0908555214" thành "0908 555 214". Dạng khác thì giữ nguyên. */
export function phone(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    const digits = value.replace(/\s+/g, '');

    return /^0\d{9}$/.test(digits)
        ? `${digits.slice(0, 4)} ${digits.slice(4, 7)} ${digits.slice(7)}`
        : value;
}

/** Số tiền tính bằng triệu đồng, một chữ số lẻ, cho biểu đồ đã ghi đơn vị ở tiêu đề: 5671000 thành "5,7". */
export function millions(value: number): string {
    return oneDigit.format(value / 1_000_000);
}

/** Số lượng, tối đa ba chữ số lẻ: 2,5. */
export function qty(value: number | null | undefined, unit?: string): string {
    if (value === null || value === undefined) {
        return DASH;
    }

    return unit ? `${decimal.format(value)} ${unit}` : decimal.format(value);
}

/** Dung lượng tệp: "32 KB", "1,2 MB". */
export function fileSize(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined) {
        return DASH;
    }

    return bytes < 1024 * 1024
        ? `${integer.format(Math.max(1, Math.round(bytes / 1024)))} KB`
        : `${oneDigit.format(bytes / 1024 / 1024)} MB`;
}

/** Số có dấu, dùng cho số chênh: "+2", "-1,5". */
export function signed(value: number, unit?: string): string {
    const text = `${value > 0 ? '+' : ''}${decimal.format(value)}`;

    return unit ? `${text} ${unit}` : text;
}

/** Phần trăm thay đổi so với kỳ trước; kỳ trước bằng 0 thì không tính được. */
export function delta(current: number, previous: number): number | null {
    return previous === 0
        ? null
        : Math.round(((current - previous) / Math.abs(previous)) * 1000) / 10;
}

export function percent(value: number | null): string {
    return value === null
        ? DASH
        : `${value > 0 ? '+' : ''}${oneDigit.format(value)}%`;
}

function parts(value: string): Date | null {
    // "2026-12-08" không kèm giờ thì coi là ngày theo giờ nghiệp vụ, tránh lệch một ngày do múi giờ của máy.
    const date = /^\d{4}-\d{2}-\d{2}$/.test(value)
        ? new Date(`${value}T00:00:00+07:00`)
        : new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

function formatWith(
    value: string | null | undefined,
    options: Intl.DateTimeFormatOptions,
): string {
    if (!value) {
        return DASH;
    }

    const date = parts(value);

    return date === null
        ? DASH
        : new Intl.DateTimeFormat('vi-VN', {
              timeZone: TZ,
              ...options,
          }).format(date);
}

/** "08/12/2026". */
export function date(value: string | null | undefined): string {
    return formatWith(value, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
}

/** "08/12". */
export function dayMonth(value: string | null | undefined): string {
    // Trình duyệt viết ngày và tháng tiếng Việt là "08-12"; đổi sang gạch chéo cho khớp với "08/12/2026".
    return formatWith(value, { day: '2-digit', month: '2-digit' }).replace(
        '-',
        '/',
    );
}

/** "13:42". */
export function time(value: string | null | undefined): string {
    return formatWith(value, {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });
}

/** "08/12 13:42", hoặc "Hôm nay 13:42", "Hôm qua 22:30" khi gần đây. */
export function dateTime(value: string | null | undefined): string {
    if (!value) {
        return DASH;
    }

    const day = isoDay(value);
    const today = isoDay(new Date().toISOString());

    if (day === today) {
        return `Hôm nay ${time(value)}`;
    }

    if (day === shiftDay(today, -1)) {
        return `Hôm qua ${time(value)}`;
    }

    return `${dayMonth(value)} ${time(value)}`;
}

/** Ngày "năm-tháng-ngày" của một thời điểm theo giờ nghiệp vụ. */
export function isoDay(value: string): string {
    const date = parts(value) ?? new Date();

    return new Intl.DateTimeFormat('en-CA', {
        timeZone: TZ,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(date);
}

/** Cộng hoặc trừ số ngày vào một ngày "năm-tháng-ngày". */
export function shiftDay(day: string, amount: number): string {
    const date = new Date(`${day}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + amount);

    return date.toISOString().slice(0, 10);
}

export function today(): string {
    return isoDay(new Date().toISOString());
}

/** Viết thường chữ đầu để đặt tên vào giữa câu: "Ca sáng 15/12" thành "ca sáng 15/12". */
export function lower(value: string | null | undefined): string {
    return value ? value.charAt(0).toLowerCase() + value.slice(1) : '';
}

/** Bỏ dấu và viết thường để tìm kiểu gõ không dấu: "Tồn kho" thành "ton kho". */
export function fold(value: string | null | undefined): string {
    return (value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/\u0111/g, 'd')
        .replace(/\u0110/g, 'D')
        .toLowerCase()
        .trim();
}
