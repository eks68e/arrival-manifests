<?php

namespace App\Reports;

use App\Audit\RecordAudit;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use App\Models\StatusChange;
use App\Support\Phrase;
use App\Support\SourceRef;
use Illuminate\Support\Collection;

/**
 * What happened to one office's current file: what was changed and how, what waits, what was refused and why.
 * The rows are named as in the file the office sent, so it can find and correct them.
 */
class QualityReport
{
    public readonly ?ManifestImport $list;

    /** @var array<string, int> records by state just after the upload */
    public readonly array $onArrival;

    /** @var array<string, int> records by state now */
    public readonly array $now;

    public function __construct(public readonly Office $office)
    {
        $this->list = $office->currentImport;
        $own = $this->list ? $this->list->records()->select('id') : ImportRecord::whereRaw('1 = 0')->select('id');

        // The first state of a record is the one without an earlier state.
        $arrived = (clone $own)->where('is_added', false);
        $this->onArrival = $this->byState(StatusChange::whereIn('import_record_id', $arrived)->whereNull('from_status')->toBase()
            ->selectRaw('to_status, count(*) as total')->groupBy('to_status')->pluck('total', 'to_status'));
        $this->now = $this->byState(ImportRecord::whereIn('id', $own)->toBase()
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'));
    }

    /**
     * Every kind of change with one example and its rows. Corrections come first, then people's work, then mere format.
     *
     * @return Collection<int, array{kind: string, field: string, reason: string, old: ?string, new: ?string, rows: list<string>}>
     */
    public function changes(): Collection
    {
        if (! $this->list) {
            return collect();
        }
        $order = [RecordChange::CORRECTION, RecordChange::MANUAL, RecordChange::FORMAT];
        $fields = array_keys(RecordAudit::fields());

        return RecordChange::query()->toBase()
            ->join('import_records', 'import_records.id', '=', 'record_changes.import_record_id')
            ->where('manifest_import_id', $this->list->id)
            ->orderBy('position')->orderBy('record_changes.id')
            ->get(['kind', 'field', 'reason', 'old_value', 'new_value', 'source_ref'])
            ->groupBy(fn (object $change) => "{$change->kind}|{$change->field}|{$change->reason}")
            ->map(fn (Collection $same) => [
                'kind' => (string) $same->first()->kind,
                'field' => (string) $same->first()->field,
                'reason' => Phrase::show($same->first()->reason),
                'old' => self::text($same->first()->old_value),
                'new' => self::text($same->first()->new_value),
                'rows' => array_values($same->map(fn (object $change): string => (string) $change->source_ref)->all()),
            ])
            ->sortBy(fn (array $change) => [array_search($change['kind'], $order, true), array_search($change['field'], $fields, true)])
            ->values();
    }

    /**
     * Why the records with this state are not accepted. One record can have several problems, so it can appear more than once.
     *
     * @return Collection<int, array{label: string, settles: string, message: string, records: Collection<int, ImportRecord>}>
     */
    public function problems(RecordStatus $status): Collection
    {
        $found = $records = [];
        foreach ($this->records($status) as $record) {
            foreach ($record->issues as $issue) {
                $key = "{$issue->code->value}|{$issue->message()}";
                $found[$key] = ['label' => $issue->code->label(), 'settles' => $issue->code->whoSettles(), 'message' => $issue->message()];
                $records[$key][$record->id] = $record;
            }
        }

        return collect($found)->map(fn (array $problem, string $key) => $problem + ['records' => collect($records[$key])])->sortBy('label')->values();
    }

    /**
     * Confirmed people whose passport ends soon after arrival. They travel, but the office should know.
     *
     * @return Collection<int, ImportRecord>
     */
    public function warnings(): Collection
    {
        return $this->records(RecordStatus::Accepted)->concat($this->records(RecordStatus::Fixed))
            ->filter(fn (ImportRecord $record) => $record->passportWarning() !== null)->sortBy('position')->values();
    }

    /** @return Collection<int, ImportRecord> in the order of the file */
    public function records(RecordStatus $status): Collection
    {
        return $this->list ? $this->list->records()->where('status', $status)->with(['issues', 'duplicateOf', 'group'])->orderBy('position')->get()->toBase() : collect();
    }

    /**
     * The whole report as one table, for the downloads. Every row number is written out.
     *
     * @return list<list<string|int>>
     */
    public function table(): array
    {
        $rows = [];
        $add = function (string $section, string $what, string $detail, string $example, int $count, iterable $refs) use (&$rows) {
            $rows[] = [$this->office->code, __($this->office->name), $section, $what, $detail, $example, $count, self::rows($refs)];
        };

        foreach (RecordStatus::cases() as $status) {
            $add(__('When the file arrived'), $status->label(), '', '', $this->onArrival[$status->value], []);
        }
        foreach (RecordStatus::cases() as $status) {
            $add(__('Now'), $status->label(), '', '', $this->now[$status->value], []);
        }
        foreach ($this->changes() as $change) {
            $add(self::kinds()[$change['kind']], RecordAudit::fields()[$change['field']], $change['reason'], ($change['old'] ?? '-').' > '.($change['new'] ?? '-'), count($change['rows']), $change['rows']);
        }
        foreach ([RecordStatus::Waiting, RecordStatus::Refused] as $status) {
            foreach ($this->problems($status) as $problem) {
                $add($status->label(), $problem['label'], $problem['message'], '', $problem['records']->count(), $problem['records']->pluck('source_ref'));
            }
        }
        foreach ($this->warnings() as $record) {
            $add(__('Warning'), __('Passport expires soon after arrival'), (string) $record->passportWarning(), '', 1, [$record->source_ref]);
        }
        foreach ($this->records(RecordStatus::Duplicate) as $record) {
            $add(RecordStatus::Duplicate->label(), __('Same person as :row', ['row' => SourceRef::label($record->duplicateOf->source_ref ?? '-')]), '', '', 1, [$record->source_ref]);
        }
        foreach ($this->records(RecordStatus::Removed) as $record) {
            $add(RecordStatus::Removed->label(), (string) $record->removed_reason, '', '', 1, [$record->source_ref]);
        }
        foreach ($this->list->skipped_lines ?? [] as $line) {
            $add(__('Lines that are not people'), __($line['reason'], $line['params'] ?? []), '', '', 1, ["Line {$line['line']}"]);
        }

        return $rows;
    }

    /** @return list<string> the column titles of table() */
    public static function header(): array
    {
        return [__('Office code'), __('Office'), __('Part of the report'), __('What'), __('Explanation'), __('Example (before > after)'), __('How many'), __('Rows in the file')];
    }

    /** @return array<string, string> who or what made a change */
    public static function kinds(): array
    {
        return [
            RecordChange::CORRECTION => __('Corrected by the system'),
            RecordChange::MANUAL => __('Corrected by a person'),
            RecordChange::FORMAT => __('Format only'),
        ];
    }

    /**
     * Row names in one short text: "Lines 6, 8, 18". A limit leaves out the rest and says how many.
     *
     * @param  iterable<string>  $refs
     */
    public static function rows(iterable $refs, ?int $limit = null): string
    {
        $refs = collect($refs)->unique()->values(); // a row corrected twice is named once
        $shown = $refs->take($limit ?? $refs->count());
        $areLines = $refs->isNotEmpty() && $refs->every(fn (string $ref) => str_starts_with($ref, 'Line '));
        $text = $areLines
            ? __('Lines :numbers', ['numbers' => $shown->map(fn (string $ref) => substr($ref, 5))->join(', ')])
            : $shown->map(SourceRef::label(...))->join(', ');

        return $refs->count() > $shown->count() ? $text.' '.__('and :count more', ['count' => $refs->count() - $shown->count()]) : $text;
    }

    /** Keeps an empty value different from no value. */
    private static function text(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /**
     * Every state, also those with no record.
     *
     * @param  Collection<array-key, mixed>  $counted
     * @return array<string, int>
     */
    private function byState(Collection $counted): array
    {
        return collect(RecordStatus::cases())->mapWithKeys(fn (RecordStatus $status) => [$status->value => (int) ($counted[$status->value] ?? 0)])->all();
    }
}
