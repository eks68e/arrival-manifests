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
