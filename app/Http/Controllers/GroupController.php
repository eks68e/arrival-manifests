<?php

namespace App\Http\Controllers;

use App\Importing\GroupList;
use App\Importing\ImportFailed;
use App\Models\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Operations adds the groups and flights of each office. */
class GroupController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manage-groups');

        return view('groups', ['offices' => Office::with(['groups' => fn ($query) => $query->orderBy('code')])->orderBy('number')->get()]);
    }

    /** One group from the form, or many from a file. */
    public function store(Request $request, GroupList $groups): RedirectResponse
    {
        Gate::authorize('manage-groups');
        $data = $request->validate(['file' => ['nullable', 'file', 'max:1024', 'extensions:csv,txt']] + array_fill_keys(GroupList::COLUMNS, ['required_without:file', 'nullable', 'string', 'max:50']));

        try {
            $file = $request->file('file');
            $rows = $file ? $groups->read($file->getContent()) : [__('New group') => ['arrival_makkah_time' => str_replace('T', ' ', (string) $data['arrival_makkah_time'])] + $data];
            $added = $groups->add($rows, $request->user(), $file?->getClientOriginalName());
        } catch (ImportFailed $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        return back()->with('message', $added ? __('Groups added: :count.', ['count' => $added]) : __('All these groups are already there. Nothing was changed.'));
    }
}
