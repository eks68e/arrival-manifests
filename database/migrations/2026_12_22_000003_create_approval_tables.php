<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->nullable(); // no role means no access
            $table->foreignId('office_id')->nullable()->constrained(); // office roles only
            $table->boolean('is_active')->default(true);
        });

        Schema::table('manifest_imports', fn (Blueprint $table) => $table->string('stage')->default('with_office'));

        // Set when the office takes a person off the list. The row itself is never deleted.
        Schema::table('import_records', fn (Blueprint $table) => $table->string('removed_reason', 500)->nullable());

        // Who, when, what and why. Rows are only ever added.
        Schema::create('decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained(); // null: the command line
            $table->string('user_name');
            $table->string('user_role')->nullable(); // the role at that moment
            $table->string('action')->index();
            $table->foreignId('office_id')->nullable()->constrained(); // null: not shown to any office
            $table->foreignId('manifest_import_id')->nullable()->constrained();
            $table->foreignId('import_record_id')->nullable()->constrained();
            $table->string('reason', 500)->nullable();
            $table->json('details')->nullable(); // list of {field, old, new}
            $table->timestamp('created_at');
        });

        Schema::table('record_changes', fn (Blueprint $table) => $table->foreignId('decision_id')->nullable()->constrained());

        // A change to an approved list: the office asks, operations answers.
        Schema::create('change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained();
            $table->foreignId('manifest_import_id')->constrained();
            $table->foreignId('import_record_id')->nullable()->constrained(); // null: the whole list
            $table->string('kind');
            $table->json('changes')->nullable();
            $table->string('reason', 500);
            $table->string('status')->default('open')->index();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('answered_by')->nullable()->constrained('users');
            $table->string('answer_reason', 500)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });

        // Operations' answer when several offices list one passport: which office the pilgrim travels with.
        Schema::create('passport_rulings', function (Blueprint $table) {
            $table->id();
            $table->string('passport_no');
            $table->foreignId('office_id')->constrained();
            $table->boolean('travels');
            $table->timestamps();
            $table->unique(['passport_no', 'office_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passport_rulings');
        Schema::dropIfExists('change_requests');
        Schema::table('record_changes', fn (Blueprint $table) => $table->dropConstrainedForeignId('decision_id'));
        Schema::dropIfExists('decisions');
        Schema::table('import_records', fn (Blueprint $table) => $table->dropColumn('removed_reason'));
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->dropColumn('stage'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('office_id');
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
