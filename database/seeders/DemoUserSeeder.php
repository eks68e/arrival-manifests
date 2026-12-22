<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Seeder;

/** One login for each role, for trying the site. Never created in production. */
class DemoUserSeeder extends Seeder
{
    public const PASSWORD = 'manifest-demo-2027';

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $this->add('admin@example.test', 'Demo Administrator', Role::Administrator);
        $this->add('operations@example.test', 'Demo Operations', Role::Reviewer);

        foreach (Office::orderBy('id')->get() as $office) {
            $code = strtolower($office->code);
            $this->add("{$code}-entry@example.test", "{$office->code} Data Entry", Role::DataEntry, $office);
            $this->add("{$code}-supervisor@example.test", "{$office->code} Supervisor", Role::Supervisor, $office);
        }
    }

    private function add(string $email, string $name, Role $role, ?Office $office = null): void
    {
        User::firstOrCreate(['email' => $email], ['name' => $name, 'role' => $role, 'office_id' => $office?->id, 'password' => self::PASSWORD]);
    }
}
