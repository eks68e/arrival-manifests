<?php

namespace App\Http\Controllers;

use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Importing\ImportFailed;
use App\Importing\ManifestImporter;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\Pilgrim;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ImportController extends Controller
{
    public function index(): View
    {
        return view('imports.index', [
            'offices' => Office::with(['currentImport' => fn ($query) => $query->withCount($this->statusCounts())])->orderBy('id')->get(),
            'history' => ManifestImport::with('office')->withCount('records')->latest('id')->limit(20)->get(),
            'statuses' => RecordStatus::cases(),
        ]);
    }

    public function store(Request $request, ManifestImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'office_id' => ['required', 'exists:offices,id'],
            'file' => ['required', 'file', 'max:10240', 'extensions:csv,txt,json'],
        ]);

        try {
            $import = $importer->import(
                Office::findOrFail($data['office_id']),
                $request->file('file')->getContent(),
                $request->file('file')->getClientOriginalName(),
            );
        } catch (ImportFailed $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('imports.show', $import)->with('message', $import->wasRecentlyCreated
            ? __('The file was imported.')
            : __('This exact file is already the current list. Nothing was changed.'));
    }

    public function show(Request $request, ManifestImport $import): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(RecordStatus::class)],
            'issue' => ['nullable', Rule::enum(IssueCode::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $records = $import->records()
            ->with(['group', 'issues', 'changes', 'duplicateOf'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['issue'] ?? null, fn ($query, $code) => $query->where('status', '!=', RecordStatus::Duplicate)->whereHas('issues', fn ($q) => $q->where('code', $code)))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($w) => $w->whereLike('name', "%{$q}%")->orWhereLike('name_ar', "%{$q}%")->orWhereLike('passport_no', "%{$q}%")))
            ->orderBy('position')
            ->paginate(50)
            ->withQueryString();

        return view('imports.show', [
            'import' => $import->load('office')->loadCount(['records', ...$this->statusCounts()]),
            'records' => $records,
            'filters' => $filters,
            'statuses' => RecordStatus::cases(),
            'issues' => $this->issueCounts($import),
            'fixes' => $this->fixCounts($import),
            'groups' => $import->is_current ? $this->groupCounts($import->office) : null,
        ]);
    }

    private function statusCounts(): array
    {
        $counts = [];
        foreach (RecordStatus::cases() as $status) {
            $counts["records as {$status->value}_count"] = fn ($query) => $query->where('status', $status);
        }

        return $counts;
    }

    /** Repeated rows are left out: the row we kept carries the problem. */
    private function issueCounts(ManifestImport $import)
    {
        return RecordIssue::query()
            ->whereIn('import_record_id', $import->records()->where('status', '!=', RecordStatus::Duplicate)->select('id'))
            ->selectRaw('code, count(*) as total')->groupBy('code')->orderByDesc('total')->get();
    }

    private function fixCounts(ManifestImport $import)
    {
        return RecordChange::query()
            ->whereIn('import_record_id', $import->records()->select('id'))
            ->where('kind', RecordChange::CORRECTION)
            ->selectRaw('reason, count(*) as total')->groupBy('reason')->orderByDesc('total')->get();
    }

    private function groupCounts(Office $office)
    {
        $confirmed = Pilgrim::where('is_active', true)->selectRaw('group_id, count(*) as total')->groupBy('group_id')->pluck('total', 'group_id');
        $waiting = ImportRecord::where('status', RecordStatus::Waiting)
            ->whereHas('import', fn ($query) => $query->where('is_current', true))
            ->selectRaw('group_id, count(*) as total')->groupBy('group_id')->pluck('total', 'group_id');

        return $office->groups()->orderBy('code')->get()->each(function ($group) use ($confirmed, $waiting) {
            $group->confirmed = $confirmed[$group->id] ?? 0;
            $group->waiting = $waiting[$group->id] ?? 0;
        });
    }
}
