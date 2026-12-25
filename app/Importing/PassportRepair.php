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

    /** From this many passports on, and when 9 of 10 agree, a file shows the pattern of its nationality itself. */
    private const ENOUGH_TO_LEARN = 20;

    /** @var array<string, array{int, int}> */
    private array $patterns = self::PATTERN;

    /**
     * @param  list<CleanRow>  $rows
     * @param  bool  $isConfirmed  somebody saw the passport, so a number of an unusual pattern is right
     */
    public function apply(array $rows, bool $isConfirmed = false): void
    {
        $this->patterns = self::PATTERN + $this->learn($rows);
        $known = [];
        foreach ($rows as $row) {
            if ($this->matches($row)) {
                $known[$this->personKey($row, $row->values['passport_no'])] = true;
            }
        }

        foreach ($rows as $row) {
            $number = $row->values['passport_no'] ?? null;

            if ($number === null || $this->matches($row) || ($isConfirmed && self::isPossible($number))) {
                continue;
            }

            [$letters] = $this->patterns[$row->values['nationality']] ?? [strcspn($number, '0123456789')];
            $repaired = substr($number, 0, $letters).str_replace('O', '0', substr($number, $letters));

            if ($repaired !== $number && isset($known[$this->personKey($row, $repaired)])) {
                $row->correct('passport_no', $number, $repaired, 'Letter O changed to zero: the same person appears with the correct number');
                $row->values['passport_no'] = $repaired;
            } else {
                $row->issue(IssueCode::PassportFormat, '":number" does not look like a :nationality passport number.', ['number' => $number, 'nationality' => $row->values['nationality']]);
            }
        }
    }

    /**
     * The usual pattern of each nationality in this file, for countries we have no pattern for.
     *
     * @param  list<CleanRow>  $rows
     * @return array<string, array{int, int}>
     */
    private function learn(array $rows): array
    {
        $shapes = [];
        foreach ($rows as $row) {
            $number = $row->values['passport_no'] ?? null;

            if ($number !== null && ($nationality = $row->values['nationality'] ?? null)) {
                $shapes[$nationality][] = preg_match('/^([A-Z]*)(\d+)$/', $number, $m) ? strlen($m[1]).'-'.strlen($m[2]) : 'other';
            }
        }

        $patterns = [];
        foreach ($shapes as $nationality => $seen) {
            $counts = array_count_values($seen);
            arsort($counts);
            $usual = (string) array_key_first($counts);

            if (count($seen) >= self::ENOUGH_TO_LEARN && $usual !== 'other' && $counts[$usual] >= 0.9 * count($seen)) {
                [$letters, $digits] = explode('-', $usual);
                $patterns[$nationality] = [(int) $letters, (int) $digits];
            }
        }

        return $patterns;
    }

    /**
     * True when the number fits the pattern of the nationality. Without a pattern it must at least look like
     * a passport: 6 to 9 letters and digits, and no letter O between digits. An unknown nationality is asked anyway.
     */
    private function matches(CleanRow $row): bool
    {
        $number = $row->values['passport_no'] ?? null;
        $pattern = $this->patterns[$row->values['nationality'] ?? ''] ?? null;

        if ($number === null || self::isFiller($number)) {
            return false;
        }

        if (($row->values['nationality'] ?? null) === null) {
            return true;
        }

        return $pattern === null
            ? self::isPossible($number) && ! preg_match('/\dO/', $number)
            : preg_match("/^[A-Z]{{$pattern[0]}}\d{{$pattern[1]}}$/", $number) === 1;
    }

    /** What any passport in the world can have: 6 to 9 letters and digits. A person can confirm no more than this. */
    public static function isPossible(string $number): bool
    {
        return preg_match('/^(?=.*\d)[A-Z0-9]{6,9}$/', $number) === 1 && ! self::isFiller($number);
    }

    /** The same digit throughout, such as A00000000, is written to fill the box. */
    private static function isFiller(string $number): bool
    {
        return preg_match('/^[A-Z]*(\d)\1{4,}$/', $number) === 1;
    }

    /** Passport, name and birth date together. Two rows with the same key are the same person. */
    private function personKey(CleanRow $row, string $passport): string
    {
        return implode('|', [$passport, Text::nameKey($row->values['name']), $row->values['birth_date']]);
    }
}
