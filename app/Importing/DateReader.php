<?php

namespace App\Importing;

/**
 * Reads the date formats the offices use.
 *
 * 09/01/1968 could be 9 January or September 1. We read it day-first only when other
 * dates in the same file prove that order (like 25/03/1990) and none contradicts it.
 */
class DateReader
{
    private bool $hasDayFirst = false;

    private bool $hasMonthFirst = false;

    private bool $hasIso = false;

    /** @param iterable<mixed> $datesInFile */
    public function __construct(iterable $datesInFile)
    {
        foreach ($datesInFile as $value) {
            $value = Text::digits(Text::tidy($value));

            if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-]\d{4}$#', $value, $m)) {
                $this->hasDayFirst = $this->hasDayFirst || (int) $m[1] > 12;
                $this->hasMonthFirst = $this->hasMonthFirst || (int) $m[2] > 12;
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
        $value = Text::digits(Text::tidy($value));

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return $this->result((int) $m[1], (int) $m[2], (int) $m[3], 'Date written as YYYY-MM-DD', false);
        }

        if (preg_match('/^-?\d{6,11}$/', $value)) {
            return ['date' => gmdate('Y-m-d', (int) $value), 'reason' => 'Unix timestamp converted to a date', 'interpreted' => true];
        }

        if (! preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $value, $m)) {
            return null;
        }

        [$first, $second, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $ambiguous = $first <= 12 && $second <= 12 && $first !== $second;

        if ($ambiguous && (! $this->hasDayFirst || $this->hasMonthFirst)) {
            return null;
        }

        // In a column that mixes formats the reading is our interpretation, so it counts as a fix.
        return $ambiguous && $this->hasIso
            ? $this->result($year, $second, $first, 'Read as day/month: every provable date in this file is day-first', true)
            : $this->result($year, $second, $first, 'Date written as YYYY-MM-DD', false);
    }

    private function result(int $year, int $month, int $day, string $reason, bool $interpreted): ?array
    {
        return checkdate($month, $day, $year)
            ? ['date' => sprintf('%04d-%02d-%02d', $year, $month, $day), 'reason' => $reason, 'interpreted' => $interpreted]
            : null;
    }
}
