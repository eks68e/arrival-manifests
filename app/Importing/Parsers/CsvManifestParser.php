<?php

namespace App\Importing\Parsers;

use App\Importing\ImportFailed;
use App\Importing\ParsedFile;
use App\Importing\ParsedRow;
use App\Importing\Text;

abstract class CsvManifestParser implements ManifestParser
{
    /** The sign between two columns. */
    abstract protected function delimiter(): string;

    /** @return array<string, string> our name => the office's column name */
    abstract protected function columns(): array;

    /**
     * The number of people on the line where the office counts them, or null on any other line.
     *
     * @param  list<?string>  $cells
     */
    abstract protected function totalOn(array $cells): ?int;

    /** The arrival the office stated, as "YYYY-MM-DD HH:MM" in Makkah time, or null if unreadable. */
    abstract protected function arrivalMakkah(string $date, string $time): ?string;

    /** Read line by line. A line that is not a person is listed with a reason, never dropped silently. */
    public function parse(string $contents): ParsedFile
    {
        $columns = $this->columns();
        $header = null;
        $rows = $skipped = [];
        $total = null;

        foreach (Text::lines($contents) as $index => $line) {
            $number = $index + 1;
            $cells = str_getcsv($line, $this->delimiter(), '"', '');

            if (trim($line, " \t".$this->delimiter()) === '') {
                $skipped[] = ['line' => $number, 'reason' => 'Empty line'];
            } elseif ($this->isTitleLine($cells, $columns)) {
                $skipped[] = ['line' => $number, 'reason' => $header ? 'Column titles repeated' : 'Column titles'];
                $header ??= $this->titles($cells, $columns);
            } elseif ($header === null) {
                $skipped[] = ['line' => $number, 'reason' => 'Text above the column titles'];
            } elseif (($stated = $this->totalOn($cells)) !== null) {
                $total = $stated;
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
        if (end($skipped) === ['line' => $number, 'reason' => 'Empty line']) {
            array_pop($skipped);
        }

        return new ParsedFile($rows, $skipped, $total);
    }

    /** The values as they stand in the file. */
    public function originals(array $raw): array
    {
        $values = array_map(fn (string $column) => $raw[$column] ?? null, $this->columns());
        $values['arrival'] = isset($values['arrival_date']) ? rtrim($values['arrival_date'].' '.($values['arrival_time'] ?? '')) : null;

        return $values;
    }

    /**
     * One person, still exactly as the office wrote the values.
     *
     * @param  array<string, string>  $raw  by column title
     * @param  array<string, string>  $columns
     */
    private function row(int $number, array $raw, array $columns): ParsedRow
    {
        $value = fn (string $field) => isset($columns[$field]) ? $raw[$columns[$field]] : null;

        // An office that does not send flights is not wrong about them, so those fields are left out.
        $fields = array_filter([
            'flight' => $value('flight'),
            'arrival' => isset($columns['arrival_date']) ? rtrim($value('arrival_date').' '.$value('arrival_time')) : null,
        ], fn ($sent) => $sent !== null);

        return new ParsedRow(
            ref: "Line {$number}",
            raw: $raw,
            fields: $fields + [
                'name' => $value('name'),
                'name_ar' => $value('name_ar'),
                'sex' => $value('sex'),
                'birth_date' => $value('birth_date'),
                'nationality' => $value('nationality'),
                'mobile' => $value('mobile'),
                'group' => $value('group'),
            ],
            passports: [['number' => $value('passport_no'), 'expires' => $value('passport_expires')]],
            arrivalMakkah: $this->arrivalMakkah(Text::tidy($value('arrival_date')), Text::tidy($value('arrival_time'))),
        );
    }

    /**
     * The line with the column titles. Some files repeat it.
     *
     * @param  list<?string>  $cells
     * @param  array<string, string>  $columns
     */
    protected function isTitleLine(array $cells, array $columns): bool
    {
        return Text::tidy($cells[0]) === $columns['passport_no'] && count($cells) >= count($columns);
    }

    /**
     * Refuse a file with missing columns, rather than import people with empty values.
     *
     * @param  list<?string>  $cells
     * @param  array<string, string>  $columns
     * @return list<string>
     */
    protected function titles(array $cells, array $columns): array
    {
        $header = array_map(Text::tidy(...), $cells);
        $missing = array_diff($columns, $header);

        if ($missing) {
            throw new ImportFailed(__('These columns are missing: :columns', ['columns' => implode(', ', $missing)]));
        }

        return $header;
    }
}
