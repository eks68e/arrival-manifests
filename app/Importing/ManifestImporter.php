<?php

namespace App\Importing;

use App\Approval\DecisionLog;
use App\Approval\ListWorkflow;
use App\Approval\Notifier;
use App\Checking\SecondCheck;
use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\Role;
use App\Importing\Parsers\AnatoliaParser;
use App\Importing\Parsers\IndusParser;
use App\Importing\Parsers\LayoutParser;
use App\Importing\Parsers\ManifestParser;
use App\Importing\Parsers\NusantaraParser;
use App\Models\ChangeRequest;
use App\Models\FileLayout;
use App\Models\Group;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use App\Models\User;
use App\Support\PrivateFiles;
use App\Support\SourceRef;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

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
        private readonly SecondCheck $check,
    ) {}

    /**
     * A new file replaces the office's current list. Sending the current file again
     * changes nothing and returns the existing import (wasRecentlyCreated is false).
     * Work done by hand on the current list is replaced only when the person says so.
     * An office without its own parser needs a layout: one confirmed before, or $confirmed now.
     *
     * @throws ImportFailed
     */
    public function import(Office $office, string $contents, string $filename, ?User $by = null, bool $replaceManualWork = false, ?FileLayout $confirmed = null): ManifestImport
    {
        if ($same = $this->sameAsCurrent($office, $contents)) {
            return $same;
        }

        $this->assertReady($office, $contents, $replaceManualWork, $confirmed);

        $hash = hash('sha256', $contents);
        $layout = $confirmed ?? $this->layoutFor($office, $contents);
        $file = self::parserFor($office, $layout)->parse($contents);

        if ($file->rows === []) {
            throw new ImportFailed(__('There are no pilgrims in this file.'));
        }

        $rows = $this->clean($office, $file);
        $path = "manifests/{$office->code}/{$hash}";
        $isKnown = Storage::exists($path);
        $isKnown || PrivateFiles::put($path, $contents);
        $started = microtime(true);

        try {
            $import = $this->saveAll($office, $contents, $filename, $hash, $path, $file, $rows, $by, $layout);
        } catch (Throwable $e) {
            // Nothing was saved, so the passports of this file may not stay behind either.
            $isKnown || Storage::delete($path);

            throw $e;
        }

        Log::info('A file was imported.', ['import' => $import->id, 'office' => $office->id, 'rows' => count($rows), 'seconds' => round(microtime(true) - $started, 2)]);

        return $import;
    }

    /** @param list<CleanRow> $rows */
    private function saveAll(Office $office, string $contents, string $filename, string $hash, string $path, ParsedFile $file, array $rows, ?User $by, ?FileLayout $layout): ManifestImport
    {
        return DB::transaction(function () use ($office, $contents, $filename, $hash, $path, $file, $rows, $by, $layout) {
            // One at a time for each office, also for its very first file, when there is no list to lock yet.
            Office::whereKey($office->id)->lockForUpdate()->first();

            if ($current = $office->currentImport()->lockForUpdate()->first()) {
                $this->workflow->assertEditable($current);
                $this->closeRequests($current, $by);
            }

            $office->hasMany(ManifestImport::class)->update(['is_current' => false]);

            if ($layout && ! $layout->exists) {
                $layout->fill(['office_id' => $office->id, 'confirmed_by' => $by?->id, 'created_at' => now()])->save();
                $this->log->record(DecisionAction::ColumnsConfirmed, $by, details: array_map(fn ($field, $title) => ['field' => $field, 'old' => null, 'new' => $title], array_keys($layout->columns), $layout->columns), officeId: $office->id);
            }

            $import = ManifestImport::create([
                'office_id' => $office->id,
                'file_layout_id' => $layout?->id,
                'filename' => $filename,
                'sha256' => $hash,
                'stored_path' => $path,
                'declared_total' => $file->declaredTotal,
                'skipped_lines' => $file->skipped,
            ]);

            $this->save($import, $rows);
            $import->update(['people_summary' => $this->reconciler->run($import), 'second_check' => $this->secondCheck($import, $contents)]);
            $this->log->record(DecisionAction::FileUploaded, $by, null, $import, details: [['field' => 'file', 'old' => null, 'new' => $filename]]);
            $this->notify->tell($this->notify->office($office->id, Role::Supervisor), ':by uploaded a new file.', ['by' => $by->username ?? 'Command line'], route('imports.show', $import, absolute: false), $filename);

            return $import;
        });
    }

    /** The same file is read again when operations has added a group that was unknown the first time. */
    private function sameAsCurrent(Office $office, string $contents): ?ManifestImport
    {
        $current = $office->currentImport()->first();

        return $current?->sha256 === hash('sha256', $contents) && ! ($current->stage->isEditable() && $this->hasNewGroups($current)) ? $current : null;
    }

    /**
     * Everything that can be refused without reading the rows.
     *
     * @throws ImportFailed
     */
    public function assertReady(Office $office, string $contents, bool $replaceManualWork, ?FileLayout $confirmed): void
    {
        if ($this->sameAsCurrent($office, $contents)) {
            return;
        }

        $current = $office->currentImport()->first();

        if ($current) {
            $this->workflow->assertEditable($current);

            if (! $replaceManualWork && $this->hasManualWork($current)) {
                throw new ImportFailed(__('People have corrected, added or taken off records in the current list. A new file replaces that work. Tick the box to confirm.'));
            }
        }

        if ($office->groups()->doesntExist()) {
            throw new ImportFailed(__('Operations has not added the groups of your office yet. Ask them first, because every pilgrim needs a group.'));
        }

        self::parserFor($office, $confirmed ?? $this->layoutFor($office, $contents));
    }

    /**
     * Read the file again with separate code. One difference stops the import, and nothing of it is saved.
     *
     * @return array{records: int, values: int, unproven: int}
     */
    private function secondCheck(ManifestImport $import, string $contents): array
    {
        ['differences' => $differences] = $result = $this->check->run($import, $contents);

        if ($differences) {
            Log::error('The second check stopped an import.', ['office' => $import->office_id, 'file' => $import->stored_path, 'differences' => array_slice($differences, 0, 50)]);
            $places = array_slice(array_values(array_unique(array_column($differences, 'place'))), 0, 5);

            throw new ImportFailed(__('Nothing was saved. The second check of this file found :count differences between the file and what we read: :places. This is a mistake of the system, not of your file. Tell operations.', ['count' => count($differences), 'places' => implode(__(', '), array_map(SourceRef::label(...), $places))]));
        }

        return array_diff_key($result, ['differences' => true]);
    }

    /** The first three offices have their own parser. Every other office is read by its confirmed layout. */
    public static function parserFor(Office $office, ?FileLayout $layout): ManifestParser
    {
        if ($parser = self::PARSERS[$office->code] ?? null) {
            return new $parser;
        }

        return $layout ? new LayoutParser($layout) : throw new ColumnsUnknown(__('Nobody has confirmed the columns of this file yet. Upload it on the site first.'));
    }

    /** The confirmed layout with exactly the titles of this file. Null when nobody confirmed one. */
    private function layoutFor(Office $office, string $contents): ?FileLayout
    {
        return isset(self::PARSERS[$office->code]) ? null : FileLayout::where('office_id', $office->id)->latest('id')->get()
            ->first(fn (FileLayout $layout) => (new LayoutParser($layout))->recognises($contents));
    }

    /** True when somebody waits for a group that operations has added since. */
    private function hasNewGroups(ManifestImport $list): bool
    {
        $unknown = RecordIssue::where('code', IssueCode::UnknownGroup)->whereIn('import_record_id', $list->records()->select('id'))->get()->pluck('params.group');

        return Group::where('office_id', $list->office_id)->whereIn('code', $unknown->filter()->unique())->exists();
    }

    /** True when people already corrected, added or removed records, which a new file would replace. */
    public function hasManualWork(ManifestImport $list): bool
    {
        return $list->records()->where(fn ($query) => $query->whereNotNull('removed_reason')->orWhere('is_added', true)->orWhere('passport_confirmed', true)->orWhereHas('changes', fn ($q) => $q->where('kind', RecordChange::MANUAL)))->exists()
            || $list->changeRequests()->aboutTheList()->whereIn('status', ChangeRequest::UNANSWERED)->exists();
    }

    /** A request about a row of the old file can no longer be carried out, so it may not keep waiting for the supervisor. */
    public function closeRequests(ManifestImport $list, ?User $by, string $reason = 'A new file replaced the list this request was about.'): void
    {
        foreach ($list->changeRequests()->aboutTheList()->whereIn('status', ChangeRequest::UNANSWERED)->with('record')->get() as $request) {
            $request->forceFill(['status' => ChangeRequest::DECLINED, 'answered_by' => $by?->id, 'answer_reason' => $reason, 'answered_at' => now()])->save();
            $this->log->record(DecisionAction::ChangeDeclined, $by, $reason, $list, $request->record);
        }
    }

    /**
     * The row as it arrived, with the cleaner for its file.
     *
     * @return array{RowCleaner, ParsedRow}
     */
    public function sourceOf(ImportRecord $record): array
    {
        if ($record->is_added) {
            return [$this->cleanerFor($record->office, new ParsedFile([])), $this->typedRow($record->raw, $record->source_ref)];
        }

        $file = self::parserFor($record->office, $record->import->layout)->parse((string) PrivateFiles::get($record->import->stored_path));

        return [$this->cleanerFor($record->office, $file), $file->rows[$record->position - 1]];
    }

    /**
     * Clean what somebody typed for a new person.
     *
     * @param  array<string, ?string>  $values  under our own names
     */
    public function cleanTyped(Office $office, array $values, bool $isConfirmed = false): CleanRow
    {
        return $this->cleanOne($this->cleanerFor($office, new ParsedFile([])), $this->typedRow($values), $isConfirmed);
    }

    /** @param array<string, ?string> $values */
    private function typedRow(array $values, string $ref = ''): ParsedRow
    {
        $fields = [];
        foreach (['name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'group'] as $field) {
            $fields[$field] = $values[$field] ?? null;
        }

        return new ParsedRow($ref, $values, $fields, [['number' => $values['passport_no'] ?? null, 'expires' => $values['passport_expires'] ?? null]]);
    }

    /** Clean a single row with the same rules as a whole file, for a correction by hand. */
    public function cleanOne(RowCleaner $cleaner, ParsedRow $source, bool $isConfirmed = false): CleanRow
    {
        $row = $cleaner->clean($source);
        $this->passports->apply([$row], $isConfirmed);

        return $row;
    }

    /** @return list<CleanRow> */
    private function clean(Office $office, ParsedFile $file): array
    {
        $rows = array_map($this->cleanerFor($office, $file)->clean(...), $file->rows);
        $this->passports->apply($rows);

        return $rows;
    }

    /** A cleaner that knows the groups of the office and has seen every date in the file. */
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
        $records = $changes = $issues = [];
        // Every row of one insert needs the same columns.
        $empty = array_fill_keys(['passport_no', 'passport_expires', 'name', 'name_ar', 'sex', 'birth_date', 'nationality', 'mobile', 'group_id'], null);

        foreach ($rows as $index => $row) {
            $record = new ImportRecord([
                'manifest_import_id' => $import->id,
                'office_id' => $import->office_id,
                'position' => $index + 1,
                'source_ref' => $row->source->ref,
                'raw' => $row->source->raw,
            ] + $row->values);
            $record->updateTimestamps();
            $records[] = $record->getAttributes() + $empty;
        }

        // In parts, because databases limit how many values one insert can hold.
        foreach (array_chunk($records, 500) as $part) {
            ImportRecord::insert($part);
        }
        $ids = $import->records()->pluck('id', 'position');

        foreach ($rows as $index => $row) {
            foreach ($row->changes as $change) {
                $changes[] = ['import_record_id' => $ids[$index + 1]] + $change;
            }
            foreach ($row->issues as $issue) {
                $issues[] = [
                    'import_record_id' => $ids[$index + 1],
                    'code' => $issue['code']->value,
                    'scope' => RecordIssue::RECORD,
                    'detail' => $issue['detail'],
                    'params' => json_encode($issue['params'], JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        foreach (array_chunk($changes, 500) as $part) {
            RecordChange::insert($part);
        }
        foreach (array_chunk($issues, 500) as $part) {
            RecordIssue::insert($part);
        }
    }
}
