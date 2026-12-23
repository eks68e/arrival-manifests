<?php

namespace App\Audit;

use App\Enums\FieldOutcome;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Support\SourceRef;
use Illuminate\Support\Collection;

/** The audit log as an Excel file that opens on the details, followed by the full comparison, the open problems and the totals. */
class AuditWorkbook
{
    public function __construct(private readonly RecordAudit $audit) {}

    /** @param Collection<int, ImportRecord> $records */
    public function build(Collection $records): string
    {
        $file = new XlsxFile(app()->getLocale() === 'ar');
        $lines = $records->mapWithKeys(fn (ImportRecord $record) => [$record->id => $this->audit->lines($record)]);

        $this->details($file, $records, $lines);
        $this->beforeAndAfter($file, $records, $lines);
        $this->problems($file, $records);
        $this->totals($file, $records);

        return $file->contents();
    }

    /**
     * How many records of each office ended in each state.
     *
     * @param  Collection<int, ImportRecord>  $records
     */
    private function totals(XlsxFile $file, Collection $records): void
    {
        $rows = $records->groupBy('office_id')->map(fn (Collection $own) => $this->totalRow(__($own->first()->office->name), $own))->values()->all();
        $rows[] = $this->totalRow(__('Total'), $records);

        $file->addSheet(__('Summary'), [
            __('Office'), __('Records'), ...array_map(fn ($status) => $status->label(), RecordStatus::cases()), __('Confirmed pilgrims'),
        ], $rows, [30, 12, 14, 18, 20, 12, 14, 18, 18]);
    }

    /**
     * One line of the summary.
     *
     * @param  Collection<int, ImportRecord>  $records
     * @return list<string|int|array{int, string}>
     */
    private function totalRow(string $name, Collection $records): array
    {
        return [
            $name,
            $records->count(),
            ...array_map(fn ($status) => [$records->where('status', $status)->count(), $status->value], RecordStatus::cases()),
            $records->filter(fn ($record) => $record->status->isConfirmed())->count(),
        ];
    }

    /**
     * For each record: one row with its state and why, then one row for each value that changed or has a problem.
     *
     * @param  Collection<int, ImportRecord>  $records
     * @param  Collection<int, array<string, AuditLine>>  $lines
     */
    private function details(XlsxFile $file, Collection $records, Collection $lines): void
    {
        $rows = [];
        foreach ($records as $record) {
            $state = [$record->status->label(), $record->status->value];
            $person = [__($record->office->name), SourceRef::label($record->source_ref), $record->name, $record->passport_no, $state];
            $rows[] = [...$person, __('Final state'), null, null, $state, $this->audit->why($record)];

            foreach ($lines[$record->id] as $line) {
                if ($line->outcome !== FieldOutcome::Unchanged && $line->outcome !== FieldOutcome::NotGiven) {
                    $rows[] = [...$person, $line->label, $line->before, $line->after, [$line->outcome->label(), $line->outcome->value], implode(__('; '), $line->reasons)];
                }
            }
        }

        $file->addSheet(__('Details'), [
            __('Office'), __('In file'), __('Name'), __('Passport'), __('State'), __('Value'), __('Before'), __('After'), __('What happened'), __('Reason in detail'),
        ], $rows, [24, 13, 24, 13, 20, 22, 26, 22, 20, 70], frozenColumns: 3);
    }

    /**
     * One row for each record, every value before and after.
     *
     * @param  Collection<int, ImportRecord>  $records
     * @param  Collection<int, array<string, AuditLine>>  $lines
     */
    private function beforeAndAfter(XlsxFile $file, Collection $records, Collection $lines): void
    {
        $header = [__('Office'), __('In file'), __('Name'), __('State'), __('Why')];
        foreach (RecordAudit::fields() as $label) {
            array_push($header, $label.' - '.__('Before'), $label.' - '.__('After'));
        }

        $rows = $records->map(function (ImportRecord $record) use ($lines) {
            $row = [__($record->office->name), SourceRef::label($record->source_ref), $record->name, [$record->status->label(), $record->status->value], $this->audit->why($record)];

            foreach ($lines[$record->id] as $line) {
                array_push($row, $line->before, [$line->after, $line->outcome->value]);
            }

            return $row;
        })->all();

        $file->addSheet(__('Before and after'), $header, $rows, [24, 13, 24, 20, 60, ...array_fill(0, count($header) - 5, 22)], frozenColumns: 3);
    }

    /**
     * What still has to be settled, and by whom.
     *
     * @param  Collection<int, ImportRecord>  $records
     */
    private function problems(XlsxFile $file, Collection $records): void
    {
        $rows = [];
        foreach ($records->whereIn('status', [RecordStatus::Waiting, RecordStatus::Refused]) as $record) {
            foreach ($record->issues as $issue) {
                $rows[] = [
                    __($record->office->name), SourceRef::label($record->source_ref), $record->name, $record->passport_no,
                    [$record->status->label(), $record->status->value], $issue->code->label(), $issue->message(), $issue->code->whoSettles(),
                ];
            }
        }

        $file->addSheet(__('Waiting and refused'), [
            __('Office'), __('In file'), __('Name'), __('Passport'), __('State'), __('Problem'), __('Reason in detail'), __('Who settles it'),
        ], $rows, [24, 13, 24, 13, 20, 36, 70, 34], frozenColumns: 3);
    }
}
