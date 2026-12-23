<?php

namespace Database\Seeders;

use App\Approval\UserAccounts;
use App\Enums\Role;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Seeder;

/** One login for each role, for trying the site. Never created in production. */
class DemoUserSeeder extends Seeder
{
    public const PASSWORD = 'manifest-demo-2027';

    /** The name used for the staff of each center. */
    private const NAMES = ['NHO' => 'Eyad', 'IHS' => 'Elyas', 'APO' => 'Omar'];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $this->add('admin@example.test', 'Demo', Role::Administrator);
        $this->add('operations@example.test', 'Demo', Role::Reviewer);

        foreach (Office::orderBy('id')->get() as $office) {
            $code = strtolower($office->code);
            $name = self::NAMES[$office->code] ?? 'Demo';
            $this->add("{$code}-entry@example.test", $name, Role::DataEntry, $office);
            $this->add("{$code}-supervisor@example.test", $name, Role::Supervisor, $office);
        }
    }

    /** An older demo account keeps its password and only gets its new name, unless someone already uses it. */
    private function add(string $email, string $name, Role $role, ?Office $office = null): void
    {
        $user = User::firstWhere('email', $email) ?? (new User)->forceFill(['email' => $email, 'role' => $role, 'office_id' => $office?->id, 'password' => self::PASSWORD]);
        $username = UserAccounts::username($role, strtolower($name), $office);

        if (($user->exists && ! str_contains($user->name, ' ')) || User::where('username', $username)->whereKeyNot($user->id)->exists()) {
            return;
        }

        $user->fill(['name' => $name, 'username' => $username])->save();
    }
}
