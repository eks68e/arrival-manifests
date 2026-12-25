<?php

namespace App\Importing;

/**
 * Reads the date formats the offices use.
 *
 * 09/01/1968 could be 9 January or September 1. We read it day-first only when other
 * dates in the same file prove that order (like 25/03/1990) and none contradicts it.
 * A file that proves the American order (03/25/1990) is read month-first in the same way.
 */
class DateReader
{
    private bool $hasDayFirst = false;

    private bool $hasMonthFirst = false;

    private bool $hasIso = false;

    private bool $hasUnix = false;

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    /** @param iterable<mixed> $datesInFile */
    public function __construct(iterable $datesInFile)
    {
        foreach ($datesInFile as $value) {
            $value = self::plain($value);

            if (preg_match('/^-?\d{6,11}$/', $value) && ! self::isCompact($value)) {
                $this->hasUnix = true;
            } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $value, $m)) {
                // 31/02/1985 does not exist in any order, so it proves nothing.
                $this->hasDayFirst = $this->hasDayFirst || ((int) $m[1] > 12 && checkdate((int) $m[2], (int) $m[1], (int) $m[3]));
                $this->hasMonthFirst = $this->hasMonthFirst || ((int) $m[2] > 12 && checkdate((int) $m[1], (int) $m[2], (int) $m[3]));
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $this->hasIso = true;
            }
        }
    }

    /**
     * @return array{date: string, reason: string, interpreted: bool}|null null when it cannot be read with certainty
     */
    public function read(mixed $value): ?array
    {
        $value = self::plain($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return $this->result((int) $m[1], (int) $m[2], (int) $m[3], 'Date written as YYYY-MM-DD', false);
        }

        if (preg_match('#^(\d{4})[/.](\d{1,2})[/.](\d{1,2})$#', $value, $m)) {
            return $this->result((int) $m[1], (int) $m[2], (int) $m[3], 'Date written as YYYY-MM-DD', false);
        }

        // 14 May 1980, 14-May-1980 and May 14, 1980: the month is a word, so the order is clear.
        if (preg_match('/^(\d{1,2})[ -]([a-z]{3,9})[ ,-]+(\d{4})$/i', $value, $m) || preg_match('/^(?<m>[a-z]{3,9}) (?<d>\d{1,2}),? (?<y>\d{4})$/i', $value, $n)) {
            [$day, $word, $year] = $m ? [$m[1], $m[2], $m[3]] : [$n['d'], $n['m'], $n['y']];
            $month = self::MONTHS[strtolower(substr($word, 0, 3))] ?? 0;

            return $this->result((int) $year, $month, (int) $day, 'Date written as YYYY-MM-DD', false);
        }

        if (self::isCompact($value)) {
            // The same digits could be a Unix timestamp, so a file that has both is asked.
            return $this->hasUnix ? null : $this->result((int) substr($value, 0, 4), (int) substr($value, 4, 2), (int) substr($value, 6), 'Date written as YYYY-MM-DD', false);
        }

        if (preg_match('/^-?\d{6,11}$/', $value)) {
            return ['date' => gmdate('Y-m-d', (int) $value), 'reason' => 'Unix timestamp converted to a date', 'interpreted' => true];
        }

        // The days around 1 January 1970 have short timestamps. They count only as whole days in a file that proves it uses
        // timestamps, and never as 0: that is more often an empty value than a birthday.
        if ($this->hasUnix && preg_match('/^-?[1-9]\d{4,5}$/', $value) && (int) $value % 86400 === 0) {
            return ['date' => gmdate('Y-m-d', (int) $value), 'reason' => 'Unix timestamp converted to a date', 'interpreted' => true];
        }

        if (! preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $value, $m)) {
            return null;
        }

        [$first, $second, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $ambiguous = $first <= 12 && $second <= 12 && $first !== $second;

        if ($this->hasMonthFirst && ! $this->hasDayFirst) {
            return $ambiguous && $this->hasIso
                ? $this->result($year, $first, $second, 'Read as month/day: every provable date in this file is month-first', true)
                : $this->result($year, $first, $second, 'Date written as YYYY-MM-DD', false);
        }

        if ($ambiguous && (! $this->hasDayFirst || $this->hasMonthFirst)) {
            return null;
        }

        // In a column that mixes formats the reading is our interpretation, so it counts as a fix.
        return $ambiguous && $this->hasIso
            ? $this->result($year, $second, $first, 'Read as day/month: every provable date in this file is day-first', true)
            : $this->result($year, $second, $first, 'Date written as YYYY-MM-DD', false);
    }

    /** Without the empty time that databases and Excel add: 14/05/1980 00:00:00. */
    private static function plain(mixed $value): string
    {
        return preg_replace('/[ T]0?0:00(:00(\.0+)?)?$/', '', Text::digits(Text::tidy($value)));
    }

    /** 19800514, only when it is a real day after 1800. */
    private static function isCompact(string $value): bool
    {
        return preg_match('/^((?:1[89]|20)\d{2})(\d{2})(\d{2})$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Refuse days that do not exist, such as 30 February.
     *
     * @return array{date: string, reason: string, interpreted: bool}|null
     */
    private function result(int $year, int $month, int $day, string $reason, bool $interpreted): ?array
    {
        return checkdate($month, $day, $year)
            ? ['date' => sprintf('%04d-%02d-%02d', $year, $month, $day), 'reason' => $reason, 'interpreted' => $interpreted]
            : null;
    }
}
