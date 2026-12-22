<?php

namespace App\Importing;

use App\Enums\IssueCode;

/**
 * Checks passport numbers against the pattern of the nationality.
 *
 * The letter O typed for a zero is corrected only with proof: another row in the same
 * file has the correct number with the same name and birth date. Otherwise we ask.
 */
class PassportRepair
{
    /** Letters, then digits. These patterns are an assumption drawn from the three files. */
    private const PATTERN = ['IDN' => [1, 7], 'PAK' => [2, 7], 'TUR' => [1, 8]];

    /** @param list<CleanRow> $rows */
    public function apply(array $rows): void
    {
        $known = [];
        foreach ($rows as $row) {
            if ($this->matches($row)) {
                $known[$this->personKey($row, $row->values['passport_no'])] = true;
            }
        }

        foreach ($rows as $row) {
            $number = $row->values['passport_no'] ?? null;

            if ($number === null || $this->matches($row)) {
                continue;
            }

            [$letters] = self::PATTERN[$row->values['nationality']];
            $repaired = substr($number, 0, $letters).str_replace('O', '0', substr($number, $letters));

            if ($repaired !== $number && isset($known[$this->personKey($row, $repaired)])) {
                $row->correct('passport_no', $number, $repaired, 'Letter O changed to zero: the same person appears with the correct number');
                $row->values['passport_no'] = $repaired;
            } else {
                $row->issue(IssueCode::PassportFormat, '":number" does not look like a :nationality passport number.', ['number' => $number, 'nationality' => $row->values['nationality']]);
            }
        }
    }

    private function matches(CleanRow $row): bool
    {
        $number = $row->values['passport_no'] ?? null;
        $pattern = self::PATTERN[$row->values['nationality'] ?? ''] ?? null;

        if ($number === null) {
            return false;
        }

        return $pattern === null || preg_match("/^[A-Z]{{$pattern[0]}}\d{{$pattern[1]}}$/", $number) === 1;
    }

    private function personKey(CleanRow $row, string $passport): string
    {
        return implode('|', [$passport, Text::nameKey($row->values['name']), $row->values['birth_date']]);
    }
}
