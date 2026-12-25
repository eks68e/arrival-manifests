<?php

namespace App\Http\Controllers;

use App\Jobs\ImportUploadedFile;
use App\Models\Upload;
use Illuminate\Http\JsonResponse;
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

        return match (true) {
            $upload->status === Upload::DONE => redirect()->route('imports.show', $upload->manifest_import_id)->with('message', self::message($upload)),
            $upload->status === Upload::FAILED => redirect()->route('imports.index')->withErrors(['file' => $upload->message]),
            $upload->wasInterrupted() => redirect()->route('imports.index')->withErrors(['file' => __('The import of :file was interrupted, and nothing was saved. Upload it again.', ['file' => $upload->filename])]),
            default => view('imports.upload', ['upload' => $upload, 'isLate' => $upload->status === Upload::WAITING && $upload->created_at->lt(now()->subSeconds(self::PATIENCE_SECONDS))]),
        };
    }

    /** How far it is, for the page that waits. */
    public function status(Request $request, Upload $upload): JsonResponse
    {
        abort_unless($upload->user_id === $request->user()->id, 404);

        return response()->json(['status' => $upload->wasInterrupted() ? Upload::FAILED : $upload->status]);
    }

    /** No worker came, for example because the server may not start programs. Then the person can have it done in this request. */
    public function importNow(Request $request, Upload $upload): RedirectResponse
    {
        abort_unless($upload->user_id === $request->user()->id, 404);
        Bus::dispatchNow(new ImportUploadedFile($upload->id)); // does nothing when a worker has started in the meantime

        return redirect()->route('uploads.show', $upload);
    }

    private static function message(Upload $upload): string
    {
        return $upload->message === 'same' ? __('This exact file is already the current list. Nothing was changed.') : __('The file was imported.');
    }
}
