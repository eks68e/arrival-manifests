<?php

namespace App\Importing;

use App\Enums\IssueCode;
use App\Models\Group;
use App\Models\Office;
use Illuminate\Support\Collection;

/** Cleans one row on its own. Rules that compare rows are in PassportRepair and ListReconciler. */
class RowCleaner
{
    private const SEX = [
        'm' => 'M', 'male' => 'M', 'l' => 'M', 'ذكر' => 'M', '1' => 'M', // L: laki-laki
        'f' => 'F', 'female' => 'F', 'p' => 'F', 'أنثى' => 'F', 'انثى' => 'F', '2' => 'F', // P: perempuan
    ];

    private const MISSPELT_NATIONALITY = ['indonisia' => 'IDN'];

    private const OLDEST_AGE = 110;

    /** Passports are valid for ten years at most in most countries. Later than this is a typing mistake. */
    private const LONGEST_VALIDITY = 15;

    /** @param Collection<string, Group> $groups this office's groups, by code */
    public function __construct(
        private readonly Office $office,
        private readonly Collection $groups,
        private readonly DateReader $dates,
    ) {}

    /** M, F, or null for a word we do not know. */
    public static function sexOf(mixed $value): ?string
    {
        return self::SEX[mb_strtolower(Text::tidy($value))] ?? null;
    }

    /** Clean every value of a row. What cannot be decided with certainty becomes a problem for a person, never a guess. */
    public function clean(ParsedRow $source): CleanRow
    {
        $row = new CleanRow($source);

        if (! $source->readable) {
            $row->issue(IssueCode::UnreadableRow, 'The number of columns does not match the header.');

            return $row;
        }

        $group = $this->group($row);
        $this->flightAndArrival($row, $group);
        $this->name($row);
        $this->sex($row);
        $this->nationality($row);
        $this->birthDate($row, $group);
        $this->mobile($row);
        $this->passport($row, $group);

        return $row;
    }

    /** The group decides the flight and arrival. An unknown one is never replaced, but a group on the same flight is suggested. */
    private function group(CleanRow $row): ?Group
    {
        $old = $row->source->fields['group'];
        $code = mb_strtoupper(Text::tidy($old));
        $group = $this->groups->get($code);
        $row->values['group_id'] = $group?->id;

        if ($group) {
            $row->format('group', $old, $code, 'Spaces and letter case tidied');

            return $group;
        }

        $flight = $this->flightCode($row->source->fields['flight'] ?? null);
        $sameFlight = $this->groups->first(fn (Group $g) => $g->flight_no === $flight);
        $detail = match (true) {
            $code === '' && $sameFlight !== null => 'No group was given. The flight :flight belongs to :match: is that the right group?',
            $code === '' => 'No group was given.',
            $sameFlight !== null => 'Group ":group" is not in the operations list. Its flight :flight belongs to :match: is that the right group?',
            default => 'Group ":group" is not in the operations list.',
        };
        $row->issue(IssueCode::UnknownGroup, $detail, ['group' => $code, 'flight' => $flight, 'match' => $sameFlight?->code]);

        return null;
    }

    /** groups.csv is the truth, so its flight and arrival always win. */
    private function flightAndArrival(CleanRow $row, ?Group $group): void
    {
        if (! $group) {
            return;
        }

        $sent = $row->source->fields;

        if (! array_key_exists('flight', $sent)) {
            $row->format('flight', null, $group->flight_no, 'Not in the file: taken from the operations list');
        } else {
            $flight = $sent['flight'];
            $this->flightCode($flight) === $group->flight_no
            ? $row->format('flight', $flight, $group->flight_no, 'Flight number written in one way')
            : $row->correct('flight', $flight, $group->flight_no, 'Flight taken from groups.csv');
        }

        if (! array_key_exists('arrival', $sent)) {
            $row->format('arrival', null, $group->arrival(), 'Not in the file: taken from the operations list');

            return;
        }

        $old = $sent['arrival'];
        $stated = $row->source->arrivalMakkah;

        match (true) {
            $stated === $group->arrival() => $row->format('arrival', $old, $group->arrival(), 'Same moment written in Makkah time, Gregorian'),
            $stated === $group->arrivalDate() => $row->format('arrival', $old, $group->arrival(), 'Same day: the time was taken from the operations list'),
            $stated !== null && substr($stated, 0, 10) === $group->arrivalDate() => $row->correct('arrival', $old, $group->arrival(), 'Arrival time was different from groups.csv'),
            default => $row->correct('arrival', $old, $group->arrival(), 'Arrival day was different from groups.csv'),
        };
    }

