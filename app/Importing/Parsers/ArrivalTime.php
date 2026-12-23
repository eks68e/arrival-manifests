<?php

namespace App\Importing\Parsers;

use App\Importing\DateReader;
use App\Importing\Text;
use IntlCalendar;

/** The arrival an office states, only to compare it with the operations list. */
class ArrivalTime
{
    /** "2027-04-24 14:20" in Makkah time, "2027-04-24" when no time is given, or null when the day is unreadable. */
    public static function read(DateReader $dates, string $date, string $time): ?string
    {
        $date = Text::digits($date);

        // Date and time in one cell.
        if ($time === '' && preg_match('/^(\S+)[ T](\d{1,2}:\d{2}.*)$/u', $date, $both)) {
            [, $date, $time] = $both;
        }

        $day = preg_match('#^(1[34]\d\d)[/-](\d{1,2})[/-](\d{1,2})$#', $date, $d)
            ? self::fromHijri((int) $d[1], (int) $d[2], (int) $d[3])
            : ($dates->read($date)['date'] ?? null);

        if ($day === null || $time === '') {
            return $day;
        }

        // An unreadable time such as ":20" is kept as it is: the day is still right, only the time differs.
        return "{$day} ".(self::clock($time) ?? $time);
    }

    /** 24-hour, AM/PM or ص/م. */
    public static function clock(string $time): ?string
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM|ص|م)?$/iu', Text::digits($time), $t)) {
            return null;
        }

        $hour = (int) $t[1];
        $hour = match (mb_strtoupper($t[3] ?? '')) {
            'AM', 'ص' => $hour % 12,
            'PM', 'م' => $hour % 12 + 12,
            default => $hour,
        };

        return sprintf('%02d:%s', $hour, $t[2]);
    }

    /** Umm al-Qura calendar, as used in Saudi Arabia. */
    public static function fromHijri(int $year, int $month, int $day): string
    {
        $calendar = IntlCalendar::createInstance('Asia/Riyadh', 'en_US@calendar=islamic-umalqura');
        $calendar->clear();
        $calendar->setDate($year, $month - 1, $day);

        return $calendar->toDateTime()->format('Y-m-d');
    }
}
