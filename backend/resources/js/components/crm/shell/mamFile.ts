// Trích văn bản ngay trong trình duyệt. Chỉ bản nháp do chủ CRM duyệt được lưu.
const limit = 16000;
function checkText(text: string) {
    const clean = text.replaceAll('\u0000', '').replace(/\r\n?/g, '\n').trim();
    if (!clean)
        throw new Error(
            'Tệp không có văn bản đọc được. Nếu là bản quét, hãy nhận dạng chữ trước khi nhập.',
        );
    if (Array.from(clean).length > limit)
        throw new Error(
            'Tài liệu vượt 16.000 ký tự. Bạn tách theo từng quy trình để giữ đủ nội dung nhé.',
        );
    return clean;
}
async function pdfText(bytes: Uint8Array) {
    const pdf = await import('pdfjs-dist');
    const { default: url } =
        await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
    pdf.GlobalWorkerOptions.workerSrc = url;
    const job = pdf.getDocument({
        data: bytes,
        disableFontFace: true,
        useSystemFonts: false,
        stopAtErrors: true,
    });
    try {
        const doc = await job.promise;
        if (doc.numPages > 80)
            throw new Error(
                'Mỗi tệp chỉ đọc tối đa 80 trang PDF. Bạn tách nhỏ tệp nhé.',
            );
        const pages: string[] = [];
        for (let n = 1; n <= doc.numPages; n++) {
            const page = await doc.getPage(n);
            const text = await page.getTextContent();
            const body = text.items
                .map((i) => ('str' in i ? i.str + (i.hasEOL ? '\n' : ' ') : ''))
                .join('')
                .replace(/[ \t]+\n/g, '\n')
                .trim();
            page.cleanup();
            if (body) pages.push('# Trang ' + n + '\n' + body);
            if (pages.join('\n\n').length > limit * 2)
                throw new Error('Tài liệu dài hơn 16.000 ký tự.');
        }
        return pages.join('\n\n');
    } finally {
        await job.destroy();
    }
}
async function wordText(bytes: Uint8Array) {
    const { unzipSync } = await import('fflate');
    const doc = unzipSync(bytes, {
        filter: (entry) =>
            entry.name === 'word/document.xml' &&
            entry.originalSize <= 4 * 1024 * 1024,
    })['word/document.xml'];
    if (!doc || doc.length > 4 * 1024 * 1024)
        throw new Error(
            'Không tìm thấy phần văn bản Word phù hợp. Bạn lưu lại thành DOCX nhé.',
        );
    const xml = new TextDecoder('utf-8', { fatal: true }).decode(doc);
    if (/<!DOCTYPE/i.test(xml)) throw new Error('Định dạng Word không hỗ trợ.');
    const dom = new DOMParser().parseFromString(xml, 'application/xml');
    if (dom.querySelector('parsererror'))
        throw new Error('Không đọc được cấu trúc Word.');
    return Array.from(dom.getElementsByTagNameNS('*', 'p'))
        .map((p) =>
            Array.from(p.getElementsByTagNameNS('*', 't'))
                .map((t) => t.textContent)
                .join('')
                .trim(),
        )
        .filter(Boolean)
        .join('\n');
}
export async function readMamFile(file: File) {
    if (
        !/\.(md|txt|pdf|docx)$/i.test(file.name) ||
        file.size > 10 * 1024 * 1024
    )
        throw new Error('Chọn PDF, DOCX, Markdown hoặc TXT tối đa 10 MB.');
    const bytes = new Uint8Array(await file.arrayBuffer());
    const body = /\.pdf$/i.test(file.name)
        ? await pdfText(bytes)
        : /\.docx$/i.test(file.name)
          ? await wordText(bytes)
          : new TextDecoder('utf-8', { fatal: true }).decode(bytes);
    return checkText(body);
}
