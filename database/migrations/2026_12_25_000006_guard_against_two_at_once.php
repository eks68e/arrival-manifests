<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the code checks before it writes can still go wrong when two people write at the same moment.
 * These rules hold in that case too. The other indexes are for looking up links, as in add_indexes_for_links_between_tables.
 */
return new class extends Migration
{
    private const LINKS = [
        'users' => ['office_id'],
        'file_layouts' => ['office_id', 'confirmed_by'],
        'decisions' => ['user_id'],
        'record_changes' => ['decision_id'],
        'change_requests' => ['requested_by', 'forwarded_by', 'answered_by'],
        'manifest_imports' => ['assigned_to', 'file_layout_id'],
        'uploads' => ['user_id', 'manifest_import_id'],
        'password_requests' => ['user_id', 'handled_by'],
        'passport_rulings' => ['office_id'],
    ];

    private const UPLOAD_STATES = "'waiting', 'working', 'done', 'failed'";

    public function up(): void
    {
        // An upload that was interrupted long ago is not on its way any more.
        DB::table('uploads')->whereIn('status', ['waiting', 'working'])->where('created_at', '<', now()->subMinutes(15))->update(['status' => 'failed']);

        DB::statement('CREATE UNIQUE INDEX manifest_imports_one_current ON manifest_imports (office_id) WHERE is_current');
        DB::statement("CREATE UNIQUE INDEX uploads_one_on_its_way ON uploads (office_id) WHERE status IN ('waiting', 'working')");

        Schema::table('import_records', function (Blueprint $table) {
            $table->unique(['manifest_import_id', 'position']);
            $table->index(['manifest_import_id', 'status', 'position']);
            $table->dropIndex('import_records_manifest_import_id_link'); // the two above begin with it
        });

        foreach (self::LINKS as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => array_map(fn ($column) => $blueprint->index($column, "{$table}_{$column}_link"), $columns));
        }

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE uploads ADD CONSTRAINT uploads_status_check CHECK (status IN ('.self::UPLOAD_STATES.'))');

            return;
        }

        foreach (['insert' => 'INSERT', 'update' => 'UPDATE OF status'] as $name => $event) {
            DB::unprepared("CREATE TRIGGER uploads_status_{$name} BEFORE {$event} ON \"uploads\"
                WHEN NOT (NEW.status IN (".self::UPLOAD_STATES.")) BEGIN SELECT RAISE(ABORT, 'CHECK failed: uploads.status'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER uploads_status_insert');
            DB::unprepared('DROP TRIGGER uploads_status_update');
        } else {
            DB::statement('ALTER TABLE uploads DROP CONSTRAINT uploads_status_check');
        }

        foreach (self::LINKS as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => array_map(fn ($column) => $blueprint->dropIndex("{$table}_{$column}_link"), $columns));
        }

        Schema::table('import_records', function (Blueprint $table) {
            $table->index('manifest_import_id', 'import_records_manifest_import_id_link');
            $table->dropIndex(['manifest_import_id', 'status', 'position']);
            $table->dropUnique(['manifest_import_id', 'position']);
        });

        DB::statement('DROP INDEX uploads_one_on_its_way');
        DB::statement('DROP INDEX manifest_imports_one_current');
    }
};
