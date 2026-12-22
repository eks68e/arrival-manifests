<?php

namespace App\Importing\Parsers;

use App\Importing\Text;
use IntlCalendar;

class IndusParser extends CsvManifestParser
{
    protected function delimiter(): string
    {
        return ';';
    }

    protected function columns(): array
    {
        return [
            'passport_no' => 'رقم الجواز', 'name_ar' => 'الاسم بالعربية', 'name' => 'الاسم بالإنجليزية', 'sex' => 'الجنس',
            'birth_date' => 'تاريخ الميلاد', 'nationality' => 'الجنسية', 'mobile' => 'الجوال', 'passport_expires' => 'انتهاء الجواز',
            'group' => 'المجموعة', 'flight' => 'الرحلة', 'arrival_date' => 'تاريخ الوصول (هجري)', 'arrival_time' => 'وقت الوصول',
        ];
    }

    protected function totalLabel(): string
    {
        return 'العدد الإجمالي';
    }

    /** The date is Hijri (Umm al-Qura calendar). The time is 24-hour, AM/PM or ص/م. */
    protected function arrivalMakkah(string $date, string $time): ?string
    {
        if (! preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', Text::digits($date), $d)
            || ! preg_match('/^(\d{1,2}):(\d{2})\s*(AM|PM|ص|م)?$/iu', Text::digits($time), $t)) {
            return null;
        }

        $calendar = IntlCalendar::createInstance('Asia/Riyadh', 'en_US@calendar=islamic-umalqura');
        $calendar->clear();
        $calendar->setDate((int) $d[1], (int) $d[2] - 1, (int) $d[3]);

        $hour = (int) $t[1];
        $hour = match (mb_strtoupper($t[3] ?? '')) {
            'AM', 'ص' => $hour % 12,
            'PM', 'م' => $hour % 12 + 12,
            default => $hour,
        };

        return $calendar->toDateTime()->format('Y-m-d').sprintf(' %02d:%s', $hour, $t[2]);
    }
}
