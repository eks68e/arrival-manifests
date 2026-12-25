<?php

namespace Tests;

use App\Importing\ManifestImporter;
use App\Models\ImportRecord;
use App\Models\ManifestImport;
use App\Models\Office;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected const FILES = ['NHO' => 'office-a-manifest.csv', 'IHS' => 'office-b-manifest.csv', 'APO' => 'office-c-export.json'];

    /** Another person is another browser. Without this the session of the one before would look stolen, see AuthenticateSession. */
    public function actingAs(Authenticatable $user, $guard = null)
    {
        $this->app['session']->forget('password_hash_'.($guard ?? 'web'));

        return parent::actingAs($user, $guard);
    }

    /** One of the seeded demo accounts: 'admin', 'operations', 'nho-entry', 'nho-supervisor' and so on. */
    protected function user(string $name): User
    {
        return User::firstWhere('email', "{$name}@example.test");
    }

    protected function contents(string $office): string
    {
        return file_get_contents(base_path('data/'.self::FILES[$office]));
    }

    protected function import(string $office, ?string $contents = null): ManifestImport
    {
        return app(ManifestImporter::class)->import(Office::firstWhere('code', $office), $contents ?? $this->contents($office), self::FILES[$office]);
    }

    protected function record(string $office, string $ref): ImportRecord
    {
        return ImportRecord::whereRelation('office', 'code', $office)->whereRelation('import', 'is_current', true)->where('source_ref', $ref)->sole();
    }
}
