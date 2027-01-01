<?php

namespace App\Support;

use ZipArchive;

/** A blank .xlsx upload template: one sheet with a bold heading row. */
final class SpreadsheetWriter
{
    /**
     * Every column is formatted as text, so Excel keeps leading zeros in codes and phone numbers and does not
     * rewrite dates as they are typed.
     *
     * @param  list<string>  $headings
     * @return string the file contents
     */
    public static function xlsxTemplate(array $headings): string
    {
        $cells = implode('', array_map(
            fn (string $heading) => '<c t="inlineStr" s="2"><is><t>'.htmlspecialchars($heading, ENT_XML1).'</t></is></c>',
            $headings,
        ));
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        $parts = [
            '[Content_Types].xml' => "<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
                ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/></Types>",
            '_rels/.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => "<workbook xmlns=\"{$main}\" xmlns:r=\"{$office}\"><sheets><sheet name=\"Employees\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>",
            // Cell styles: 0 default, 1 text, 2 bold text. Number format 49 is Excel's built-in "Text".
            'xl/styles.xml' => "<styleSheet xmlns=\"{$main}\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts>"
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
                .'<cellXfs count="3"><xf xfId="0"/><xf xfId="0" numFmtId="49" applyNumberFormat="1"/><xf xfId="0" numFmtId="49" fontId="1" applyNumberFormat="1" applyFont="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => "<worksheet xmlns=\"{$main}\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" state=\"frozen\"/></sheetView></sheetViews>"
                .'<cols><col min="1" max="'.count($headings).'" width="20" style="1" customWidth="1"/></cols><sheetData><row r="1">'.$cells.'</row></sheetData></worksheet>',
        ];

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($parts as $name => $xml) {
            $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$xml);
        }
        $zip->close();
        $contents = file_get_contents($path);
        unlink($path);

        return $contents;
    }
}
