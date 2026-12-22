<?php

namespace App\Importing;

use App\Importing\Parsers\AnatoliaParser;
use App\Importing\Parsers\IndusParser;
use App\Importing\Parsers\ManifestParser;
use App\Importing\Parsers\NusantaraParser;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Brings one office file in: read, clean, save, then compare with every other row.
 * It all happens in one transaction, so a failure leaves nothing half-imported.
 */
class ManifestImporter
{
    private const PARSERS = [
        'NHO' => NusantaraParser::class,
        'IHS' => IndusParser::class,
        'APO' => AnatoliaParser::class,
    ];

    public function __construct(
        private readonly PassportRepair $passports,
        private readonly ListReconciler $reconciler,
    ) {}

    /**
     * A new file replaces the office's current list. Sending the current file again
     * changes nothing and returns the existing import (wasRecentlyCreated is false).
     *
     * @throws ImportFailed
     */
    public function import(Office $office, string $contents, string $filename): ManifestImport
    {
        $hash = hash('sha256', $contents);
        $current = $office->currentImport()->first();

        if ($current?->sha256 === $hash) {
            return $current;
        }

        $file = self::parserFor($office)->parse($contents);

        if ($file->rows === []) {
            throw new ImportFailed(__('There are no pilgrims in this file.'));
        }

        $rows = $this->clean($office, $file);
        $path = "manifests/{$office->code}/{$hash}";
        Storage::put($path, $contents);

        return DB::transaction(function () use ($office, $filename, $hash, $path, $file, $rows) {
            $office->hasMany(ManifestImport::class)->update(['is_current' => false]);

            $import = ManifestImport::create([
                'office_id' => $office->id,
                'filename' => $filename,
                'sha256' => $hash,
                'stored_path' => $path,
                'declared_total' => $file->declaredTotal,
                'skipped_lines' => $file->skipped,
            ]);

            $this->save($import, $rows);
            $this->reconciler->run($import);

            return $import;
        });
    }

    public static function parserFor(Office $office): ManifestParser
    {
        $parser = self::PARSERS[$office->code] ?? throw new ImportFailed(__('No file layout is set up for :office.', ['office' => __($office->name)]));

        return new $parser;
    }

    /** @return list<CleanRow> */
    private function clean(Office $office, ParsedFile $file): array
    {
        $dates = [];
        foreach ($file->rows as $row) {
            $dates[] = $row->fields['birth_date'] ?? null;
            array_push($dates, ...array_column($row->passports, 'expires'));
        }

        $cleaner = new RowCleaner($office, $office->groups->keyBy('code'), new DateReader($dates));
        $rows = array_map($cleaner->clean(...), $file->rows);
        $this->passports->apply($rows);

        return $rows;
    }

    /** @param list<CleanRow> $rows */
    private function save(ManifestImport $import, array $rows): void
    {
        $changes = $issues = [];

        foreach ($rows as $index => $row) {
            $record = ImportRecord::create([
                'manifest_import_id' => $import->id,
                'office_id' => $import->office_id,
                'position' => $index + 1,
                'source_ref' => $row->source->ref,
                'raw' => $row->source->raw,
            ] + $row->values);

            foreach ($row->changes as $change) {
                $changes[] = ['import_record_id' => $record->id] + $change;
            }
            foreach ($row->issues as $issue) {
                $issues[] = [
                    'import_record_id' => $record->id,
                    'code' => $issue['code']->value,
                    'scope' => RecordIssue::RECORD,
                    'detail' => $issue['detail'],
                    'params' => json_encode($issue['params'], JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        // In parts, because databases limit how many values one insert can hold.
        foreach (array_chunk($changes, 500) as $part) {
            RecordChange::insert($part);
        }
        foreach (array_chunk($issues, 500) as $part) {
            RecordIssue::insert($part);
        }
    }
}
