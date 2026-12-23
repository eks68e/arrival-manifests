<?php

namespace App\Importing\Parsers;

use App\Importing\ImportFailed;
use App\Importing\ParsedFile;
use App\Importing\ParsedRow;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

class AnatoliaParser implements ManifestParser
{
    /** Read the JSON export: groups, with their members inside. */
    public function parse(string $contents): ParsedFile
    {
        $data = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $contents), true);

        if (! is_array($data) || ($data['office']['code'] ?? null) !== 'APO' || ! is_array($data['groups'] ?? null)) {
            throw new ImportFailed(__('This is not an export from the Anatolia booking system. Did you choose the right office?'));
        }

        $rows = [];
        foreach ($data['groups'] as $group) {
            foreach ($group['members'] ?? [] as $member) {
                $rows[] = $this->row($group, $member, count($rows) + 1);
            }
        }

        return new ParsedFile($rows);
    }

    /** The values as they stand in the export. */
    public function originals(array $raw): array
    {
        $passports = array_filter($raw['docs'] ?? [], fn ($doc) => ($doc['type'] ?? null) === 'passport');
        $text = fn (mixed $value) => $value === null ? null : (string) $value;

        return [
            'passport_no' => implode(', ', array_column($passports, 'no')),
            'passport_expires' => implode(', ', array_column($passports, 'expires')),
            'name' => ($raw['name']['first'] ?? '').' '.($raw['name']['last'] ?? ''),
            'sex' => $text($raw['sex'] ?? null),
            'birth_date' => $text($raw['birth'] ?? null),
            'nationality' => $text($raw['nat'] ?? null),
            'mobile' => $text($raw['contact']['mobile'] ?? null),
            'group' => $text($raw['group'] ?? null),
            'flight' => $text($raw['flight']['no'] ?? null),
            'arrival' => $text($raw['flight']['arrives'] ?? null),
        ];
    }

    /**
     * One member, with the group and flight that the export writes only once for each group.
     *
     * @param  array<string, mixed>  $group
     * @param  array<string, mixed>  $member
     */
    private function row(array $group, array $member, int $position): ParsedRow
    {
        $flight = ['no' => $group['flight']['no'] ?? null, 'arrives' => $group['flight']['arrives'] ?? null];
        $passports = array_filter($member['docs'] ?? [], fn ($doc) => ($doc['type'] ?? null) === 'passport');

        return new ParsedRow(
            ref: $member['ref'] ?? "Member {$position}",
            raw: ['group' => $group['code'] ?? null, 'flight' => $flight] + $member,
            fields: [
                'name' => ($member['name']['first'] ?? '').' '.($member['name']['last'] ?? ''),
                'sex' => $member['sex'] ?? null,
                'birth_date' => $member['birth'] ?? null,
                'nationality' => $member['nat'] ?? null,
                'mobile' => $member['contact']['mobile'] ?? null,
                'group' => $group['code'] ?? null,
                'flight' => $flight['no'],
                'arrival' => $flight['arrives'],
            ],
            passports: array_values(array_map(fn ($doc) => ['number' => $doc['no'] ?? null, 'expires' => $doc['expires'] ?? null], $passports)),
            arrivalMakkah: $this->toMakkah($flight['arrives']),
        );
    }

    /** Some arrivals are in UTC ("Z"), others already have +03:00. */
    private function toMakkah(?string $time): ?string
    {
        try {
            return $time ? (new DateTimeImmutable($time))->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('Y-m-d H:i') : null;
        } catch (Exception) {
            return null;
        }
    }
}
