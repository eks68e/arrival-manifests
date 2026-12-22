<?php

namespace App\Http\Controllers;

use App\Approval\ListWorkflow;
use App\Enums\IssueCode;
use App\Enums\RecordStatus;
use App\Enums\Role;
use App\Importing\ImportFailed;
use App\Importing\ManifestImporter;
use App\Models\Decision;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\Pilgrim;
use App\Models\RecordChange;
use App\Models\RecordIssue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ImportController extends Controller
{
    public function index(Request $request, ManifestImporter $importer): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasRole(Role::Administrator)) {
            return redirect()->route('users.index');
        }

        Gate::authorize('viewAny', ManifestImport::class);
        $offices = Office::with(['currentImport' => fn ($query) => $query->withCount($this->statusCounts())])
            ->when($user->office_id, fn ($query, $id) => $query->whereKey($id))->orderBy('id')->get();
        $own = $user->can('upload', ManifestImport::class) ? $offices->first()?->currentImport : null;

        return view('imports.index', [
            'offices' => $offices,
            'uploadBlocked' => $own && ! $own->stage->isEditable() ? $own->stage : null,
            'hasManualWork' => $own && $importer->hasManualWork($own),
            'history' => ManifestImport::visibleTo($user)->with('office')->withCount('records')->latest('id')->limit(20)->get(),
            'statuses' => RecordStatus::cases(),
        ]);
    }

    public function store(Request $request, ManifestImporter $importer): RedirectResponse
    {
        Gate::authorize('upload', ManifestImport::class);
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:csv,txt,json'],
        ]);

        try {
            $import = $importer->import(
                $request->user()->office, // never from the form: people upload only for their own office
                $request->file('file')->getContent(),
                $request->file('file')->getClientOriginalName(),
                $request->user(),
                $request->boolean('replace'),
            );
        } catch (ImportFailed $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('imports.show', $import)->with('message', $import->wasRecentlyCreated
            ? __('The file was imported.')
            : __('This exact file is already the current list. Nothing was changed.'));
    }

    public function show(Request $request, ManifestImport $import, ListWorkflow $workflow): View
    {
        Gate::authorize('view', $import);
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(RecordStatus::class)],
            'issue' => ['nullable', Rule::enum(IssueCode::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $records = $import->records()
            ->with(['group', 'issues', 'changes', 'duplicateOf'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['issue'] ?? null, fn ($query, $code) => $query->whereIn('status', [RecordStatus::Waiting, RecordStatus::Refused])->whereHas('issues', fn ($q) => $q->where('code', $code)))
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
            'openProblems' => $import->openProblems()->count(),
            'officeProblems' => $workflow->officeProblems($import),
            'decisions' => Decision::visibleTo($request->user())->with(['record', 'office'])->where('manifest_import_id', $import->id)->latest('id')->limit(15)->get(),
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

    /** Repeated and removed rows are left out: they need nothing more. */
    private function issueCounts(ManifestImport $import)
    {
        return RecordIssue::query()
            ->whereIn('import_record_id', $import->records()->whereIn('status', [RecordStatus::Waiting, RecordStatus::Refused])->select('id'))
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
