<?php

namespace App\Http\Controllers;

use App\Audit\AuditWorkbook;
use App\Audit\RecordAudit;
use App\Audit\XlsxFile;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuditController extends Controller
{
    /** The file is built in memory. This many people fit in 512 MB with room to spare. */
    private const MOST_IN_ONE_FILE = 6000;

    /** Each value before and after, for the records this person may see. */
    public function index(Request $request, RecordAudit $audit): View
    {
        $filters = $this->filters($request);
        $isChosen = array_filter($filters, fn (?string $value, string $name) => $value !== null && $name !== 'office', ARRAY_FILTER_USE_BOTH) !== [];

        return view('audit.index', [
            'audit' => $audit,
            // Until somebody asks for more, only the records that were corrected or wait for a person.
            'records' => $this->records($request, $filters)->unless($isChosen, $this->worthReading(...))->paginate(20)->withQueryString(),
            'isChosen' => $isChosen,
            // Format changes are shown only when the filters ask for them.
            'withFormat' => ($filters['kind'] ?? null) === RecordChange::FORMAT || isset($filters['field']),
            'filters' => $filters,
            'offices' => Office::visibleTo($request->user())->get(),
            'statuses' => RecordStatus::cases(),
            'fields' => RecordAudit::fields(),
        ]);
    }

    /** Downloads what the filters show, or everything when there are none. */
    public function export(Request $request, AuditWorkbook $workbook): Response|RedirectResponse
    {
        $records = $this->records($request, $this->filters($request));

        if ($records->count() > self::MOST_IN_ONE_FILE) {
            return back()->withErrors(['action' => __('One Excel file can hold :count people at most. Choose an office or a state first.', ['count' => number_format(self::MOST_IN_ONE_FILE)])]);
        }

        return response($workbook->build($records->get()), 200, [
            'Content-Type' => XlsxFile::TYPE,
            'Content-Disposition' => 'attachment; filename="audit-details.xlsx"',
        ]);
    }

    /**
     * The page and the download share the same permission and filters.
     *
     * @return array<string, ?string>
     */
    private function filters(Request $request): array
    {
        Gate::authorize('viewAny', ManifestImport::class);

        $filters = $request->validate([
            'office' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', Rule::enum(RecordStatus::class)],
            'kind' => ['nullable', Rule::in([RecordChange::CORRECTION, RecordChange::FORMAT, RecordChange::MANUAL])],
            'field' => ['nullable', Rule::in(array_keys(RecordAudit::fields()))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        // An office that exists and one that does not give the same answer.
        abort_if(isset($filters['office']) && Office::visibleTo($request->user())->where('code', $filters['office'])->doesntExist(), 404);

        return $filters;
    }

    /** @param Builder<ImportRecord> $query */
    private function worthReading(Builder $query): void
    {
        $query->where(fn (Builder $either) => $either
            ->whereIn('status', RecordStatus::OPEN)
            ->orWhereHas('changes', fn ($changes) => $changes->whereIn('kind', [RecordChange::CORRECTION, RecordChange::MANUAL])));
    }

    /**
     * Records of the current lists only: replaced files stay on their own pages.
     *
     * @param  array<string, ?string>  $filters
     * @return Builder<ImportRecord>
     */
    private function records(Request $request, array $filters): Builder
    {
        $kind = $filters['kind'] ?? null;
        $field = $filters['field'] ?? null;

        return ImportRecord::visibleTo($request->user())
            ->whereRelation('import', 'is_current', true)
            ->with(['office', 'import.layout', 'group', 'changes', 'issues', 'duplicateOf'])
            ->when($filters['office'] ?? null, fn ($query, $code) => $query->whereRelation('office', 'code', $code))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($kind || $field, fn ($query) => $query->whereHas('changes', fn ($changes) => $changes
                ->when($kind, fn ($q) => $q->where('kind', $kind))
                ->when($field, fn ($q) => $q->where('field', $field))))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->search($q))
            ->orderBy('office_id')->orderBy('position');
    }
}
