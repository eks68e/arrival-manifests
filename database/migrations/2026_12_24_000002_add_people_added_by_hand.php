<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A person can be added by hand. Such a record has no row in the office's file, so it says so itself. */
return new class extends Migration
{
    private const OLD = "'correct', 'remove', 'reopen', 'places'";

    public function up(): void
    {
        Schema::table('import_records', fn (Blueprint $table) => $table->boolean('is_added')->default(false));
        $this->allow(self::OLD.", 'add'");
    }

    public function down(): void
    {
        if (DB::table('import_records')->where('is_added', true)->exists()) {
            throw new RuntimeException('People were added by hand. Without this column nobody could tell them from the rows of a file.');
        }

        DB::table('change_requests')->where('kind', 'add')->delete();
        $this->allow(self::OLD);
        Schema::table('import_records', fn (Blueprint $table) => $table->dropColumn('is_added'));
    }

    /** Replace the rule for change_requests.kind, as in add_requests_for_more_places. */
    private function allow(string $kinds): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $table = DB::getQueryGrammar()->wrapTable('change_requests');
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT change_requests_kind_check");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT change_requests_kind_check CHECK (kind IN ({$kinds}))");

            return;
        }

        foreach (['insert' => 'INSERT', 'update' => 'UPDATE OF kind'] as $name => $event) {
            DB::unprepared("DROP TRIGGER IF EXISTS change_requests_kind_{$name}");
            DB::unprepared("CREATE TRIGGER change_requests_kind_{$name} BEFORE {$event} ON \"change_requests\"
                WHEN NOT (NEW.kind IN ({$kinds})) BEGIN SELECT RAISE(ABORT, 'CHECK failed: change_requests.kind'); END");
        }
    }
};
