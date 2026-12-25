<?php

namespace App\Http\Controllers;

use App\Jobs\ImportUploadedFile;
use App\Models\Upload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\View\View;

/** How far a large file is. The page asks again by itself and ends at the list, or at the reason why there is none. */
class UploadController extends Controller
{
    /** A worker normally starts within a second or two. */
    private const PATIENCE_SECONDS = 20;

    public function show(Request $request, Upload $upload): View|RedirectResponse
    {
        abort_unless($upload->user_id === $request->user()->id, 404);

        // No worker came, for example because the server may not start programs. Then this request does the work.
        if ($upload->status === Upload::WAITING && $upload->created_at->lt(now()->subSeconds(self::PATIENCE_SECONDS)) && ! $upload->wasInterrupted()) {
            Bus::dispatchNow(new ImportUploadedFile($upload->id));
            $upload->refresh();
        }

        return match (true) {
            $upload->status === Upload::DONE => redirect()->route('imports.show', $upload->manifest_import_id)->with('message', self::message($upload)),
            $upload->status === Upload::FAILED => redirect()->route('imports.index')->withErrors(['file' => $upload->message]),
            $upload->wasInterrupted() => redirect()->route('imports.index')->withErrors(['file' => __('The import of :file was interrupted, and nothing was saved. Upload it again.', ['file' => $upload->filename])]),
            default => view('imports.upload', ['upload' => $upload]),
        };
    }

    private static function message(Upload $upload): string
    {
        return $upload->message === 'same' ? __('This exact file is already the current list. Nothing was changed.') : __('The file was imported.');
    }
}
