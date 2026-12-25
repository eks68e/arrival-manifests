<?php

namespace App\Console\Commands;

use App\Checking\SecondCheck;
use App\Models\ManifestImport;
use App\Support\PrivateFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CheckManifests extends Command
{
    protected $signature = 'manifests:check';

    protected $description = 'Compare the current list of every office with its file again. Changes nothing';

    /** Also useful after a change to the code: it finds lists that were saved with an earlier mistake. */
    public function handle(SecondCheck $check): int
    {
        $table = $found = [];

        foreach (ManifestImport::with(['office', 'layout'])->where('is_current', true)->orderBy('office_id')->get() as $list) {
            if (! Storage::exists($list->stored_path)) {
                $found[] = "{$list->office->code}: the file is not in the storage folder.";

                continue;
            }

            $result = $check->run($list, (string) PrivateFiles::get($list->stored_path));
            $table[] = [$list->office->code, $result['records'], $result['values'], $result['unproven'], count($result['differences'])];
            array_push($found, ...array_map(fn (array $one) => "{$list->office->code} {$one['place']} {$one['field']}: {$one['problem']}", $result['differences']));
        }

        $this->table(['Office', 'Records in the file', 'Values that are right', 'Cannot be told', 'Differences'], $table);
        array_map($this->error(...), $found);

        return $found ? self::FAILURE : self::SUCCESS;
    }
}
