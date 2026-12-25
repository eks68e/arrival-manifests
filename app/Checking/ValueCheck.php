<?php

namespace App\Checking;

use DateTimeImmutable;
use Locale;

/** Does a saved value say the same as the cell in the file? Decided again from the start, without App\Importing. */
class ValueCheck
{
    /** The two-letter code of each country we may save. ICU, a library outside this project, knows their names. */
    private const COUNTRIES = ['IDN' => 'ID', 'PAK' => 'PK', 'TUR' => 'TR', 'MYS' => 'MY', 'BGD' => 'BD', 'IND' => 'IN', 'IRN' => 'IR', 'IRQ' => 'IQ', 'EGY' => 'EG', 'NGA' => 'NG', 'DZA' => 'DZ', 'MAR' => 'MA', 'TUN' => 'TN', 'LBY' => 'LY', 'SDN' => 'SD', 'SOM' => 'SO', 'SEN' => 'SN', 'YEM' => 'YE', 'JOR' => 'JO', 'SYR' => 'SY', 'LBN' => 'LB', 'PSE' => 'PS', 'SAU' => 'SA', 'ARE' => 'AE', 'KWT' => 'KW', 'BHR' => 'BH', 'QAT' => 'QA', 'OMN' => 'OM', 'AFG' => 'AF', 'UZB' => 'UZ', 'KAZ' => 'KZ', 'SGP' => 'SG', 'THA' => 'TH', 'PHL' => 'PH', 'GBR' => 'GB', 'FRA' => 'FR', 'DEU' => 'DE', 'USA' => 'US'];

    private bool $provesDayFirst = false;

    private bool $provesMonthFirst = false;

    /** @var array<string, ?bool> */
    private array $countries = [];

    /** @param iterable<?string> $dates every birth and expiry date in the file: only they can prove the order of 09/01/1968 */
    public function __construct(iterable $dates, private readonly ?string $dialCode)
    {
        foreach ($dates as $date) {
            if ([$first, $second, $year] = $this->threeNumbers($date)) {
                $this->provesDayFirst = $this->provesDayFirst || ($first > 12 && checkdate($second, $first, $year));
                $this->provesMonthFirst = $this->provesMonthFirst || ($second > 12 && checkdate($first, $second, $year));
            }
        }
    }

    /** True or false, or null when this second reading cannot tell. */
    public function agrees(string $field, ?string $sent, string $saved): ?bool
    {
        return match ($field) {
            'name', 'name_ar' => RawFile::words($sent) === RawFile::words($saved),
            'sex' => preg_match($saved === 'M' ? '/^(m|male|l|1|ذكر)$/iu' : '/^(f|female|p|2|[أا]نثى)$/iu', implode('', RawFile::words($sent))) === 1,
            'birth_date', 'passport_expires' => $this->day($sent) === $saved,
            'passport_no' => self::passport($sent) === self::passport($saved),
            'group' => mb_strtoupper(implode(' ', RawFile::words($sent))) === $saved,
            'mobile' => $this->mobile($sent, $saved),
            'nationality' => $this->countries["{$sent}|{$saved}"] ??= $this->country(mb_strtolower(implode(' ', RawFile::words($sent))), $saved),
            default => null,
        };
    }

    public static function passport(?string $number): string
    {
        return mb_strtoupper(RawFile::ascii(implode('', RawFile::words($number))));
    }

    /** What offices write when they have no value. */
    public static function isEmpty(?string $sent): bool
    {
        return preg_match('/^(|-|n\/a|na|null)$/i', implode('', RawFile::words($sent))) === 1;
    }

    private function mobile(?string $sent, string $saved): bool
    {
        $number = ltrim(preg_replace('/\D/', '', RawFile::ascii((string) $sent)), '0');

        return $number !== '' && in_array($saved, ["+{$number}", "+{$this->dialCode}{$number}"], true);
    }

    /** The day a cell means, or null when that is not certain. */
    private function day(?string $sent): ?string
    {
        $sent = preg_replace('/[ T]0?0:00(:00(\.0+)?)?$/', '', RawFile::ascii(implode(' ', RawFile::words($sent))));

        if (preg_match('/^-?\d{6,11}$/', $sent) || (preg_match('/^-?\d{5}$/', $sent) && (int) $sent % 86400 === 0)) {
            $day = DateTimeImmutable::createFromFormat('!Ymd', $sent);

            return $day && strlen($sent) === 8 && $day->format('Ymd') === $sent && $sent > '18000000' && $sent < '21000000'
                ? $day->format('Y-m-d')
                : (new DateTimeImmutable("@{$sent}"))->format('Y-m-d');
        }

        if (preg_match('/[a-z]{3,}/i', $sent, $month) && preg_match_all('/\d+/', $sent, $numbers) && count($numbers[0]) === 2) {
            [$day, $year] = $numbers[0];
            $read = DateTimeImmutable::createFromFormat('!j M Y', "{$day} ".substr($month[0], 0, 3)." {$year}");

            return $read && $read->format('j') === ltrim($day, '0') ? $read->format('Y-m-d') : null;
        }

        if (preg_match('/^(\d{4})\D(\d{1,2})\D(\d{1,2})$/', $sent, $m)) {
            return $this->real((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (! [$first, $second, $year] = $this->threeNumbers($sent)) {
            return null;
        }

        return match (true) {
            $first > 12 || $first === $second => $this->real($year, $second, $first),
            $second > 12 => $this->real($year, $first, $second),
            $this->provesDayFirst === $this->provesMonthFirst => null,
            $this->provesDayFirst => $this->real($year, $second, $first),
            default => $this->real($year, $first, $second),
        };
    }

    /** @return array{int, int, int}|null the numbers of 25/03/1990, in the order they are written */
    private function threeNumbers(?string $sent): ?array
    {
        $sent = preg_replace('/[ T]0?0:00(:00(\.0+)?)?$/', '', RawFile::ascii(implode(' ', RawFile::words($sent))));

        return preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/', $sent, $m) ? [(int) $m[1], (int) $m[2], (int) $m[3]] : null;
    }

    private function real(int $year, int $month, int $day): ?string
    {
        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /** A name of this country is right and a name of another one is wrong. Words such as "Bengali" cannot be told. */
    private function country(string $sent, string $saved): ?bool
    {
        if ($sent === strtolower($saved) || $sent === strtolower(self::COUNTRIES[$saved] ?? '')) {
            return true;
        }

        $names = fn (string $code) => array_map(fn (string $language) => preg_replace('/^ال/u', '', mb_strtolower((string) Locale::getDisplayRegion("und-{$code}", $language))), ['en', 'ar', 'tr', 'id', 'fr']);
        $sent = preg_replace('/^ال/u', '', $sent);

        foreach (self::COUNTRIES as $long => $short) {
            if ($sent === strtolower($long) || $sent === strtolower($short) || in_array($sent, $names($short), true)) {
                return $long === $saved;
            }
        }

        // "Pakistani", "باكستاني" and "Indonisia" begin like the name of their country.
        return array_any($names(self::COUNTRIES[$saved] ?? 'ZZ'), fn (string $name) => mb_strlen($sent) >= 4 && mb_substr($name, 0, 4) === mb_substr($sent, 0, 4)) ?: null;
    }
}
