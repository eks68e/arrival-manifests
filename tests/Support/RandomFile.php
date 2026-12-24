<?php

namespace Tests\Support;

use DateTimeImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A made-up office file with a random layout and planted mistakes. The right answer for each line is
 * decided when the mistake is planted. It does not use any code of the application.
 */
class RandomFile
{
    private const TITLES = [
        'group' => ['Group', 'Grp', 'GROUP CODE', 'المجموعة', 'Kumpulan'],
        'name' => ['Name', 'Full Name', 'Pilgrim Name', 'الاسم الكامل', 'Nama'],
        'passport_no' => ['Passport No.', 'PP No', 'PASSPORT NUMBER', 'رقم الجواز', 'No. Paspor'],
        'birth_date' => ['DOB', 'Date of Birth', 'Birth Date', 'تاريخ الميلاد', 'Tanggal Lahir'],
        'sex' => ['Sex', 'Gender', 'M/F', 'الجنس', 'Jantina'],
        'nationality' => ['Nationality', 'Citizenship', 'Country', 'الجنسية', 'Warganegara'],
        'mobile' => ['Mobile', 'Phone No.', 'Contact', 'رقم الجوال', 'No. Telefon'],
        'passport_expires' => ['Expiry Date', 'Passport Expiry', 'PP Valid Until', 'انتهاء الجواز', 'Masa Berlaku'],
        'flight' => ['Flight', 'Flt', 'Flight No', 'الرحلة', 'Penerbangan'],
        'arrival_date' => ['Arrival Date', 'Arr. Date', 'Date of Arrival', 'تاريخ الوصول', 'Tarikh Tiba'],
        'arrival_time' => ['Arrival Time', 'Arr. Time', 'ETA', 'وقت الوصول', 'Masa Tiba'],
        'x1' => ['No.', '#', 'Bil', 'م', 'S/N'],
        'x2' => ['Remarks', 'Notes', 'Room', 'ملاحظات', 'Catatan'],
    ];

    public const GROUPS = [
        ['T1', 60, 'ZZ101', '2027-04-26 09:40', 'JED'], ['T2', 60, 'ZZ102', '2027-04-27 22:15', 'MED'],
        ['T3', 60, 'ZZ103', '2027-05-02 00:20', 'JED'], ['T4', 8, 'ZZ104', '2027-05-03 17:05', 'MED'],
    ];

    /** @var array<int, array{string, string, string}> line number => state, problem, what was planted */
    public array $expected = [];

    /** @var array<string, string> our field => the title in this file */
    public array $columns = [];

    public string $contents = '';

    public string $layout = '';

    private Randomizer $random;

    private int $people = 0;

    public function __construct(int $seed, int $size = 120, bool $mistakes = true)
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $delimiter = $this->pick([',', ';', "\t", '|']);
        $format = $this->pick(['d/m/Y', 'm/d/Y', 'Y-m-d', 'd-M-Y', 'd.m.Y', 'Ymd', 'Y/m/d']);
        $language = $this->random->getInt(0, 5);
        $fields = $this->random->shuffleArray(array_keys(self::TITLES));
        foreach ($fields as $field) {
            $titles[$field] = self::TITLES[$field][$language === 5 ? $this->random->getInt(0, 4) : $language];
        }
        $this->columns = array_diff_key($titles, ['x1' => 1, 'x2' => 1]);
        $this->layout = strtr($delimiter, ["\t" => 'tab'])." {$format} language {$language}";

        $rows = $mistakes ? $this->mistakes($format) : [];
        while (count($rows) < $size) {
            $rows[] = [$this->person($format, ['T1', 'T2', 'T3'][count($rows) % 3]), 'accepted', '', 'clean'];
        }
        $rows = $this->random->shuffleArray($rows);

        // T4 has 8 places: the first 8 people in the file get them.
        $places = self::GROUPS[3][1];
        foreach ($rows as $index => $row) {
            if ($row[2] === 'group_over_capacity' && $places-- > 0) {
                $rows[$index] = [$row[0], 'accepted', '', 'early enough for a place'];
            }
        }

        $lines = array_fill(0, $this->random->getInt(0, 3), 'List of pilgrims 1448');
        $lines[] = $this->line($titles, $fields, $delimiter);
        foreach ($rows as $index => [$row, $state, $problem, $planted]) {
            if ($index === 50) {
                array_push($lines, '', $this->line($titles, $fields, $delimiter));
            }
            $lines[] = $this->line($row + ['x1' => $index + 1, 'x2' => ''], $fields, $delimiter);
            $this->expected[count($lines)] = [$state, $problem, $planted];
        }