    /** Only spaces are tidied. The spelling of a name is never touched. */
    private function name(CleanRow $row): void
    {
        $old = $row->source->fields['name'];
        $name = Text::tidy($old);
        $row->values['name'] = $name ?: null;
        $row->values['name_ar'] = Text::tidy($row->source->fields['name_ar'] ?? '') ?: null;

        $name === ''
            ? $row->issue(IssueCode::MissingName, 'No name was given.')
            : $row->format('name', $old, $name, 'Extra spaces removed');

        // Letters of any language, with the signs that names use. "???", "N/A" and "12345" are not names.
        if ($name !== '' && ($this->isBlank($name) || ! preg_match('/^(?=.*\p{L}.*\p{L})[\p{L}\p{M}\s.,\x27\x60\x{2018}\x{2019}\/()-]+$/u', $name))) {
            $row->issue(IssueCode::MissingName, '":value" does not look like a name.', ['value' => $name]);
        }

        if ($row->values['name_ar']) {
            $row->format('name_ar', $row->source->fields['name_ar'], $row->values['name_ar'], 'Extra spaces removed');
        }
    }

    /** The Indonesian L and P, Arabic words and the numbers 1 and 2 are known. Anything else is asked. */
    private function sex(CleanRow $row): void
    {
        $old = $row->source->fields['sex'];
        $sex = self::sexOf($old);
        $row->values['sex'] = $sex;

        $sex
            ? $row->format('sex', $old, $sex, 'Written as M or F')
            : $row->issue(IssueCode::MissingSex, 'The file says ":value", which does not tell us male or female.', ['value' => Text::tidy($old)]);
    }

    /** A known spelling is only a format. A misspelt country counts as a correction. */
    private function nationality(CleanRow $row): void
    {
        $old = $row->source->fields['nationality'];
        $key = mb_strtolower(Text::tidy($old));
        $known = Countries::code($old);
        $row->values['nationality'] = $known ?? self::MISSPELT_NATIONALITY[$key] ?? null;

        if ($known) {
            $row->format('nationality', $old, $known, 'Written as a 3-letter country code');
        } elseif (isset(self::MISSPELT_NATIONALITY[$key])) {
            $row->correct('nationality', $old, self::MISSPELT_NATIONALITY[$key], 'Misspelt country name corrected');
        } else {
            $row->issue(IssueCode::UnknownNationality, 'We do not recognise ":value" as a nationality.', ['value' => Text::tidy($old)]);
        }
    }

    /** A birth date after arrival, or an age above 110, is a mistake that only the office can correct. */
    private function birthDate(CleanRow $row, ?Group $group): void
    {
        $old = $row->source->fields['birth_date'];
        $row->values['birth_date'] = null;

        if ($this->isBlank($old)) {
            $row->issue(IssueCode::MissingBirthDate, 'No birth date was given.');

            return;
        }

        $read = $this->dates->read($old);

        if (! $read) {
            $row->issue(IssueCode::UnclearDate, 'The birth date ":value" cannot be read with certainty.', ['value' => Text::tidy($old)]);

            return;
        }

        $arrival = $group?->arrivalDate() ?? $this->groups->max(fn (Group $g) => $g->arrivalDate());
        $oldest = ((int) substr($arrival, 0, 4) - self::OLDEST_AGE).substr($arrival, 4);

        if ($read['date'] > $arrival || $read['date'] < $oldest) {
            $read['date'] > $arrival
                ? $row->issue(IssueCode::ImpossibleBirthDate, 'The birth date :date is after the arrival day.', ['date' => $read['date']])
                : $row->issue(IssueCode::ImpossibleBirthDate, 'The birth date :date would make this person older than :age.', ['date' => $read['date'], 'age' => self::OLDEST_AGE]);

            return;
        }

        $row->values['birth_date'] = $read['date'];
        $this->recordDate($row, 'birth_date', $old, $read);
    }

    /** The mobile is optional, so an unreadable one never stops a pilgrim. */
    private function mobile(CleanRow $row): void
    {
        $old = $row->source->fields['mobile'];
        $row->values['mobile'] = null;

        if ($this->isBlank($old)) {
            return;
        }

        $dial = $this->office->dial_code;
        $number = preg_replace('/[^\d+]/', '', Text::digits((string) $old));

        $number = match (true) {
            str_starts_with($number, '+') => substr($number, 1),
            str_starts_with($number, '00') => substr($number, 2),
            str_starts_with($number, '0') && $dial !== null => $dial.substr($number, 1),
            $dial !== null && str_starts_with($number, $dial) => $number,
            default => '',
        };

        if (! preg_match('/^[1-9]\d{9,14}$/', $number)) {
            $row->correct('mobile', $old, null, 'Mobile number could not be read, so it was left empty');

            return;
        }

        $row->values['mobile'] = '+'.$number;
        $row->format('mobile', $old, '+'.$number, 'Written in international format');
    }

