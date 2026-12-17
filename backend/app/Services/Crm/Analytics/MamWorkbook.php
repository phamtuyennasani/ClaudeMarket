<?php

namespace App\Services\Crm\Analytics;

use Illuminate\Support\Str;
use PharData;
use RuntimeException;

/** Xuất một trang tính. Tên bắt đầu bằng dấu bằng vẫn được ghi dưới dạng văn bản. */
final class MamWorkbook
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @param array<string,mixed> $sheet */
    public static function make(array $sheet): string
    {
        $folder = sys_get_temp_dir().'/mam-'.Str::uuid();
        if (! mkdir($folder, 0700)) {
            throw new RuntimeException('Không tạo được thư mục tạm.');
        }
        $path = $folder.'/report.zip';
        try {
            $archive = new PharData($path);
            $archive['[Content_Types].xml'] = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                <Default Extension="xml" ContentType="application/xml"/>
                <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
            </Types>';
            $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
            $archive['_rels/.rels'] = $rels.'<Relationship Id="rId1" Type="'.self::REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>';
            $archive['xl/workbook.xml'] = '<workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::REL.'"><sheets><sheet name="Mầm" sheetId="1" r:id="rId1"/></sheets></workbook>';
            $archive['xl/_rels/workbook.xml.rels'] = $rels.
                '<Relationship Id="rId1" Type="'.self::REL.'/worksheet" Target="worksheets/sheet1.xml"/>'.
                '<Relationship Id="rId2" Type="'.self::REL.'/styles" Target="styles.xml"/></Relationships>';
            $archive['xl/styles.xml'] = '<styleSheet xmlns="'.self::MAIN.'">
                <numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.###"/></numFmts>
                <fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>
                <fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF096845"/><bgColor indexed="64"/></patternFill></fill></fills>
                <borders count="1"><border/></borders>
                <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
                <cellXfs count="4"><xf xfId="0"/><xf xfId="0" fontId="1" fillId="2" applyFill="1" applyFont="1"/><xf xfId="0" numFmtId="3" applyNumberFormat="1"/><xf xfId="0" numFmtId="164" applyNumberFormat="1"/></cellXfs>
                <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
            </styleSheet>';
            $archive['xl/worksheets/sheet1.xml'] = self::xml($sheet);
            unset($archive);
            $workbook = file_get_contents($path);
            if ($workbook === false) {
                throw new RuntimeException('Không đọc được tệp báo cáo.');
            }

            return $workbook;
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
            rmdir($folder);
        }
    }

    /** @param array<string,mixed> $sheet */
    private static function xml(array $sheet): string
    {
        $labels = ['Nhóm', 'Đơn vị'];
        foreach ($sheet['columns'] as $column) {
            $labels[] = $column['label'].match ($column['format']) {
                'money' => ' (đ)','percent' => ' (%)','days' => ' (ngày)',default => ''
            };
        }
        $records = [[$sheet['title'].' · '.$sheet['as_of']], [$sheet['scope']], $labels];
        foreach ($sheet['rows'] as $row) {
            $records[] = [$row['label'], $row['unit'], ...$row['values']];
        }
        $last = chr(64 + count($labels)).count($records);
        foreach ($sheet['warnings'] as $warning) {
            $records[] = [$warning];
        }
        $xml = '<worksheet xmlns="'.self::MAIN.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>
            <cols><col min="1" max="1" width="49" customWidth="1"/><col min="2" max="2" width="12" customWidth="1"/><col min="3" max="20" width="25" customWidth="1"/></cols><sheetData>';
        foreach ($records as $index => $row) {
            $xml .= '<row r="'.($index + 1).'">';
            foreach ($row as $i => $value) {
                $ref = chr(65 + $i).($index + 1);
                if (is_int($value) || is_float($value)) {
                    $style = floor($value) == $value ? 2 : 3;
                    $xml .= '<c r="'.$ref.'" s="'.$style.'"><v>'.$value.'</v></c>';
                } else {
                    $text = htmlspecialchars((string) ($value ?? '—'), ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
                    $xml .= '<c r="'.$ref.'" s="'.($index === 2 ? 1 : 0).'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml.'</sheetData><autoFilter ref="A3:'.$last.'"/></worksheet>';
    }
}
