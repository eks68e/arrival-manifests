<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An office can ask for more places in a group. The request names the group instead of a person. */
return new class extends Migration
{
    private const OLD = "'correct', 'remove', 'reopen'";

    public function up(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            // Without a foreign key: SQLite would rebuild the table for it and drop its triggers.
            $table->unsignedBigInteger('group_id')->nullable()->index();
        });

        $this->allow(self::OLD.", 'places'");
    }

    public function down(): void
    {
        DB::table('change_requests')->where('kind', 'places')->delete();
        $this->allow(self::OLD);
        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropIndex(['group_id']);
            $table->dropColumn('group_id');
        });
    }

    /** Replace the rule from check_allowed_values for this one column. */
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
