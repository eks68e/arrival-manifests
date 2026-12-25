<?php

namespace App\Audit;

/**
 * Writes a small Excel file. Every value except whole numbers is stored as text, so Excel
 * cannot alter it: a CSV would lose the zeros of 0062812... and rewrite the dates.
 *
 * An .xlsx is a zip of XML files. It is written here, uncompressed, because the PHP zip
 * extension is often missing on Windows.
 */
class XlsxFile
{
    /** Cell colours by name, in the order they are written to the style sheet. */
    private const COLOURS = ['accepted' => 'DCF1E4', 'fixed' => 'DBEAFB', 'waiting' => 'FDEEC8', 'refused' => 'FBDCDC', 'duplicate' => 'E6E9EB', 'removed' => 'E6E9EB', 'manual' => 'E9E0F7', 'problem' => 'FDEEC8', 'format' => 'EEF1F2'];

    public const TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const HEADER = 1;

    private const WRAPPED = 2;

    /** @var list<array{name: string, header: list<string>, rows: list<list<mixed>>, widths: list<int>, frozenColumns: int}> */
    private array $sheets = [];

    public function __construct(private readonly bool $rightToLeft = false) {}

    /**
     * @param  list<string>  $header
     * @param  list<list<string|int|null|array{0: string|int|null, 1: string}>>  $rows  a cell may be [value, colour name]
     * @param  list<int>  $widths
     */
    public function addSheet(string $name, array $header, array $rows, array $widths, int $frozenColumns = 0): void
    {
        $this->sheets[] = compact('name', 'header', 'rows', 'widths', 'frozenColumns');
    }

