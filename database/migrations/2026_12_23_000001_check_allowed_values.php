<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The last line of defence: the database itself refuses a value the system does not know,
 * even when it comes from a bug or from someone editing the tables by hand.
 */
return new class extends Migration
{
    private const STATUSES = "'accepted', 'fixed', 'waiting', 'refused', 'duplicate', 'removed'";

    /** Table and column => the condition. An empty (null) value passes, as in a normal CHECK. */
    private const RULES = [
        'groups.capacity' => 'capacity > 0',
        'users.role' => "role IN ('data_entry', 'supervisor', 'reviewer', 'administrator')",
        'manifest_imports.stage' => "stage IN ('with_office', 'returned', 'returned_to_supervisor', 'supervisor_review', 'operations_review', 'approved')",
        'import_records.status' => 'status IN ('.self::STATUSES.')',
        'import_records.sex' => "sex IN ('M', 'F')",
        'pilgrims.sex' => "sex IN ('M', 'F')",
        'status_changes.from_status' => 'from_status IN ('.self::STATUSES.')',
        'status_changes.to_status' => 'to_status IN ('.self::STATUSES.')',
        'record_changes.kind' => "kind IN ('format', 'correction', 'manual')",
        'record_issues.scope' => "scope IN ('record', 'list')",
        'change_requests.kind' => "kind IN ('correct', 'remove', 'reopen')",
        'change_requests.status' => "status IN ('with_supervisor', 'open', 'agreed', 'declined')",
    ];

    /** Look at the rows we already have first, then add the rules. */
    public function up(): void
    {
        foreach (self::RULES as $target => $rule) {
            [$table] = explode('.', $target);

            if ($bad = DB::table($table)->whereRaw("NOT ({$rule})")->count()) {
                throw new RuntimeException("{$bad} rows in {$table} break this rule: {$rule}. Correct them first.");
            }
        }

        foreach (self::RULES as $target => $rule) {
            [$table, $column] = explode('.', $target);
            $this->add($table, $column, $rule);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::RULES) as $target) {
            [$table, $column] = explode('.', $target);

            if (DB::getDriverName() === 'sqlite') {
                DB::statement("DROP TRIGGER IF EXISTS {$table}_{$column}_insert");
                DB::statement("DROP TRIGGER IF EXISTS {$table}_{$column}_update");
            } else {
                DB::statement('ALTER TABLE '.DB::getQueryGrammar()->wrapTable($table)." DROP CONSTRAINT {$table}_{$column}_check");
            }
        }
    }

    /**
     * SQLite cannot add a CHECK to a table that exists, so there two triggers do the same.
     * Careful: changing a column later with ->change() rebuilds the table in SQLite and drops its triggers.
     */
    private function add(string $table, string $column, string $rule): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE '.DB::getQueryGrammar()->wrapTable($table)." ADD CONSTRAINT {$table}_{$column}_check CHECK ({$rule})");

            return;
        }

        foreach (['insert' => 'INSERT', 'update' => "UPDATE OF {$column}"] as $name => $event) {
            DB::unprepared("CREATE TRIGGER {$table}_{$column}_{$name} BEFORE {$event} ON \"{$table}\"
                WHEN NOT (NEW.{$rule}) BEGIN SELECT RAISE(ABORT, 'CHECK failed: {$table}.{$column}'); END");
        }
    }
};
