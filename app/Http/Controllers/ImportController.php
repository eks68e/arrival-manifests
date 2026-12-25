<?php

namespace App\Http\Controllers;

use App\Approval\ListWorkflow;
use App\Enums\DecisionAction;
use App\Enums\IssueCode;
use App\Enums\ListStage;
use App\Enums\RecordStatus;
use App\Enums\Role;
use App\Importing\ColumnsUnknown;
use App\Importing\FileRemover;
use App\Importing\ImportFailed;
use App\Importing\ManifestImporter;
use App\Importing\UploadQueue;
use App\Models\Decision;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\RecordChange;
use App\Models\Upload;
use App\Models\User;
use App\Reports\OfficeSummary;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ImportController extends Controller
{
    /** The current list of each office this person may see, and the upload form for data entry. */
    public function index(Request $request, ManifestImporter $importer, FileRemover $remover): View
    {
        $user = $request->user();

        Gate::authorize('viewAny', ManifestImport::class);
        $offices = Office::with(['currentImport' => fn ($query) => $query->withCount($this->statusCounts())])
            ->when($user->office_id, fn ($query, $id) => $query->whereKey($id))->orderBy('id')->get();
        $own = $user->can('upload', ManifestImport::class) ? $offices->first()?->currentImport : null;

        return view('imports.index', [
            'offices' => $offices,
            'uploadBlocked' => $own && ! $own->stage->isEditable() ? $own->stage : null,
            'own' => $own,
            'onItsWay' => $user->can('upload', ManifestImport::class) ? Upload::unfinished()->where('office_id', $user->office_id)->latest('id')->first() : null,
            'previous' => $own ? $remover->previous($own) : null,
            'hasManualWork' => $own && $importer->hasManualWork($own),
            'history' => ManifestImport::visibleTo($user)->with('office')->withCount('records')->latest('id')->limit(20)->get(),
            'statuses' => RecordStatus::cases(),
        ]);
    }

    /** Upload a file. Data entry can only upload for their own office. */
    public function store(Request $request, UploadQueue $uploads): RedirectResponse
    {
        Gate::authorize('upload', ManifestImport::class);
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'extensions:csv,txt,json'],
        ]);

        try {
            // The office is that of the person, never from the form: people upload only for their own office.
            $import = $uploads->receive(
                $request->user(),
                $request->file('file')->getContent(),
                $request->file('file')->getClientOriginalName(),
                $request->boolean('replace'),
            );
        } catch (ColumnsUnknown) {
            $file = $request->file('file');
            ColumnController::keep($request->user(), $file->getContent(), $file->getClientOriginalName(), $request->boolean('replace'));

            return redirect()->route('imports.columns');
        } catch (ImportFailed $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        if ($import instanceof Upload) {
            return redirect()->route('uploads.show', $import);
        }

        return redirect()->route('imports.show', $import)->with('message', $import->wasRecentlyCreated
            ? __('The file was imported.')
            : __('This exact file is already the current list. Nothing was changed.'));
    }

    /** Delete a file that was uploaded by mistake, and if wanted go back to the one before it. */
    public function destroy(Request $request, ManifestImport $import, FileRemover $remover): RedirectResponse
    {
        Gate::authorize('delete', $import);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $previous = $remover->remove($import, $request->user(), $reason, $request->boolean('restore'));

        return redirect()->route('imports.index')->with('message', $previous
            ? __('The file was deleted. The current list is again: :file.', ['file' => $previous->filename])
            : __('The file was deleted. You can upload the right one now.'));
    }

    /** One list: its people, problems, corrections and next step. */
    public function show(Request $request, ManifestImport $import, ListWorkflow $workflow, ManifestImporter $importer, FileRemover $remover): View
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

        $mayDelete = $import->is_current && $import->stage->isEditable() && $request->user()->can('delete', $import);

        return view('imports.show', [
            'mayDelete' => $mayDelete,
            'previous' => $mayDelete ? $remover->previous($import) : null,
            'hasManualWork' => $mayDelete && $importer->hasManualWork($import),
            'import' => $import->load(['office', 'assignee'])->loadCount(['records as arrived_count' => fn ($query) => $query->where('is_added', false), 'records as added_count' => fn ($query) => $query->where('is_added', true), ...$this->statusCounts()]),
            'records' => $records,
            'filters' => $filters,
            'statuses' => RecordStatus::cases(),
            'issues' => OfficeSummary::problemsOf($import),
            'fixes' => $this->fixCounts($import),
            'returns' => $this->returns($import),
            'dataEntry' => User::where('office_id', $import->office_id)->where('role', Role::DataEntry)->where('is_active', true)->get(),
            'openProblems' => $import->openProblems()->count(),
            'officeProblems' => $workflow->officeProblems($import),
            'decisions' => Decision::visibleTo($request->user())->with(['record', 'office'])->where('manifest_import_id', $import->id)->latest('id')->limit(15)->get(),
            'groups' => $import->is_current ? (new OfficeSummary($import->office))->groups : null,
        ]);
    }

    /**
     * Why the list came back, since data entry last handed it over: first operations (also by agreeing to reopen it), then the supervisor.
     *
     * @return Collection<int, Decision>
     */
    private function returns(ManifestImport $import): Collection
    {
        if (! in_array($import->stage, [ListStage::Returned, ListStage::ReturnedToSupervisor], true)) {
            return collect();
        }
        $handedOver = Decision::where('manifest_import_id', $import->id)->where('action', DecisionAction::ListSubmitted)->max('id') ?? 0;

        return Decision::where('manifest_import_id', $import->id)->where('id', '>', $handedOver)
            ->whereIn('action', [DecisionAction::ListReturnedByOperations, DecisionAction::ListReturnedBySupervisor, DecisionAction::ChangeAgreed])
            ->whereNull('import_record_id') // an agreed change to one person did not return the list
            ->orderBy('id')->get();
    }

    /**
     * Counts the records of each state in one query, instead of one query for each state.
     *
     * @return array<string, Closure>
     */
    private function statusCounts(): array
    {
        $counts = [];
        foreach (RecordStatus::cases() as $status) {
            $counts["records as {$status->value}_count"] = fn ($query) => $query->where('status', $status);
        }

        return $counts;
    }

    /**
     * What the system corrected in this file, and how often.
     *
     * @return Collection<int, RecordChange>
     */
    private function fixCounts(ManifestImport $import): Collection
    {
        return RecordChange::query()
            ->whereIn('import_record_id', $import->records()->select('id'))
            ->where('kind', RecordChange::CORRECTION)
            ->selectRaw('reason, count(*) as total')->groupBy('reason')->orderByDesc('total')->get();
    }
}