    /** The passport has to be valid for Group::PASSPORT_MONTHS after the day of arrival. */
    private function passport(CleanRow $row, ?Group $group): void
    {
        $row->values['passport_no'] = null;
        $row->values['passport_expires'] = null;

        $passports = [];
        foreach ($row->source->passports as $passport) {
            $number = mb_strtoupper(preg_replace('/\s+/u', '', Text::digits(Text::tidy($passport['number']))));

            if ($number !== '') {
                $passports[] = ['old' => $passport['number'], 'number' => $number, 'old_expiry' => $passport['expires'], 'expiry' => $this->dates->read($passport['expires'])];
            }
        }

        if ($passports === []) {
            $row->issue(IssueCode::MissingPassport, 'No passport number was given.');

            return;
        }

        $chosen = $this->choosePassport($row, $passports, $group);

        if (! $chosen) {
            return;
        }

        $row->values['passport_no'] = $chosen['number'];
        $row->format('passport_no', $chosen['old'], $chosen['number'], 'Spaces removed and letters made capital');

        if (! $chosen['expiry']) {
            $this->isBlank($chosen['old_expiry'])
                ? $row->issue(IssueCode::MissingExpiry, 'No passport expiry date was given.')
                : $row->issue(IssueCode::UnclearDate, 'The passport expiry ":value" cannot be read with certainty.', ['value' => Text::tidy($chosen['old_expiry'])]);

            return;
        }

        $row->values['passport_expires'] = $chosen['expiry']['date'];
        $this->recordDate($row, 'passport_expires', $chosen['old_expiry'], $chosen['expiry']);

        if ($group && (int) $chosen['expiry']['date'] > (int) $group->arrivalDate() + self::LONGEST_VALIDITY) {
            $row->issue(IssueCode::UnclearDate, 'The passport expiry :date is more than :years years after arrival.', ['date' => $chosen['expiry']['date'], 'years' => self::LONGEST_VALIDITY]);
        }

        if ($group && $chosen['expiry']['date'] < $group->passportValidUntil()) {
            $row->issue(...self::expiresTooSoon($group, $chosen['expiry']['date']));
        }
    }

    /** @return array{code: IssueCode, detail: string, params: array<string, mixed>} */
    public static function expiresTooSoon(Group $group, string $expiry): array
    {
        return [
            'code' => IssueCode::PassportExpired,
            'detail' => 'The passport expires on :expiry. It must be valid until :until or later: :months months after arrival on :arrival.',
            'params' => ['expiry' => $expiry, 'until' => $group->passportValidUntil(), 'months' => Group::PASSPORT_MONTHS, 'arrival' => $group->arrivalDate()],
        ];
    }

    /**
     * Several passports: use the only one that is valid long enough. When more are valid, ask.
     *
     * @param  list<array{old: mixed, number: string, old_expiry: mixed, expiry: array{date: string, reason: string, interpreted: bool}|null}>  $passports
     * @return array{old: mixed, number: string, old_expiry: mixed, expiry: array{date: string, reason: string, interpreted: bool}|null}|null
     */
    private function choosePassport(CleanRow $row, array $passports, ?Group $group): ?array
    {
        if (count($passports) === 1) {
            return $passports[0];
        }

        $valid = $group
            ? array_values(array_filter($passports, fn ($p) => $p['expiry'] && $p['expiry']['date'] >= $group->passportValidUntil()))
            : $passports;

        if (count($valid) > 1) {
            $row->issue(IssueCode::SeveralPassports, 'Which passport will be used? :numbers', ['numbers' => array_column($valid, 'number')]);

            return null;
        }

        $listed = $passports;

        // One valid passport: use it. None valid: keep the newest, which is then refused as expired.
        usort($passports, fn ($a, $b) => ($b['expiry']['date'] ?? '') <=> ($a['expiry']['date'] ?? ''));
        $chosen = $valid[0] ?? $passports[0];

        if ($valid) {
            $row->correct('passport_no', implode(', ', array_column($listed, 'old')), $chosen['number'], 'Two passports listed: used the only one valid long enough after arrival');
            $row->correct('passport_expires', implode(', ', array_column($listed, 'old_expiry')), $chosen['expiry']['date'], 'Expiry date of the passport that is used');
        } else {
            $row->correct('passport_no', implode(', ', array_column($listed, 'old')), $chosen['number'], 'Several passports listed, none valid long enough after arrival: kept the one that expires last');
        }

        return $chosen;
    }

    /**
     * A date that needed interpreting counts as a correction. One that was only written differently does not.
     *
     * @param  array{date: string, reason: string, interpreted: bool}  $read
     */
    private function recordDate(CleanRow $row, string $field, mixed $old, array $read): void
    {
        $read['interpreted']
            ? $row->correct($field, $old, $read['date'], $read['reason'])
            : $row->format($field, $old, $read['date'], $read['reason']);
    }

    /** For comparing: "SV 123" and "sv-123" are the same flight. */
    private function flightCode(mixed $value): string
    {
        return mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $value));
    }

    /** Offices also write "N/A" or "-" for an empty value. */
    private function isBlank(mixed $value): bool
    {
        return in_array(mb_strtolower(Text::tidy($value)), ['', 'n/a', 'na', 'null', '-'], true);
    }
}
