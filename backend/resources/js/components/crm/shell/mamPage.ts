// Không gửi URL, từ khóa tìm kiếm hoặc nội dung của trang đến dịch vụ AI.
export function mamPage(url: string, filters?: unknown) {
    const { pathname, searchParams } = new URL(url, 'https://crm.invalid');
    const detail = pathname.match(/^\/(customers|shifts|receipts)\/(\d+)\/?$/);
    if (detail) {
        const [, dataset, id] = detail;
        const label =
            dataset === 'customers'
                ? 'Khách đang xem'
                : dataset === 'shifts'
                  ? 'Ca đang xem'
                  : 'Phiếu đang xem';
        const prompt =
            dataset === 'customers'
                ? 'Khách này còn nợ bao nhiêu và lần thu gần nhất khi nào?'
                : dataset === 'shifts'
                  ? 'Tóm tắt ca này giúp mình'
                  : 'Kiểm tra chi tiết phiếu này';
        return {
            label,
            prompt,
            fields: { dataset, id } as Record<string, string>,
        };
    }
    const sets: Record<string, string> = {
        '/shifts': 'shifts',
        '/receipts': 'receipts',
        '/reports/stall-revenue': 'sales',
    };
    const dataset = sets[pathname];
    if (!dataset) return null;
    const fields: Record<string, string> = { dataset };
    // Báo cáo có kỳ mặc định từ Laravel ngay cả khi URL chưa có ngày.
    if (dataset === 'sales' && filters && typeof filters === 'object') {
        for (const key of ['from', 'to']) {
            const value = (filters as Record<string, unknown>)[key];
            if (typeof value === 'string') searchParams.set(key, value);
        }
    }
    for (const [name, value] of searchParams) {
        if (!value || ['page', 'per_page', 'sort', 'order'].includes(name))
            continue;
        if (name === 'stall_id' && /^[1-9]\d*$/.test(value))
            fields.stall_id = value;
        else if (
            ['from', 'to'].includes(name) &&
            /^\d{4}-\d{2}-\d{2}$/.test(value)
        )
            fields[name] = value;
        else if (
            name === 'slot' &&
            ['full', 'morning', 'night'].includes(value)
        )
            fields.slot = value;
        else if (
            name === 'status' &&
            [
                'open',
                'closed',
                'pending',
                'confirmed',
                'waiting',
                'received',
                'draft',
                'completed',
                'cancelled',
                'short',
            ].includes(value)
        )
            fields.state = value;
        else fields.unsupported = '1';
    }
    if (!!fields.from !== !!fields.to || (dataset === 'sales' && !fields.from))
        fields.unsupported = '1';
    const prompt =
        dataset === 'shifts'
            ? 'Đếm số ca theo từng vựa với bộ lọc trên màn hình'
            : dataset === 'sales'
              ? 'Tính doanh thu theo từng vựa với bộ lọc trên màn hình'
              : 'Đếm số phiếu theo từng trạng thái với bộ lọc trên màn hình';
    return {
        label:
            dataset === 'shifts'
                ? 'Danh sách ca'
                : dataset === 'sales'
                  ? 'Doanh thu vựa'
                  : 'Danh sách phiếu',
        prompt,
        fields,
    };
}
