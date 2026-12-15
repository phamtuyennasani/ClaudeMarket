import { dayMonth, delta, shiftDay } from '@/lib/format';
import type { CrmIcon } from '@/lib/icons';

// Phần dùng chung của ba trang trong nhóm Tổng quan (vựa, thương lái, NCC): bộ lọc kỳ, ô chỉ số so với kỳ trước,
// đường nhỏ trong ô và trục ngày của biểu đồ.

/** Bộ lọc máy chủ trả về: kỳ đang xem, kỳ trước dài bằng kỳ này, vựa đang chọn. */
export type OverviewFilters = {
    from: string;
    to: string;
    previous_from: string;
    previous_to: string;
    stall_id: number | null;
    /** Chỉ Tổng quan NCC: lọc theo một nhà cung cấp thay cho lọc vựa. */
    supplier_id?: number | null;
};

/** Một ô chỉ số: số của kỳ, ô màu so với kỳ trước, dòng phụ và đường nhỏ theo ngày. */
export type Kpi = {
    key: string;
    label: string;
    icon: CrmIcon;
    /** Lớp màu của ô biểu tượng. */
    box: string;
    /** Màu đường nhỏ. */
    stroke: string;
    value: string;
    chip: string;
    chipClass: string;
    sub: string;
    /** Điểm của đường nhỏ, từ spark(); chuỗi rỗng thì không vẽ. */
    spark: string;
};

export const UP = 'bg-brand-soft text-brand-strong';
export const DOWN = 'bg-danger-bg text-danger-fg';
export const FLAT = 'bg-idle-bg text-idle-fg';

/** Phần trăm so với kỳ trước. $costly: số càng tăng càng xấu (chi phí, nợ), tăng thì tô đỏ. */
export function change(
    current: number | null,
    previous: number | null,
    costly = false,
): { chip: string; chipClass: string } {
    const pc =
        current === null || previous === null ? null : delta(current, previous);

    if (pc === null) {
        return { chip: 'Kỳ đầu', chipClass: FLAT };
    }

    return {
        chip: `${pc >= 0 ? '▲' : '▼'} ${new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 }).format(Math.abs(pc))}%`,
        chipClass: (costly ? pc <= 0 : pc >= 0) ? UP : DOWN,
    };
}

/** Điểm của đường nhỏ 44×24 trong ô chỉ số. */
export function spark(values: number[]): string {
    if (values.length === 0) {
        return '';
    }

    if (values.length === 1) {
        return '1,12 43,12';
    }

    const min = Math.min(...values);
    const span = Math.max(...values) - min || 1;

    return values
        .map(
            (v, i) =>
                `${(1 + (i / (values.length - 1)) * 42).toFixed(1)},${(21 - ((v - min) / span) * 18).toFixed(1)}`,
        )
        .join(' ');
}

/** Giá trị của từng ngày trong $dates; ngày không có dòng nào là 0. */
export function series<T extends { date: string }>(
    rows: T[],
    dates: string[],
    pick: (row: T) => number,
): number[] {
    const map = new Map(rows.map((row) => [row.date, pick(row)]));

    return dates.map((day) => map.get(day) ?? 0);
}

/** Các ngày của một khoảng, từ đầu tới cuối. */
export function daysOf(from: string, to: string): string[] {
    const out: string[] = [];

    for (let day = from; day <= to; day = shiftDay(day, 1)) {
        out.push(day);
    }

    return out;
}

/** Đơn vị trục dọc theo giá trị lớn nhất. */
export function moneyUnit(max: number): { scale: number; name: string } {
    return max >= 4_000_000_000
        ? { scale: 1_000_000_000, name: 'tỷ đồng' }
        : max >= 4_000_000
          ? { scale: 1_000_000, name: 'triệu đồng' }
          : max >= 4_000
            ? { scale: 1_000, name: 'nghìn đồng' }
            : { scale: 1, name: 'đồng' };
}

const WEEKDAY = [
    'Chủ nhật',
    'Thứ Hai',
    'Thứ Ba',
    'Thứ Tư',
    'Thứ Năm',
    'Thứ Sáu',
    'Thứ Bảy',
];

/** Nhãn trục ngang (ngày/tháng) và tiêu đề khi rê chuột (thứ, ngày/tháng). */
export function chartAxis(days: string[]): {
    labels: string[];
    titles: string[];
} {
    return {
        labels: days.map((d) => dayMonth(d)),
        titles: days.map(
            (d) =>
                `${WEEKDAY[new Date(`${d}T00:00:00Z`).getUTCDay()]}, ${dayMonth(d)}`,
        ),
    };
}

export function rangeShort(from: string, to: string): string {
    return from === to ? dayMonth(from) : `${dayMonth(from)} – ${dayMonth(to)}`;
}

/** Phần trăm $part trên $whole, một chữ số lẻ. */
export function percent(part: number, whole: number): string {
    return whole > 0
        ? new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 1 }).format(
              (part / whole) * 100,
          )
        : '0';
}
