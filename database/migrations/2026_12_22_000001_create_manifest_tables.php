<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
        });

        // The operations team's trusted list (groups.csv).
        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained();
            $table->string('code')->unique();
            $table->unsignedInteger('capacity');
            $table->string('flight_no');
            $table->dateTime('arrives_at_makkah'); // Makkah wall-clock time, not UTC
            $table->string('airport');
            $table->timestamps();
        });

        // One row for every file an office sends. The newest is the office's current list.
        Schema::create('manifest_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained();
            $table->string('filename');
            $table->string('sha256', 64);
            $table->string('stored_path');
            $table->boolean('is_current')->default(true);
            $table->unsignedInteger('declared_total')->nullable();
            $table->json('skipped_lines');
            $table->json('people_summary')->nullable();
            $table->timestamps();
            $table->index(['office_id', 'is_current']);
        });

        // One row for every record in a file: what arrived (raw) and what we made of it.
        Schema::create('import_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manifest_import_id')->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->constrained();
            $table->unsignedInteger('position');
            $table->string('source_ref');
            $table->json('raw');
            $table->string('status')->nullable()->index();
            $table->string('passport_no')->nullable()->index();
            $table->string('name')->nullable();
            $table->string('name_ar')->nullable();
            $table->string('sex', 1)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('nationality', 3)->nullable();
            $table->string('mobile')->nullable();
            $table->date('passport_expires')->nullable();
            $table->foreignId('group_id')->nullable()->constrained();
            $table->foreignId('duplicate_of_id')->nullable()->constrained('import_records')->nullOnDelete();
            $table->timestamps();
        });

        // Every value the system changed: the old value, the new value and why.
        Schema::create('record_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_record_id')->constrained()->cascadeOnDelete();
            $table->string('field');
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->string('kind'); // format or correction
            $table->string('reason');
        });

        // Every reason a record is waiting or refused.
        Schema::create('record_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_record_id')->constrained()->cascadeOnDelete();
            $table->string('code')->index();
            $table->string('scope'); // record: found in the row itself, list: found by comparing rows
            $table->text('detail');
        });

        // A record's state can change when another file arrives, so keep the history.
        Schema::create('status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manifest_import_id')->constrained(); // the import that caused it
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->timestamp('created_at');
        });

        // Confirmed people only. The unique passport is the last guard against duplicates.
        Schema::create('pilgrims', function (Blueprint $table) {
            $table->id();
            $table->string('passport_no')->unique();
            $table->foreignId('office_id')->constrained();
            $table->foreignId('group_id')->constrained();
            $table->foreignId('import_record_id')->constrained();
            $table->string('name');
            $table->string('name_ar')->nullable();
            $table->string('sex', 1);
            $table->date('birth_date');
            $table->string('nationality', 3);
            $table->string('mobile')->nullable();
            $table->date('passport_expires');
            $table->boolean('is_active')->default(true); // false: no longer confirmed, never deleted
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['pilgrims', 'status_changes', 'record_issues', 'record_changes', 'import_records', 'manifest_imports', 'groups', 'offices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
