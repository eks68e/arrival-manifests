<?php

namespace App\Console\Commands;

use App\Approval\NotAllowedNow;
use App\Enums\RecordStatus;
use App\Importing\ImportFailed;
use App\Importing\ManifestImporter;
use App\Models\Office;
use Illuminate\Console\Command;

class ImportManifests extends Command
{
    private const SAMPLES = [
        'NHO' => 'data/office-a-manifest.csv',
        'IHS' => 'data/office-b-manifest.csv',
        'APO' => 'data/office-c-export.json',
    ];

    protected $signature = 'manifests:import {office? : NHO, IHS or APO} {file? : Path to the file}';

    protected $description = 'Import one office file, or the three files in data/ when no office is given';

    /** Import the three files the way an upload does, for a first look without logging in. */
    public function handle(ManifestImporter $importer): int
    {
        if ($this->argument('office') && ! $this->argument('file')) {
            $this->error('Give the file too, for example: php artisan manifests:import NHO data/office-a-manifest.csv');

            return self::FAILURE;
        }

        $files = $this->argument('office')
            ? [strtoupper($this->argument('office')) => $this->argument('file')]
            : array_map(base_path(...), self::SAMPLES);
        $table = [];

        foreach ($files as $code => $path) {
            $office = Office::firstWhere('code', $code);

            if (! $office || ! is_file($path)) {
                $this->error($office ? "File not found: {$path}" : "Unknown office: {$code}. Did you run php artisan migrate --seed?");

                return self::FAILURE;
            }

            try {
                $import = $importer->import($office, file_get_contents($path), basename($path));
            } catch (ImportFailed|NotAllowedNow $e) {
                $this->error("{$code}: {$e->getMessage()}");

                return self::FAILURE;
            }

            $this->line("{$code}: ".($import->wasRecentlyCreated ? 'imported' : 'already imported, nothing changed'));
        }

        // Counted at the end: a later file can change an earlier office's records.
        foreach (Office::with('currentImport.records')->whereIn('code', array_keys($files))->orderBy('id')->get() as $office) {
            $records = $office->currentImport->records;
            $table[] = [$office->code, $records->count(), ...array_map(fn ($s) => $records->where('status', $s)->count(), RecordStatus::cases())];
        }

        $this->table(['Office', 'Records', ...array_map(fn ($s) => $s->label(), RecordStatus::cases())], $table);

        return self::SUCCESS;
    }
}