    /** The finished file. An xlsx is a zip of small XML files. */
    public function contents(): string
    {
        $types = $links = $list = '';
        $files = [];

        foreach ($this->sheets as $index => $sheet) {
            $id = $index + 1;
            $files["xl/worksheets/sheet{$id}.xml"] = $this->sheetXml($sheet);
            $types .= "<Override PartName=\"/xl/worksheets/sheet{$id}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $links .= "<Relationship Id=\"rId{$id}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$id}.xml\"/>";
            $list .= '<sheet name="'.$this->escape(mb_substr($sheet['name'], 0, 31))."\" sheetId=\"{$id}\" r:id=\"rId{$id}\"/>";
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relations = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

        return $this->zip([
            '[Content_Types].xml' => $xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$types.'</Types>',
            '_rels/.rels' => $xml."<Relationships xmlns=\"{$relations}\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => $xml."<workbook xmlns=\"{$main}\" xmlns:r=\"{$office}\"><sheets>{$list}</sheets></workbook>",
            'xl/_rels/workbook.xml.rels' => $xml."<Relationships xmlns=\"{$relations}\">{$links}<Relationship Id=\"rIdStyles\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => $xml.$this->stylesXml($main),
        ] + array_map(fn ($body) => $xml.$body, $files));
    }

    /**
     * One sheet, with a fixed title row and filters.
     *
     * @param  array{name: string, header: list<string>, rows: list<list<mixed>>, widths: list<int>, frozenColumns: int}  $sheet
     */
    private function sheetXml(array $sheet): string
    {
        $columns = '';
        foreach ($sheet['widths'] as $index => $width) {
            $number = $index + 1;
            $columns .= "<col min=\"{$number}\" max=\"{$number}\" width=\"{$width}\" customWidth=\"1\"/>";
        }

        $rows = $this->rowXml(1, array_map(fn ($title) => [$title, 'header'], $sheet['header']), $sheet['widths']);
        foreach ($sheet['rows'] as $index => $row) {
            $rows .= $this->rowXml($index + 2, $row, $sheet['widths']);
        }

        $rtl = $this->rightToLeft ? ' rightToLeft="1"' : '';
        $corner = $this->column($sheet['frozenColumns']).'2';
        $split = $sheet['frozenColumns'] ? " xSplit=\"{$sheet['frozenColumns']}\"" : '';
        $pane = $sheet['frozenColumns'] ? 'bottomRight' : 'bottomLeft';
        $range = 'A1:'.$this->column(count($sheet['header']) - 1).(count($sheet['rows']) + 1);

        return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            ."<sheetViews><sheetView workbookViewId=\"0\"{$rtl}><pane{$split} ySplit=\"1\" topLeftCell=\"{$corner}\" activePane=\"{$pane}\" state=\"frozen\"/></sheetView></sheetViews>"
            ."<cols>{$columns}</cols><sheetData>{$rows}</sheetData><autoFilter ref=\"{$range}\"/></worksheet>";
    }

    /**
     * Excel does not make rows taller for wrapped text when it opens a file, so the height is set here.
     *
     * @param  array<int, mixed>  $cells
     * @param  list<int>  $widths
     */
    private function rowXml(int $number, array $cells, array $widths): string
    {
        $xml = '';
        $textLines = 1;
        foreach (array_values($cells) as $index => $cell) {
            [$value, $colour] = is_array($cell) ? $cell : [$cell, null];
            $style = match (true) {
                $colour === 'header' => self::HEADER,
                isset(self::COLOURS[$colour ?? '']) => 3 + array_search($colour, array_keys(self::COLOURS), true),
                default => self::WRAPPED,
            };
            $ref = $this->column($index).$number;
            $textLines = max($textLines, (int) ceil(mb_strlen((string) $value) * 1.15 / $widths[$index]));

            $xml .= match (true) {
                $value === null || $value === '' => "<c r=\"{$ref}\" s=\"{$style}\"/>",
                is_int($value) => "<c r=\"{$ref}\" s=\"{$style}\"><v>{$value}</v></c>",
                default => "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$this->escape($value)}</t></is></c>",
            };
        }

        $height = 15 * $textLines + 3;

        return "<row r=\"{$number}\" ht=\"{$height}\" customHeight=\"1\">{$xml}</row>";
    }

    /** The colours, borders and fonts the cells refer to by number. */
    private function stylesXml(string $namespace): string
    {
        $fills = '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF12403A"/></patternFill></fill>';
        $align = '<alignment vertical="top" wrapText="1"/>';
        // Number format 49 is "Text": Excel keeps the value as text even after someone edits the cell.
        $formats = '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            ."<xf numFmtId=\"49\" fontId=\"1\" fillId=\"2\" borderId=\"0\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\" applyAlignment=\"1\">{$align}</xf>"
            ."<xf numFmtId=\"49\" fontId=\"0\" fillId=\"0\" borderId=\"1\" applyBorder=\"1\" xfId=\"0\" applyNumberFormat=\"1\" applyAlignment=\"1\">{$align}</xf>";

        foreach (array_values(self::COLOURS) as $index => $colour) {
            $fill = $index + 3;
            $fills .= "<fill><patternFill patternType=\"solid\"><fgColor rgb=\"FF{$colour}\"/></patternFill></fill>";
            $formats .= "<xf numFmtId=\"49\" fontId=\"0\" fillId=\"{$fill}\" borderId=\"1\" applyBorder=\"1\" xfId=\"0\" applyNumberFormat=\"1\" applyFill=\"1\" applyAlignment=\"1\">{$align}</xf>";
        }

        $count = count(self::COLOURS) + 3;

        return "<styleSheet xmlns=\"{$namespace}\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><color rgb=\"FFFFFFFF\"/><name val=\"Calibri\"/></font></fonts>"
            ."<fills count=\"{$count}\">{$fills}</fills><borders count=\"2\"><border/><border><left/><right/><top/><bottom style=\"thin\"><color rgb=\"FFD5DBDE\"/></bottom></border></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"{$count}\">{$formats}</cellXfs></styleSheet>";
    }

    /** 0 => A, 26 => AA */
    private function column(int $index): string
    {
        return ($index >= 26 ? $this->column(intdiv($index, 26) - 1) : '').chr(65 + $index % 26);
    }

    /** Names from the files may contain signs such as & and <, which would break the XML. */
    private function escape(string $value): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $body = $directory = '';

        foreach ($files as $name => $data) {
            // Version, flags, no compression, time, date (1 January 1980), checksum, sizes, name length.
            $header = pack('v5V3v2', 20, 0, 0, 0, 33, crc32($data), strlen($data), strlen($data), strlen($name), 0);
            $directory .= "PK\x01\x02".pack('v', 20).$header.pack('v3V2', 0, 0, 0, 0, strlen($body)).$name;
            $body .= "PK\x03\x04".$header.$name.$data;
        }

        return $body.$directory."PK\x05\x06".pack('v4V2v', 0, 0, count($files), count($files), strlen($directory), strlen($body), 0);
    }
}
