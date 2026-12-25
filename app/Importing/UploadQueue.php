<?php

namespace App\Importing;

use App\Jobs\ImportUploadedFile;
use App\Models\FileLayout;
use App\Models\ManifestImport;
use App\Models\Upload;
use App\Models\User;
use App\Support\PrivateFiles;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Decides how a file comes in: a small one at once, a large one in the background, one at a time for each office.
 */
class UploadQueue
{
    public function __construct(private readonly ManifestImporter $importer) {}

    /**
     * @return ManifestImport|Upload the finished import, or the upload that is still on its way
     *
     * @throws ImportFailed
     */
    public function receive(User $by, string $contents, string $filename, bool $replaceManualWork, ?FileLayout $layout = null): ManifestImport|Upload
    {
        $filename = mb_substr($filename, -150); // a longer name does not fit in every database

        if (Upload::unfinished()->where('office_id', $by->office_id)->exists()) {
            throw $this->busy();
        }

        if (strlen($contents) <= config('queue.import_at_once_bytes')) {
            return $this->importer->import($by->office, $contents, $filename, $by, $replaceManualWork, $layout);
        }

        // What can be answered without reading every row is answered now.
        $this->importer->assertReady($by->office, $contents, $replaceManualWork, $layout);

        $path = 'uploads/'.Str::uuid();
        PrivateFiles::put($path, $contents);
        // An upload that was interrupted is over, so it does not hold up the next one.
        Upload::where('office_id', $by->office_id)->whereIn('status', [Upload::WAITING, Upload::WORKING])->update(['status' => Upload::FAILED]);

        try {
            $upload = Upload::create([
                'office_id' => $by->office_id, 'user_id' => $by->id, 'filename' => $filename, 'stored_path' => $path,
                'replaces_work' => $replaceManualWork, 'layout' => $layout?->only(['titles', 'columns', 'delimiter']), 'locale' => app()->getLocale(),
            ]);
        } catch (UniqueConstraintViolationException) {
            Storage::delete($path); // a colleague sent a file at the same moment

            throw $this->busy();
        }

        ImportUploadedFile::dispatch($upload->id);
        $this->startWorker();

        return $upload;
    }

    private function busy(): ImportFailed
    {
        return new ImportFailed(__('Another file of your office is still being imported. Wait until it is finished.'));
    }

    /**
     * Start a worker that stops when the queue is empty, so nobody has to remember to start one.
     * A server with its own permanent workers sets QUEUE_START_WORKER=false.
     */
    private function startWorker(): void
    {
        if (! config('queue.start_worker') || config('queue.default') === 'sync' || ! ($php = (new PhpExecutableFinder)->find(false))) {
            return;
        }

        $command = escapeshellarg($php).' -d memory_limit=1G '.escapeshellarg(base_path('artisan')).' queue:work --stop-when-empty --tries=1 --timeout=600';
        $started = PHP_OS_FAMILY === 'Windows' ? popen("start \"\" /B {$command} > NUL 2>&1", 'r') : popen("{$command} > /dev/null 2>&1 &", 'r');
        $started && pclose($started);
    }
}
