<?php

namespace App\Importing\Parsers;

use App\Importing\DateReader;
use App\Importing\ParsedFile;
use App\Importing\ParsedRow;
use App\Importing\Text;
use App\Models\FileLayout;

/** Reads the file of any office from the columns a person confirmed, so a new office needs no new code. */
class LayoutParser extends CsvManifestParser
{
    public const TOTAL = '/^(grand )?total\b|^(ال)?(مجموع|إجمالي|اجمالي|عدد الإجمالي|عدد الاجمالي)/iu';

    /** How far down the column titles may be. */
    public const TITLES_WITHIN = 30;

    public function __construct(private readonly FileLayout $layout) {}

    /** The stated arrival can be read only after every date in the file was seen. */
    public function parse(string $contents): ParsedFile
    {
        $file = parent::parse($contents);
        $dates = new DateReader(array_map(fn (ParsedRow $row) => $this->cell($row, 'arrival_date'), $file->rows));

        return new ParsedFile(array_map(fn (ParsedRow $row) => new ParsedRow(
            $row->ref, $row->raw, $row->fields, $row->passports,
            ArrivalTime::read($dates, $this->cell($row, 'arrival_date'), $this->cell($row, 'arrival_time')),
            $row->readable,
        ), $file->rows), $file->skipped, $file->declaredTotal);
    }

    /** True when this file has exactly the confirmed column titles. */
    public function recognises(string $contents): bool
    {
        foreach (array_slice(Text::lines($contents), 0, self::TITLES_WITHIN) as $line) {
            if ($this->isTitleLine(str_getcsv($line, $this->delimiter(), '"', ''), [])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every column needs its own name: an empty title gets its number, a repeated one is numbered.
     *
     * @param  list<?string>  $cells
     * @return list<string>
     */
    public static function uniqueTitles(array $cells): array
    {
        $titles = [];
        foreach ($cells as $index => $cell) {
            $title = Text::tidy($cell) ?: 'Column '.($index + 1);
            $titles[] = in_array($title, $titles, true) ? $title.' ('.($index + 1).')' : $title;
        }

        return $titles;
    }

    protected function delimiter(): string
    {
        return $this->layout->delimiter;
    }

    protected function columns(): array
    {
        return $this->layout->columns;
    }

    protected function isTitleLine(array $cells, array $columns): bool
    {
        return count($cells) === count($this->layout->titles) && self::uniqueTitles($cells) === $this->layout->titles;
    }

    protected function titles(array $cells, array $columns): array
    {
        return self::uniqueTitles($cells);
    }

    /** "Total pilgrims: 200", in one cell or in two. */
    protected function totalOn(array $cells): ?int
    {
        $filled = array_values(array_filter(array_map(Text::tidy(...), $cells), fn ($cell) => $cell !== ''));

        return count($filled) <= 3 && preg_match(self::TOTAL, $filled[0] ?? '') && preg_match('/\d+/', Text::digits(implode(' ', $filled)), $number)
            ? (int) $number[0]
            : null;
    }

    /** Filled in by parse(). */
    protected function arrivalMakkah(string $date, string $time): ?string
    {
        return null;
    }

    private function cell(ParsedRow $row, string $field): string
    {
        return Text::tidy($row->raw[$this->layout->columns[$field] ?? ''] ?? '');
    }
}
