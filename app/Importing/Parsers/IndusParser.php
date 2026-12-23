<?php

namespace App\Importing\Parsers;

use App\Importing\Text;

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

    protected function totalOn(array $cells): ?int
    {
        return Text::tidy($cells[0]) === 'العدد الإجمالي' ? (int) Text::digits($cells[1] ?? '') : null;
    }

    /** The date is Hijri (Umm al-Qura calendar). The time is 24-hour, AM/PM or ص/م. */
    protected function arrivalMakkah(string $date, string $time): ?string
    {
        $clock = ArrivalTime::clock($time);

        return $clock && preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', Text::digits($date), $d)
            ? ArrivalTime::fromHijri((int) $d[1], (int) $d[2], (int) $d[3])." {$clock}"
            : null;
    }
}
