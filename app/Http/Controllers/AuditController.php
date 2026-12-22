<?php

namespace App\Http\Controllers;

use App\Audit\AuditWorkbook;
use App\Audit\RecordAudit;
use App\Enums\RecordStatus;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(Request $request, RecordAudit $audit): View
    {
        $filters = $this->filters($request);

        return view('audit.index', [
            'audit' => $audit,
            'records' => $this->records($request, $filters)->paginate(20)->withQueryString(),
            'filters' => $filters,
            'offices' => Office::when($request->user()->office_id, fn ($query, $id) => $query->whereKey($id))->orderBy('id')->get(),
            'statuses' => RecordStatus::cases(),
            'fields' => RecordAudit::fields(),
        ]);
    }

    /** Downloads what the filters show, or everything when there are none. */
    public function export(Request $request, AuditWorkbook $workbook): Response
    {
        return response($workbook->build($this->records($request, $this->filters($request))->get()), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="audit-details.xlsx"',
        ]);
    }

    private function filters(Request $request): array
    {
        Gate::authorize('viewAny', ManifestImport::class);

        return $request->validate([
            'office' => ['nullable', 'exists:offices,code'],
            'status' => ['nullable', Rule::enum(RecordStatus::class)],
            'kind' => ['nullable', Rule::in([RecordChange::CORRECTION, RecordChange::FORMAT, RecordChange::MANUAL])],
            'field' => ['nullable', Rule::in(array_keys(RecordAudit::fields()))],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
    }

    /** Records of the current lists only: replaced files stay on their own pages. */
    private function records(Request $request, array $filters): Builder
    {
        $kind = $filters['kind'] ?? null;
        $field = $filters['field'] ?? null;

        return ImportRecord::visibleTo($request->user())
            ->whereRelation('import', 'is_current', true)
            ->with(['office', 'group', 'changes', 'issues', 'duplicateOf'])
            ->when($filters['office'] ?? null, fn ($query, $code) => $query->whereRelation('office', 'code', $code))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($kind || $field, fn ($query) => $query->whereHas('changes', fn ($changes) => $changes
                ->when($kind, fn ($q) => $q->where('kind', $kind))
                ->when($field, fn ($q) => $q->where('field', $field))))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w->whereLike('name', "%{$q}%")->orWhereLike('name_ar', "%{$q}%")->orWhereLike('passport_no', "%{$q}%")))
            ->orderBy('office_id')->orderBy('position');
    }
}
