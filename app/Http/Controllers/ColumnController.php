<?php

namespace App\Http\Controllers;

use App\Importing\ImportFailed;
use App\Importing\LayoutGuesser;
use App\Importing\UploadQueue;
use App\Models\FileLayout;
use App\Models\ManifestImport;
use App\Models\Upload;
use App\Models\User;
use App\Support\PrivateFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The first file of a new office: the system proposes what each column holds, and data entry confirms it. */
class ColumnController extends Controller
{
    /** Keep the file until its columns are confirmed. One for each person, so a new one replaces the old. */
    public static function keep(User $user, string $contents, string $filename, bool $replace): void
    {
        PrivateFiles::put(self::path($user), $contents);
        session(['waiting_file' => ['name' => $filename, 'replace' => $replace]]);
    }

    public function show(Request $request, LayoutGuesser $guesser): View|RedirectResponse
    {
        Gate::authorize('upload', ManifestImport::class);

        if (($contents = $this->waiting($request)) === null) {
            return redirect()->route('imports.index');
        }

        try {
            $guess = $guesser->guess($contents, $request->user()->office->groups()->pluck('code')->all());
        } catch (ImportFailed $e) {
            // Without a table there is nothing to confirm. Keeping the file would show this error at every visit.
            $this->forget($request);

            return redirect()->route('imports.index')->withErrors(['file' => $e->getMessage()]);
        }

        return view('imports.columns', [
            'guess' => $guess,
            'filename' => $request->session()->get('waiting_file.name'),
            'labels' => FileLayout::labels(),
        ]);
    }

    public function store(Request $request, LayoutGuesser $guesser, UploadQueue $uploads): RedirectResponse
    {
        Gate::authorize('upload', ManifestImport::class);

        if (($contents = $this->waiting($request)) === null) {
            return redirect()->route('imports.index')->withErrors(['file' => __('Choose the file again.')]);
        }

        try {
            $guess = $guesser->guess($contents, []);
        } catch (ImportFailed $e) {
            $this->forget($request);

            return redirect()->route('imports.index')->withErrors(['file' => $e->getMessage()]);
        }

        $titles = ['string', Rule::in($guess->titles)];
        $rules = array_fill_keys(array_map(fn ($field) => "columns.{$field}", FileLayout::REQUIRED), ['required', ...$titles])
            + array_fill_keys(array_map(fn ($field) => "columns.{$field}", FileLayout::OPTIONAL), ['nullable', ...$titles]);
        $names = [];
        foreach (FileLayout::labels() as $field => $label) {
            $names["columns.{$field}"] = $label;
        }
        $columns = array_filter($request->validate($rules, [], $names)['columns'], fn ($title) => $title !== null);

        if (count(array_unique($columns)) !== count($columns)) {
            return back()->withInput()->withErrors(['columns' => __('One column was chosen for two values. Each value needs its own column.')]);
        }

        $file = $request->session()->get('waiting_file');
        $layout = new FileLayout(['titles' => $guess->titles, 'columns' => $columns, 'delimiter' => $guess->delimiter]);

        try {
            $import = $uploads->receive($request->user(), $contents, $file['name'], $file['replace'], $layout);
        } catch (ImportFailed $e) {
            return back()->withInput()->withErrors(['file' => $e->getMessage()]);
        }

        $this->forget($request);

        if ($import instanceof Upload) {
            return redirect()->route('uploads.show', $import);
        }

        return redirect()->route('imports.show', $import)->with('message', __('The file was imported. The next file with the same columns is read without asking.'));
    }

    private function forget(Request $request): void
    {
        Storage::delete(self::path($request->user()));
        $request->session()->forget('waiting_file');
    }

    private function waiting(Request $request): ?string
    {
        return $request->session()->has('waiting_file') ? PrivateFiles::get(self::path($request->user())) : null;
    }

    private static function path(User $user): string
    {
        return "waiting/{$user->id}";
    }
}
