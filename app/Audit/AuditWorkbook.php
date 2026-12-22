<?php

namespace App\Audit;

use App\Enums\FieldOutcome;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Support\SourceRef;
use Illuminate\Support\Collection;

/** The audit log as an Excel file with three sheets: totals, records and values. */
class AuditWorkbook
{
    public function __construct(private readonly RecordAudit $audit) {}

    /** @param Collection<int, ImportRecord> $records */
    public function build(Collection $records): string
    {
        $file = new XlsxFile(app()->getLocale() === 'ar');
        $lines = $records->mapWithKeys(fn (ImportRecord $record) => [$record->id => $this->audit->lines($record)]);

        $this->totals($file, $records);
        $this->records($file, $records, $lines);
        $this->values($file, $records, $lines);

        return $file->contents();
    }

    private function totals(XlsxFile $file, Collection $records): void
    {
        $rows = $records->groupBy('office_id')->map(fn (Collection $own) => $this->totalRow(__($own->first()->office->name), $own))->values()->all();
        $rows[] = $this->totalRow(__('Total'), $records);

        $file->addSheet(__('Summary'), [
            __('Office'), __('Records'), ...array_map(fn ($status) => $status->label(), RecordStatus::cases()), __('Confirmed pilgrims'),
        ], $rows, [30, 12, 14, 18, 20, 12, 14, 18]);
    }

    private function totalRow(string $name, Collection $records): array
    {
        return [
            $name,
            $records->count(),
            ...array_map(fn ($status) => [$records->where('status', $status)->count(), $status->value], RecordStatus::cases()),
            $records->filter(fn ($record) => $record->status->isConfirmed())->count(),
        ];
    }

    /** One row for each person in the files, every value before and after. */
    private function records(XlsxFile $file, Collection $records, Collection $lines): void
    {
        $header = [__('Office'), __('In file'), __('State'), __('Why')];
        foreach (RecordAudit::fields() as $label) {
            array_push($header, $label.' - '.__('Before'), $label.' - '.__('After'));
        }

        $rows = $records->map(function (ImportRecord $record) use ($lines) {
            $row = [$record->office->code, SourceRef::label($record->source_ref), [$record->status->label(), $record->status->value], $this->audit->why($record)];

            foreach ($lines[$record->id] as $line) {
                array_push($row, $line->before, [$line->after, $line->outcome->value]);
            }

            return $row;
        })->all();

        $file->addSheet(__('Before and after'), $header, $rows, [9, 14, 20, 50, ...array_fill(0, count($header) - 4, 20)], frozenColumns: 3);
    }

    /** One row for each value that was changed or has a problem. */
    private function values(XlsxFile $file, Collection $records, Collection $lines): void
    {
        $rows = [];
        foreach ($records as $record) {
            foreach ($lines[$record->id] as $line) {
                if ($line->outcome === FieldOutcome::Unchanged || $line->outcome === FieldOutcome::NotGiven) {
                    continue;
                }

                $rows[] = [
                    $record->office->code, SourceRef::label($record->source_ref), $record->name, [$record->status->label(), $record->status->value],
                    $line->label, $line->before, $line->after, [$line->outcome->label(), $line->outcome->value], implode(__('; '), $line->reasons),
                ];
            }
        }

        $file->addSheet(__('Every change'), [
            __('Office'), __('In file'), __('Name'), __('State'), __('Value'), __('Before'), __('After'), __('What happened'), __('Reason'),
        ], $rows, [9, 14, 26, 20, 22, 26, 26, 18, 60]);
    }
}
