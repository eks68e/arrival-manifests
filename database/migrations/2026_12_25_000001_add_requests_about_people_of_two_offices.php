<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** When two offices list one pilgrim, each can send a request with its proof before operations decides. */
return new class extends Migration
{
    private const OLD = "'correct', 'remove', 'reopen', 'places', 'add'";

    public function up(): void
    {
        // Remembers which passports are open, so that everyone is told once and not at every upload.
        Schema::create('open_disputes', function (Blueprint $table) {
            $table->string('passport_no')->primary();
            $table->timestamp('opened_at');
        });
        Schema::table('change_requests', function (Blueprint $table) {
            $table->string('document_path')->nullable();
            $table->string('document_name')->nullable();
        });
        $this->allow(self::OLD.", 'claim'");
    }

    public function down(): void
    {
        DB::table('change_requests')->where('kind', 'claim')->delete();
        $this->allow(self::OLD);
        Schema::table('change_requests', fn (Blueprint $table) => $table->dropColumn(['document_path', 'document_name']));
        Schema::drop('open_disputes');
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
