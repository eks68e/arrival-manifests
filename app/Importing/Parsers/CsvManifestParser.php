<?php

namespace App\Importing\Parsers;

use App\Importing\ImportFailed;
use App\Importing\ParsedFile;
use App\Importing\ParsedRow;
use App\Importing\Text;

abstract class CsvManifestParser implements ManifestParser
{
    abstract protected function delimiter(): string;

    /** @return array<string, string> our name => the office's column name */
    abstract protected function columns(): array;

    abstract protected function totalLabel(): string;

    /** The arrival the office stated, as "YYYY-MM-DD HH:MM" in Makkah time, or null if unreadable. */
    abstract protected function arrivalMakkah(string $date, string $time): ?string;

    public function parse(string $contents): ParsedFile
    {
        $columns = $this->columns();
        $header = null;
        $rows = $skipped = [];
        $total = null;

        foreach (preg_split('/\r\n|\n|\r/', $this->toUtf8($contents)) as $index => $line) {
            $number = $index + 1;
            $cells = str_getcsv($line, $this->delimiter(), '"', '');
            $first = Text::tidy($cells[0] ?? '');

            if (trim($line, " \t".$this->delimiter()) === '') {
                $skipped[] = ['line' => $number, 'reason' => 'Empty line'];
            } elseif ($first === $columns['passport_no'] && count($cells) >= count($columns)) {
                $skipped[] = ['line' => $number, 'reason' => $header ? 'Column titles repeated' : 'Column titles'];
                $header ??= $this->checkHeader(array_map(Text::tidy(...), $cells), $columns);
            } elseif ($header === null) {
                $skipped[] = ['line' => $number, 'reason' => 'Text above the column titles'];
            } elseif ($first === $this->totalLabel()) {
                $total = (int) Text::digits($cells[1] ?? '');
                $skipped[] = ['line' => $number, 'reason' => 'Total line: the office says :total', 'params' => ['total' => $total]];
            } elseif (count($cells) !== count($header)) {
                $rows[] = new ParsedRow("Line {$number}", ['Line as sent' => $line], readable: false);
            } else {
                $rows[] = $this->row($number, array_combine($header, $cells), $columns);
            }
        }

        if ($header === null) {
            throw new ImportFailed(__('This file does not have the columns this office uses. Did you choose the right office?'));
        }

        // The line break at the end of the file is not an empty line.
        if ($skipped && end($skipped) === ['line' => $number, 'reason' => 'Empty line']) {
            array_pop($skipped);
        }

        return new ParsedFile($rows, $skipped, $total);
    }

    public function originals(array $raw): array
    {
        $values = array_map(fn (string $column) => $raw[$column] ?? null, $this->columns());
        $values['arrival'] = isset($values['arrival_date']) ? $values['arrival_date'].' '.$values['arrival_time'] : null;

        return $values;
    }

    private function row(int $number, array $raw, array $columns): ParsedRow
    {
        $value = fn (string $field) => isset($columns[$field]) ? $raw[$columns[$field]] : null;

        return new ParsedRow(
            ref: "Line {$number}",
            raw: $raw,
            fields: [
                'name' => $value('name'),
                'name_ar' => $value('name_ar'),
                'sex' => $value('sex'),
                'birth_date' => $value('birth_date'),
                'nationality' => $value('nationality'),
                'mobile' => $value('mobile'),
                'group' => $value('group'),
                'flight' => $value('flight'),
                'arrival' => $value('arrival_date').' '.$value('arrival_time'),
            ],
            passports: [['number' => $value('passport_no'), 'expires' => $value('passport_expires')]],
            arrivalMakkah: $this->arrivalMakkah(Text::tidy($value('arrival_date')), Text::tidy($value('arrival_time'))),
        );
    }

    private function checkHeader(array $header, array $columns): array
    {
        $missing = array_diff($columns, $header);

        if ($missing) {
            throw new ImportFailed(__('These columns are missing: :columns', ['columns' => implode(', ', $missing)]));
        }

        return $header;
    }

    /** Older Arabic Windows programs save in Windows-1256 instead of UTF-8. */
    private function toUtf8(string $contents): string
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);

        return mb_check_encoding($contents, 'UTF-8') ? $contents : iconv('CP1256', 'UTF-8//IGNORE', $contents);
    }
}
