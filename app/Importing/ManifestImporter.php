<?php

namespace App\Importing;

use App\Approval\DecisionLog;
use App\Approval\ListWorkflow;
use App\Approval\Notifier;
use App\Enums\DecisionAction;
use App\Enums\ListStage;
use App\Enums\Role;
use App\Importing\Parsers\AnatoliaParser;
use App\Importing\Parsers\IndusParser;
use App\Importing\Parsers\ManifestParser;
use App\Importing\Parsers\NusantaraParser;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use App\Models\User;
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
        private readonly ListWorkflow $workflow,
        private readonly DecisionLog $log,
        private readonly Notifier $notify,
    ) {}

    /**
     * A new file replaces the office's current list. Sending the current file again
     * changes nothing and returns the existing import (wasRecentlyCreated is false).
     * Work done by hand on the current list is replaced only when the person says so.
     *
     * @throws ImportFailed
     */
    public function import(Office $office, string $contents, string $filename, ?User $by = null, bool $replaceManualWork = false): ManifestImport
    {
        $hash = hash('sha256', $contents);
        $current = $office->currentImport()->first();

        if ($current?->sha256 === $hash) {
            return $current;
        }

        if ($current) {
            $this->workflow->assertEditable($current);

            if (! $replaceManualWork && $this->hasManualWork($current)) {
                throw new ImportFailed(__('People have corrected or taken off records in the current list. A new file replaces that work. Tick the box to confirm.'));
            }
        }

        $file = self::parserFor($office)->parse($contents);

        if ($file->rows === []) {
            throw new ImportFailed(__('There are no pilgrims in this file.'));
        }

        $rows = $this->clean($office, $file);
        $path = "manifests/{$office->code}/{$hash}";
        Storage::put($path, $contents);

        return DB::transaction(function () use ($office, $filename, $hash, $path, $file, $rows, $by) {
            if ($current = $office->currentImport()->lockForUpdate()->first()) {
                $this->workflow->assertEditable($current);
            }

            $office->hasMany(ManifestImport::class)->update(['is_current' => false]);

            $import = ManifestImport::create([
                'office_id' => $office->id,
                'filename' => $filename,
                'sha256' => $hash,
                'stored_path' => $path,
                'stage' => ListStage::WithOffice,
                'declared_total' => $file->declaredTotal,
                'skipped_lines' => $file->skipped,
            ]);

            $this->save($import, $rows);
            $import->update(['people_summary' => $this->reconciler->run($import)]);
            $this->log->record(DecisionAction::FileUploaded, $by, null, $import, details: [['field' => 'file', 'old' => null, 'new' => $filename]]);
            $this->notify->tell($this->notify->office($office->id, Role::Supervisor), ':by uploaded a new file.', ['by' => $by->username ?? 'Command line'], route('imports.show', $import, absolute: false), $filename);

            return $import;
        });
    }

    public static function parserFor(Office $office): ManifestParser
    {
        $parser = self::PARSERS[$office->code] ?? throw new ImportFailed(__('No file layout is set up for :office.', ['office' => __($office->name)]));

        return new $parser;
    }

    public function hasManualWork(ManifestImport $list): bool
    {
        return $list->records()->where(fn ($query) => $query->whereNotNull('removed_reason')->orWhereHas('changes', fn ($q) => $q->where('kind', RecordChange::MANUAL)))->exists();
    }

    /** The row as it arrived, with the cleaner for its file. @return array{RowCleaner, ParsedRow} */
    public function sourceOf(ImportRecord $record): array
    {
        $file = self::parserFor($record->office)->parse(Storage::get($record->import->stored_path));

        return [$this->cleanerFor($record->office, $file), $file->rows[$record->position - 1]];
    }

    public function cleanOne(RowCleaner $cleaner, ParsedRow $source): CleanRow
    {
        $row = $cleaner->clean($source);
        $this->passports->apply([$row]);

        return $row;
    }

    /** @return list<CleanRow> */
    private function clean(Office $office, ParsedFile $file): array
    {
        $rows = array_map($this->cleanerFor($office, $file)->clean(...), $file->rows);
        $this->passports->apply($rows);

        return $rows;
    }

    private function cleanerFor(Office $office, ParsedFile $file): RowCleaner
    {
        $dates = [];
        foreach ($file->rows as $row) {
            $dates[] = $row->fields['birth_date'] ?? null;
            array_push($dates, ...array_column($row->passports, 'expires'));
        }

        return new RowCleaner($office, $office->groups->keyBy('code'), new DateReader($dates));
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
