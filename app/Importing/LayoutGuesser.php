<?php

namespace App\Importing;

use App\Importing\Parsers\LayoutParser;

/**
 * Works out the layout of a file we have never seen: the separator, the line with the titles and
 * what each column holds. A title is checked against the values below it, because offices also
 * write wrong titles. This is only a proposal: a wrong column would spoil every person in the file.
 */
class LayoutGuesser
{
    /** Our field => titles we know. Capitals, dots and the Arabic forms of alef do not matter. */
    private const TITLES = [
        'passport_no' => ['passport', 'passport no', 'passport number', 'passport num', 'pp no', 'pp number', 'pp', 'pport no', 'travel document no', 'رقم الجواز', 'رقم جواز السفر', 'الجواز', 'جواز السفر', 'no paspor', 'nomor paspor', 'no pasport', 'pasaport no'],
        'name' => ['name', 'full name', 'pilgrim name', 'name of pilgrim', 'pilgrim', 'passenger name', 'passenger', 'traveller', 'traveler', 'traveller name', 'traveler name', 'name in english', 'english name', 'name en', 'name as in passport', 'الاسم', 'الاسم الكامل', 'اسم الحاج', 'الاسم بالإنجليزية', 'الاسم بالانجليزي', 'nama', 'nama penuh', 'nama lengkap', 'ad soyad'],
        'name_ar' => ['arabic name', 'name in arabic', 'name ar', 'name arabic', 'الاسم بالعربية', 'الاسم بالعربي', 'الاسم العربي'],
        'sex' => ['sex', 'gender', 'm f', 'الجنس', 'النوع', 'jantina', 'jenis kelamin', 'cinsiyet'],
        'birth_date' => ['birth date', 'date of birth', 'dob', 'd o b', 'birthdate', 'birthday', 'born', 'تاريخ الميلاد', 'الميلاد', 'tarikh lahir', 'tanggal lahir', 'dogum tarihi'],
        'nationality' => ['nationality', 'citizenship', 'country', 'nat', 'الجنسية', 'الدولة', 'البلد', 'warganegara', 'kewarganegaraan', 'uyruk'],
        'mobile' => ['mobile', 'mobile no', 'mobile number', 'phone', 'phone no', 'phone number', 'contact', 'contact no', 'tel', 'telephone', 'cell', 'whatsapp', 'الجوال', 'رقم الجوال', 'الهاتف', 'رقم الهاتف', 'no telefon', 'no hp', 'telefon'],
        'passport_expires' => ['passport expiry', 'passport expiry date', 'expiry date', 'expiry', 'expiration date', 'pp expiry', 'pp valid until', 'passport valid until', 'valid until', 'date of expiry', 'passport exp', 'انتهاء الجواز', 'تاريخ انتهاء الجواز', 'تاريخ الانتهاء', 'tarikh tamat', 'masa berlaku'],
        'group' => ['group', 'group code', 'group no', 'group id', 'grp', 'المجموعة', 'رمز المجموعة', 'رقم المجموعة', 'kumpulan', 'grup', 'kode grup'],
        'flight' => ['flight', 'flight no', 'flight number', 'flt', 'flt no', 'الرحلة', 'رقم الرحلة', 'penerbangan'],
        'arrival_date' => ['arrival date', 'arr date', 'date of arrival', 'arrival', 'arrival day', 'تاريخ الوصول', 'الوصول', 'يوم الوصول', 'tarikh tiba'],
        'arrival_time' => ['arrival time', 'arr time', 'time of arrival', 'time', 'eta', 'وقت الوصول', 'ساعة الوصول', 'masa tiba'],
    ];

    /** Fields whose values alone can give them away when the title is unknown. */
    private const BY_VALUES = ['group', 'passport_no', 'sex', 'nationality', 'birth_date', 'passport_expires'];

    private const DELIMITERS = [',', ';', "\t", '|'];

    /** More is not a list of people, and would keep the server busy for minutes. */
    private const MOST_COLUMNS = 200;

    /**
     * @param  list<string>  $groupCodes  the groups operations gave this office
     *
     * @throws ImportFailed when there is no table in the file
     */
    public function guess(string $contents, array $groupCodes): LayoutGuess
    {
        $lines = Text::lines($contents);
        [$delimiter, $titleLine] = $this->findTitles($lines);
        $cells = fn (string $line) => str_getcsv($line, $delimiter, '"', '');
        $titles = LayoutParser::uniqueTitles($cells($lines[$titleLine]));

        $values = array_fill_keys($titles, []);
        $rows = 0;
        foreach (array_slice($lines, $titleLine + 1) as $line) {
            $row = $cells($line);

            if (LayoutParser::uniqueTitles($row) === $titles || trim(implode('', $row)) === '' || preg_match(LayoutParser::TOTAL, Text::tidy($row[0]))) {
                continue;
            }

            $rows++;
            if (count($row) !== count($titles)) {
                continue; // a broken line is still a person, but its values may be shifted
            }
            foreach ($titles as $index => $title) {
                if (($value = Text::tidy($row[$index])) !== '') {
                    $values[$title][] = $value;
                }
            }
        }

        [$columns, $sure] = $this->match($titles, $values, array_map(mb_strtoupper(...), $groupCodes));

        return new LayoutGuess($delimiter, $titles, $columns, $sure, array_map(fn (array $v) => array_slice(array_values(array_unique($v)), 0, 3), $values), $rows);
    }

