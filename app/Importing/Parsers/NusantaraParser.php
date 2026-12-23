<?php

namespace App\Importing\Parsers;

use App\Importing\Text;

class NusantaraParser extends CsvManifestParser
{
    protected function delimiter(): string
    {
        return ',';
    }

    protected function columns(): array
    {
        return [
            'passport_no' => 'Passport No', 'name' => 'Full Name', 'sex' => 'Gender', 'birth_date' => 'Date of Birth',
            'nationality' => 'Nationality', 'mobile' => 'Mobile', 'passport_expires' => 'Passport Expiry', 'group' => 'Group',
            'flight' => 'Flight', 'arrival_date' => 'Arrival Date', 'arrival_time' => 'Arrival Time',
        ];
    }

    protected function totalOn(array $cells): ?int
    {
        return Text::tidy($cells[0]) === 'Total pilgrims' ? (int) Text::digits($cells[1] ?? '') : null;
    }

    /** The office already writes Makkah time in the Gregorian calendar. */
    protected function arrivalMakkah(string $date, string $time): ?string
    {
        return preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d$/', "{$date} {$time}") ? "{$date} {$time}" : null;
    }
}
