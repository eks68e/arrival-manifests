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
use Illuminate\Database\Eloquent\Collection as Offices;
use Illuminate\Support\Collection;

/**
 * What happened to one office's current file: what was changed and how, what waits, what was refused and why.
 * The rows are named as in the file the office sent, so it can find and correct them.
 */
class QualityReport
{
    /** About how many rows are read into the memory at once. */
    private const ROWS_AT_ONCE = 5000;

    public readonly ?ManifestImport $list;

    /** @var Collection<int, ImportRecord>|null all rows of the list in the order of the file, once somebody asks for them */
    private ?Collection $rows = null;

    /** @var Collection<int, \stdClass>|null all changes in the order of the file, once somebody asks for them */
    private ?Collection $changed = null;

    /**
     * @param  array<string, int>  $onArrival  records by state just after the upload
     * @param  array<string, int>  $now  records by state now
     */
    private function __construct(public readonly Office $office, public readonly array $onArrival, public readonly array $now)
    {
        $this->list = $office->currentImport;
    }

    public static function of(Office $office): self
    {
        return self::forOffices(collect([$office]))->sole();
    }

    /**
     * Counts all offices together. The number of queries stays the same, however many offices there are.
     *
     * @param  Collection<int, Office>  $offices
     * @return Collection<int, self>
     */
    public static function forOffices(Collection $offices): Collection
    {
        (new Offices($offices))->loadMissing('currentImport');
        $lists = $offices->map(fn (Office $office) => $office->currentImport?->id)->filter()->values();
        $now = OfficeSummary::statesOf($lists);

        // The first state of a record is the one without an earlier state.
        $arrived = StatusChange::query()->toBase()->join('import_records', 'import_records.id', '=', 'status_changes.import_record_id')
            ->whereIn('import_records.manifest_import_id', $lists)->where('is_added', false)->whereNull('from_status')
            ->selectRaw('import_records.manifest_import_id, to_status, count(*) as total')->groupBy('import_records.manifest_import_id', 'to_status')->get()->groupBy('manifest_import_id');

        return $offices->map(fn (Office $office) => new self(
            $office,
            self::byState($arrived->get($office->currentImport->id ?? 0, collect())->pluck('total', 'to_status')),
            self::byState(collect($now[$office->currentImport->id ?? 0] ?? [])),
        ))->values()->toBase();
    }

    /**
     * The table of every office, for the downloads. The rows are read in portions: small offices together,
     * a large one alone, so neither the queries nor the memory grow with the number of offices.
     *
     * @param  Collection<int, self>  $reports
     * @return list<list<string|int>>
     */
    public static function tables(Collection $reports): array
    {
        $people = 0;
        $portions = $reports->groupBy(function (self $report) use (&$people) {
            $people += array_sum($report->now);

            return intdiv($people, self::ROWS_AT_ONCE);
        });

        $tables = [];
        foreach ($portions as $portion) {
            self::read($portion);
            foreach ($portion as $report) {
                array_push($tables, ...$report->table());
                $report->rows = $report->changed = null; // make room for the next portion
            }
        }

        return $tables;
    }

    /**
     * Reads the rows and changes of these offices together.
     *
     * @param  iterable<self>  $reports
     */
    private static function read(iterable $reports): void
    {
        $lists = collect($reports)->map(fn (self $report) => $report->list?->id)->filter()->values();
        $rows = ImportRecord::whereIn('manifest_import_id', $lists)
            ->select(['id', 'manifest_import_id', 'office_id', 'group_id', 'duplicate_of_id', 'position', 'source_ref', 'status', 'passport_expires', 'removed_reason']) // the original row is long and not needed here
            ->with(['issues', 'duplicateOf:id,source_ref', 'group'])->orderBy('position')->get()->toBase()->groupBy('manifest_import_id');
        $changed = RecordChange::query()->toBase()
            ->join('import_records', 'import_records.id', '=', 'record_changes.import_record_id')
            ->whereIn('manifest_import_id', $lists)
            ->orderBy('position')->orderBy('record_changes.id')
            ->get(['manifest_import_id', 'kind', 'field', 'reason', 'old_value', 'new_value', 'source_ref'])->groupBy('manifest_import_id');

        foreach ($reports as $report) {
            $report->rows = $rows->get($report->list->id ?? 0, collect());
            $report->changed = $changed->get($report->list->id ?? 0, collect());
        }
    }

    /**
     * Every kind of change with one example and its rows. Corrections come first, then people's work, then mere format.
     *
     * @return Collection<int, array{kind: string, field: string, reason: string, old: ?string, new: ?string, rows: list<string>}>
     */
    public function changes(): Collection
    {
        $order = [RecordChange::CORRECTION, RecordChange::MANUAL, RecordChange::FORMAT];
        $fields = array_keys(RecordAudit::fields());

        return $this->changed()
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

    /** @return Collection<int, \stdClass> */
    private function changed(): Collection
    {
        if ($this->changed === null) {
            self::read(collect([$this]));
        }

        return collect($this->changed);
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
        if ($this->rows === null) {
            self::read(collect([$this]));
        }

        return collect($this->rows)->where('status', $status)->values();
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
        foreach (RecordStatus::OPEN as $status) {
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
    private static function byState(Collection $counted): array
    {
        return collect(RecordStatus::cases())->mapWithKeys(fn (RecordStatus $status) => [$status->value => (int) ($counted[$status->value] ?? 0)])->all();
    }
}
