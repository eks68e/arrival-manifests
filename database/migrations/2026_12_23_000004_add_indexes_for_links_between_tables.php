<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SQLite does not index a foreign key by itself, so each lookup read the whole table.
 * Reading a list then became slower much faster than the list grew.
 */
return new class extends Migration
{
    private const LINKS = [
        'groups' => ['office_id'],
        'import_records' => ['manifest_import_id', 'office_id', 'group_id', 'duplicate_of_id'],
        'record_changes' => ['import_record_id'],
        'record_issues' => ['import_record_id'],
        'status_changes' => ['import_record_id', 'manifest_import_id'],
        'pilgrims' => ['import_record_id', 'office_id', 'group_id'],
        'decisions' => ['import_record_id', 'manifest_import_id', 'office_id'],
        'change_requests' => ['import_record_id', 'manifest_import_id', 'office_id'],
    ];

    public function up(): void
    {
        foreach (self::LINKS as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => array_map(fn ($column) => $blueprint->index($column, "{$table}_{$column}_link"), $columns));
        }
    }

    public function down(): void
    {
        foreach (self::LINKS as $table => $columns) {
            Schema::table($table, fn (Blueprint $blueprint) => array_map(fn ($column) => $blueprint->dropIndex("{$table}_{$column}_link"), $columns));
        }
    }
};