        $contents = implode($this->pick(["\r\n", "\n"]), $lines);
        $this->contents = match ($this->random->getInt(0, 2)) {
            0 => "\xEF\xBB\xBF".$contents,
            1 => "\xFF\xFE".mb_convert_encoding($contents, 'UTF-16LE', 'UTF-8'),
            default => $contents,
        };
    }

    /** @return list<array{array<string, string>, string, string, string}> */
    private function mistakes(string $format): array
    {
        $rows = [];
        $plant = function (string $state, string $problem, string $planted, array $changes = [], int $times = 2, ?array $person = null) use (&$rows, $format) {
            for ($i = 0; $i < $times; $i++) {
                $rows[] = [$changes + ($person ?? $this->person($format, $this->pick(['T1', 'T2', 'T3']))), $state, $problem, $planted];
            }
        };

        $plant('waiting', 'missing_birth_date', 'no birth date', ['birth_date' => $this->pick(['', 'N/A', '-'])]);
        $plant('waiting', 'missing_sex', 'unknown sex', ['sex' => $this->pick(['', '?', 'X'])]);
        $plant('waiting', 'missing_passport', 'no passport', ['passport_no' => '']);
        $plant('waiting', 'missing_name', 'no name', ['name' => '']);
        $plant('waiting', 'missing_expiry', 'no expiry', ['passport_expires' => '']);
        $plant('waiting', 'unknown_group', 'unknown group', ['group' => $this->pick(['T9', '', 'TT'])]);
        $plant('waiting', 'unknown_nationality', 'unknown nationality', ['nationality' => $this->pick(['Malasia', 'Atlantis', ''])]);
        $plant('waiting', 'impossible_birth_date', 'too old', ['birth_date' => $this->date('1899-02-13', $format)]);
        $plant('waiting', 'impossible_birth_date', 'born after arrival', ['birth_date' => $this->date('2029-08-19', $format)]);
        $plant('waiting', 'unclear_date', 'unreadable birth date', ['birth_date' => $this->pick(['31/02/1985', '14/05/80', '1980', 'May 1980'])]);
        $plant('waiting', 'passport_format', 'O for zero without proof', ['passport_no' => 'A12O'.$this->random->getInt(10000, 99999)], 1);
        $plant('refused', 'passport_expired', 'expired passport', ['passport_expires' => $this->date('2027-04-25', $format)]);
        $plant('fixed', '', 'wrong flight', ['flight' => 'ZZ999']);
        $plant('fixed', '', 'wrong arrival time', ['arrival_time' => '11:11']);
        $plant('fixed', '', 'unreadable mobile', ['mobile' => $this->pick(['12-34', 'none', '6.01E+10'])]);

        $twice = $this->person($format, 'T1');
        $plant('same', '', 'same row twice', person: $twice);
        $shared = $this->person($format, 'T2');
        $plant('waiting', 'passport_shared', 'passport of two people', person: $shared, times: 1);
        $plant('waiting', 'passport_shared', 'passport of two people', ['passport_no' => $shared['passport_no']], 1);
        $moving = $this->person($format, 'T1');
        $plant('waiting', 'two_groups', 'person in two groups', person: $moving, times: 1);
        $plant('waiting', 'two_groups', 'person in two groups', array_intersect_key($this->person($format, 'T3'), ['group' => 1, 'flight' => 1, 'arrival_date' => 1, 'arrival_time' => 1]), 1, $moving);
        for ($i = 0; $i < 10; $i++) {
            $rows[] = [$this->person($format, 'T4'), 'waiting', 'group_over_capacity', 'group with too many people'];
        }

        return $rows;
    }

    /** @return array<string, string> someone without mistakes, written in one of the usual ways */
    private function person(string $format, string $group): array
    {
        $this->people++;
        $index = (int) substr($group, 1) - 1;
        $arrival = new DateTimeImmutable(self::GROUPS[$index][3]);
        $isMale = $this->random->getInt(0, 1) === 1;
        $number = 10000000 + $this->people * 137 + $this->random->getInt(0, 100);
        $words = ['Adam', 'Bakri', 'Chik', 'Daud', 'Ehsan', 'Fikri', 'Ghani', 'Hadi', 'Irfan', 'Johan', 'Kasim', 'Latif'];
        $phone = '1'.$this->random->getInt(10000000, 99999999);

        return [
            'group' => $this->pick([$group, strtolower($group), " {$group} "]),
            'name' => $this->pick([$words[$this->people % 12].'  '.$words[intdiv($this->people, 12) % 12].' bin Omar', mb_strtoupper($words[$this->people % 12].' '.$words[intdiv($this->people, 12) % 12]).' BIN OMAR']),
            'passport_no' => $this->pick(['A'.$number, 'a'.$number, 'A '.$number]),
            // Days above 12 are common, so each file proves its own order.
            'birth_date' => $this->date(sprintf('%d-%02d-%02d', $this->random->getInt(1940, 2005), $this->random->getInt(1, 12), $this->random->getInt(1, 28)), $format),
            'sex' => $isMale ? $this->pick(['M', 'Male', 'ذكر', '1']) : $this->pick(['F', 'female', 'أنثى', '2']),
            'nationality' => $this->pick(['Malaysia', 'MYS', 'malaysian', 'ماليزي']),
            'mobile' => $this->pick(['+60'.$phone, '0'.$phone, '60'.$phone, '']),
            'passport_expires' => $this->date(sprintf('%d-%02d-%02d', $this->random->getInt(2028, 2036), $this->random->getInt(1, 12), $this->random->getInt(1, 28)), $format),
            'flight' => $this->pick([self::GROUPS[$index][2], 'ZZ '.substr(self::GROUPS[$index][2], 2)]),
            'arrival_date' => $arrival->format($format),
            'arrival_time' => $arrival->format($this->pick(['H:i', 'h:i A'])),
        ];
    }

    private function date(string $date, string $format): string
    {
        return (new DateTimeImmutable($date))->format($format);
    }

    private function line(array $values, array $fields, string $delimiter): string
    {
        return implode($delimiter, array_map(fn ($field) => (string) $values[$field], $fields));
    }

    private function pick(array $options): string
    {
        return $options[$this->random->getInt(0, count($options) - 1)];
    }
}
