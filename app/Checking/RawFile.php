<?php

namespace App\Checking;

use IntlChar;
use UConverter;

/**
 * An office's file, read a second time for SecondCheck.
 *
 * On purpose this uses nothing from App\Importing: a mistake there must not be repeated here.
 * Each person is ['titles' => value as sent] together with the same cells under our field names.
 */
class RawFile
{
    /** The titles of the offices with their own parser, written down a second time. */
    private const TITLES = [
        'NHO' => ['passport_no' => 'Passport No', 'name' => 'Full Name', 'sex' => 'Gender', 'birth_date' => 'Date of Birth', 'nationality' => 'Nationality', 'mobile' => 'Mobile', 'passport_expires' => 'Passport Expiry', 'group' => 'Group', 'flight' => 'Flight'],
        'IHS' => ['passport_no' => 'رقم الجواز', 'name_ar' => 'الاسم بالعربية', 'name' => 'الاسم بالإنجليزية', 'sex' => 'الجنس', 'birth_date' => 'تاريخ الميلاد', 'nationality' => 'الجنسية', 'mobile' => 'الجوال', 'passport_expires' => 'انتهاء الجواز', 'group' => 'المجموعة', 'flight' => 'الرحلة'],
    ];

    private const DELIMITERS = ['NHO' => ',', 'IHS' => ';'];

    /** @var array<string, array{sent: array<mixed>, cells: array<string, ?string>, passports: list<array{string, string}>}> by the place in the file, such as "Line 14" */
    public array $people = [];

    /** @var array<int, string> every line that holds something, by its number; empty for JSON */
    public array $lines = [];

    /** @var array<int, list<string>> the cells of each of these lines */
    public array $cells = [];

    /**
     * @param  array<string, string>|null  $titles  field => title, for an office whose columns a person confirmed
     * @param  int|null  $titleLine  the line with the column titles
     */
    public function __construct(string $contents, string $office, ?array $titles, ?string $delimiter, ?int $titleLine)
    {
        if ($titles === null && ! isset(self::TITLES[$office])) {
            $this->readExport($contents);

            return;
        }

        $titles ??= self::TITLES[$office];
        $delimiter ??= self::DELIMITERS[$office];

        foreach (explode("\n", strtr(self::decode($contents), ["\r\n" => "\n", "\r" => "\n"])) as $index => $line) {
            if (trim($line, " \t".$delimiter) !== '') {
                $this->lines[$index + 1] = $line;
                $this->cells[$index + 1] = self::split($line, $delimiter);
            }
        }

        $names = self::names($this->cells[$titleLine] ?? []);
        foreach ($this->cells as $number => $cells) {
            if ($number > $titleLine && count($cells) === count($names)) {
                $sent = array_combine($names, $cells);
                $own = array_map(fn (string $title) => $sent[$title] ?? null, $titles);
                $this->people["Line {$number}"] = ['sent' => $sent, 'cells' => $own, 'passports' => [[(string) $own['passport_no'], (string) $own['passport_expires']]]];
            }
        }
    }

    /** Digits of any script as 0-9. */
    public static function ascii(string $value): string
    {
        return preg_replace_callback('/\p{Nd}/u', fn (array $digit) => (string) IntlChar::charDigitValue($digit[0]), $value);
    }

    /**
     * The words of a value, without the invisible marks that programs add.
     *
     * @return list<string>
     */
    public static function words(?string $value): array
    {
        return preg_split('/[\s\p{Z}]+/u', preg_replace('/\p{Cf}/u', '', (string) $value), -1, PREG_SPLIT_NO_EMPTY);
    }

    /**
     * Character by character, so it does not share PHP's CSV reader with the import.
     *
     * @return list<string>
     */
    private static function split(string $line, string $delimiter): array
    {
        $cells = [];
        $cell = '';
        $inQuotes = $wasQuoted = false;

        for ($i = 0, $length = strlen($line); $i < $length; $i++) {
            $sign = $line[$i];

            if ($inQuotes) {
                if ($sign !== '"') {
                    $cell .= $sign;
                } elseif (($line[$i + 1] ?? '') === '"') {
                    $cell .= '"';
                    $i++;
                } else {
                    $inQuotes = false;
                }
            } elseif ($sign === $delimiter) {
                $cells[] = $cell;
                $cell = '';
                $wasQuoted = false;
            } elseif ($sign === '"' && ! $wasQuoted && trim($cell) === '') {
                $cell = '';
                $inQuotes = $wasQuoted = true;
            } else {
                $cell .= $sign;
            }
        }

        return [...$cells, $cell];
    }

    /**
     * An empty title is "Column 3". A repeated one gets its number.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private static function names(array $cells): array
    {
        $names = [];
        foreach ($cells as $index => $cell) {
            $name = implode(' ', self::words($cell));
            $name = $name === '' ? 'Column '.($index + 1) : $name;
            $names[] = in_array($name, $names, true) ? "{$name} (".($index + 1).')' : $name;
        }

        return $names;
    }

    private static function decode(string $contents): string
    {
        return match (true) {
            str_starts_with($contents, "\xFF\xFE") => UConverter::transcode(substr($contents, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($contents, "\xEF\xBB\xBF") => substr($contents, 3),
            preg_match('//u', $contents) === 1 => $contents,
            // Windows-1256 by its exact name: "windows-1256" has two meanings here, and PHP 8.4 stops with a warning.
            default => UConverter::transcode($contents, 'UTF-8', 'ibm-9448_X100-2005'),
        };
    }

    /** The booking system's export writes the group and its flight once, with the members inside. */
    private function readExport(string $contents): void
    {
        $place = 0;
        foreach (json_decode(self::decode($contents))->groups ?? [] as $group) {
            foreach ($group->members ?? [] as $member) {
                $place++;
                $passports = [];
                foreach ($member->docs ?? [] as $document) {
                    if (($document->type ?? '') === 'passport') {
                        $passports[] = [(string) ($document->no ?? ''), (string) ($document->expires ?? '')];
                    }
                }

                $this->people[$member->ref ?? "Member {$place}"] = [
                    'sent' => ['group' => $group->code ?? null, 'flight' => ['no' => $group->flight->no ?? null, 'arrives' => $group->flight->arrives ?? null]] + json_decode((string) json_encode($member), true),
                    'cells' => [
                        'name' => ($member->name->first ?? '').' '.($member->name->last ?? ''),
                        'sex' => isset($member->sex) ? (string) $member->sex : null,
                        'birth_date' => isset($member->birth) ? (string) $member->birth : null,
                        'nationality' => $member->nat ?? null,
                        'mobile' => isset($member->contact->mobile) ? (string) $member->contact->mobile : null,
                        'group' => $group->code ?? null,
                        'flight' => $group->flight->no ?? null,
                    ],
                    'passports' => $passports,
                ];
            }
        }
        $this->people = $place === count($this->people) ? $this->people : []; // two members with one reference cannot be told apart
    }
}
