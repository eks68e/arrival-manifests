<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The history is only ever added to. The models already refuse a change, but a query or somebody at the tables does not
 * ask them, so the database refuses it too.
 */
return new class extends Migration
{
    private const TABLES = ['decisions', 'status_changes'];

    public function up(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        if (! $isSqlite) {
            DB::unprepared("CREATE FUNCTION refuse_to_change_history() RETURNS trigger LANGUAGE plpgsql AS
                \$\$ BEGIN RAISE EXCEPTION 'The history cannot be changed: %', TG_TABLE_NAME; END \$\$");
        }

        foreach (self::TABLES as $table) {
            foreach (['update', 'delete'] as $event) {
                DB::unprepared("CREATE TRIGGER {$table}_no_{$event} BEFORE {$event} ON {$table} FOR EACH ROW ".($isSqlite
                    ? "BEGIN SELECT RAISE(ABORT, 'The history cannot be changed: {$table}'); END"
                    : 'EXECUTE FUNCTION refuse_to_change_history()'));
            }
        }
    }

    public function down(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';

        foreach (self::TABLES as $table) {
            foreach (['update', 'delete'] as $event) {
                DB::unprepared("DROP TRIGGER {$table}_no_{$event}".($isSqlite ? '' : " ON {$table}"));
            }
        }

        $isSqlite || DB::unprepared('DROP FUNCTION refuse_to_change_history()');
    }
};