    /**
     * The line and separator with the most titles we know. If we know fewer than three,
     * the first line that has as many cells as most other lines.
     *
     * @param  list<string>  $lines
     * @return array{string, int}
     */
    private function findTitles(array $lines): array
    {
        $best = [0, ',', 0];
        foreach (self::DELIMITERS as $delimiter) {
            foreach (array_slice($lines, 0, LayoutParser::TITLES_WITHIN) as $index => $line) {
                if (substr_count($line, $delimiter) >= self::MOST_COLUMNS) {
                    continue;
                }

                $known = count(array_unique(array_filter(array_map($this->fieldOf(...), str_getcsv($line, $delimiter, '"', '')))));
                $best = $known > $best[0] ? [$known, $delimiter, $index] : $best;
            }
        }

        if ($best[0] >= 3) {
            return [$best[1], $best[2]];
        }

        $widest = [2, null, 0];
        foreach (self::DELIMITERS as $delimiter) {
            $widths = array_map(fn (string $line) => count(str_getcsv($line, $delimiter, '"', '')), array_filter($lines, fn ($line) => trim($line) !== '' && substr_count($line, $delimiter) < self::MOST_COLUMNS));
            $counts = array_count_values($widths);
            arsort($counts);
            $width = array_key_first($counts) ?? 0;
            $widest = $width > $widest[0] ? [$width, $delimiter, array_search($width, $widths, true)] : $widest;
        }

        return $widest[1] !== null ? [$widest[1], $widest[2]] : throw new ImportFailed(__('We found no table in this file. Send a CSV file with one line of column titles and one line for each person.'));
    }

    /**
     * @param  list<string>  $titles
     * @param  array<string, list<string>>  $values
     * @param  list<string>  $groupCodes
     * @return array{array<string, string>, array<string, bool>}
     */
    private function match(array $titles, array $values, array $groupCodes): array
    {
        $columns = $sure = [];

        foreach ($titles as $title) {
            $field = $this->fieldOf($title);

            // Two columns with the same meaning: the one whose values fit is better.
            if ($field && (! isset($columns[$field]) || (! $sure[$field] && $this->fits($field, $values[$title], $groupCodes)))) {
                $columns[$field] = $title;
                $sure[$field] = $this->fits($field, $values[$title], $groupCodes);
            }
        }

        foreach (array_diff(self::BY_VALUES, array_keys($columns)) as $field) {
            $free = array_filter($titles, fn ($title) => ! in_array($title, $columns, true) && ! $this->fieldOf($title) && $this->fits($field, $values[$title], $groupCodes));

            if (count($free) === 1) {
                $columns[$field] = array_values($free)[0];
                $sure[$field] = false; // the title does not say so, a person has to
            }
        }

        return [$columns, $sure];
    }

    /** What a title means. "Name / الاسم" and "Arrival (Hijri)" are also tried in parts. */
    private function fieldOf(?string $title): ?string
    {
        static $known = [];

        if ($known === []) {
            foreach (self::TITLES as $field => $names) {
                $known += array_fill_keys(array_map(self::key(...), $names), $field);
            }
        }

        foreach ([$title, ...preg_split('#[/()\[\]|:]#u', (string) $title)] as $part) {
            if ($field = $known[self::key($part)] ?? null) {
                return $field;
            }
        }

        return null;
    }

    private static function key(?string $title): string
    {
        $title = strtr(mb_strtolower((string) $title), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ğ' => 'g']);

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $title));
    }

    /**
     * True when at least 6 of 10 values look right. The rest may be the mistakes we are here to find.
     *
     * @param  list<string>  $values
     * @param  list<string>  $groupCodes
     */
    private function fits(string $field, array $values, array $groupCodes): bool
    {
        if ($values === []) {
            return false;
        }

        $year = fn (string $value) => preg_match('/(?<!\d)(1[3-9]\d\d|20\d\d)(?!\d)/', Text::digits($value), $m) ? (int) $m[1] : null;
        $thisYear = (int) date('Y');
        $looksRight = match ($field) {
            'passport_no' => fn ($v) => preg_match('/^[a-z]{0,3}\d{6,9}$/i', preg_replace('/\s+/u', '', $v)) === 1,
            'name' => fn ($v) => preg_match('/^[\p{L} .\'-]{4,}$/u', $v) === 1 && ! preg_match('/\p{Arabic}/u', $v),
            'name_ar' => fn ($v) => preg_match('/\p{Arabic}/u', $v) === 1,
            'sex' => fn ($v) => RowCleaner::sexOf($v) !== null,
            'nationality' => fn ($v) => Countries::code($v) !== null,
            'birth_date' => fn ($v) => ($y = $year($v)) !== null && $y >= 1900 && $y < $thisYear,
            'passport_expires' => fn ($v) => ($y = $year($v)) !== null && $y >= $thisYear,
            'mobile' => fn ($v) => strlen(preg_replace('/\D/', '', Text::digits($v))) >= 8,
            'group' => fn ($v) => in_array(mb_strtoupper($v), $groupCodes, true),
            'flight' => fn ($v) => preg_match('/^[a-z0-9]{2,3}[ -]?\d{1,4}$/i', $v) === 1,
            'arrival_date' => fn ($v) => $year($v) !== null,
            default => fn ($v) => preg_match('/\d{1,2}:\d{2}/', Text::digits($v)) === 1,
        };

        return count(array_filter($values, $looksRight)) >= 0.6 * count($values);
    }
}
