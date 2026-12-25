<?php

namespace App\Jobs;

use App\Approval\NotAllowedNow;
use App\Approval\Notifier;
use App\Importing\ImportFailed;
use App\Importing\ManifestImporter;
use App\Models\FileLayout;
use App\Models\Upload;
use App\Support\PrivateFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Imports one large file outside the request. The rules are those of ManifestImporter, the same as for a small file. */
class ImportUploadedFile implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $uploadId) {}

    public function handle(ManifestImporter $importer, Notifier $notify): void
    {
        // Whoever changes "waiting" to "working" does the work, so one file is never imported twice.
        if (Upload::whereKey($this->uploadId)->where('status', Upload::WAITING)->update(['status' => Upload::WORKING, 'started_at' => now()]) === 0) {
            return;
        }

        $upload = Upload::with(['office', 'user'])->findOrFail($this->uploadId);
        $before = App::getLocale();
        App::setLocale($upload->locale); // the message is written once, for the person who sent the file

        try {
            $import = $importer->import($upload->office, (string) PrivateFiles::get($upload->stored_path), $upload->filename, $upload->user, $upload->replaces_work, $upload->layout ? new FileLayout($upload->layout) : null);
            $upload->forceFill(['status' => Upload::DONE, 'manifest_import_id' => $import->id, 'message' => $import->wasRecentlyCreated ? null : 'same'])->save();
            $notify->tell(collect([$upload->user]), 'The file :file was imported.', ['file' => $upload->filename], route('imports.show', $import, absolute: false));
        } catch (Throwable $e) {
            $isExpected = $e instanceof ImportFailed || $e instanceof NotAllowedNow;
            $isExpected || report($e);
            $this->tellItFailed($upload, $notify, $isExpected ? $e->getMessage() : self::brokenMessage());
        } finally {
            App::setLocale($before);
            Storage::delete($upload->stored_path);
        }
    }

    /** The worker was stopped, for example because the file took too long. */
    public function failed(?Throwable $e): void
    {
        $upload = Upload::with('user')->whereIn('status', [Upload::WAITING, Upload::WORKING])->find($this->uploadId);

        if ($upload) {
            App::setLocale($upload->locale);
            $this->tellItFailed($upload, app(Notifier::class), self::brokenMessage());
            Storage::delete($upload->stored_path);
        }
    }

    private function tellItFailed(Upload $upload, Notifier $notify, string $message): void
    {
        $upload->forceFill(['status' => Upload::FAILED, 'message' => $message])->save();
        $notify->tell(collect([$upload->user]), 'The file :file was not imported.', ['file' => $upload->filename], route('imports.index', absolute: false), $message);
    }

    private static function brokenMessage(): string
    {
        return __('Something went wrong in the system, and nothing was saved. Upload the file again. If it happens again, tell operations.');
    }
}
