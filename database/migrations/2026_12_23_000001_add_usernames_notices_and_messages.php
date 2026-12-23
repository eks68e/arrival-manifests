<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const PREFIX = ['data_entry' => 'de', 'supervisor' => 'sp', 'reviewer' => 'op', 'administrator' => 'ad'];

    public function up(): void
    {
        // The center number at the end of a username, like sp-eyad-1.
        Schema::table('offices', fn (Blueprint $table) => $table->unsignedInteger('number')->nullable()->unique());
        DB::table('offices')->update(['number' => DB::raw('id')]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable()->change(); // people log in with their username
        });

        // Accounts that already exist get a username in the new form and can still use their email.
        foreach (DB::table('users')->orderBy('id')->get() as $user) {
            $name = preg_replace('/[^a-z]/', '', Str::lower(Str::ascii(Str::before($user->name, ' ')))) ?: 'user';
            $parts = fn (string $name) => implode('-', array_filter([self::PREFIX[$user->role] ?? 'no', $name, $user->office_id]));

            for ($letter = '', $username = $parts($name); DB::table('users')->where('username', $username)->exists();) {
                $letter = $letter === '' ? 'b' : ++$letter;
                $username = $parts($name.$letter);
            }
            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        }

        // The data entry person the supervisor gave a returned list to.
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->foreignId('assigned_to')->nullable()->constrained('users'));

        // Data entry asks, the supervisor passes it on, operations answers.
        Schema::table('change_requests', function (Blueprint $table) {
            $table->foreignId('forwarded_by')->nullable()->constrained('users');
            $table->string('forward_reason', 500)->nullable();
            $table->timestamp('forwarded_at')->nullable();
        });

        // One row for each person who has to know about something.
        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('title'); // English sentence, translated when it is shown
            $table->json('params');
            $table->string('body', 500)->nullable();
            $table->string('url');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'read_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users');
            $table->foreignId('recipient_id')->constrained('users');
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['recipient_id', 'read_at']);
            $table->index(['sender_id', 'recipient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('notices');
        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('forwarded_by');
            $table->dropColumn(['forward_reason', 'forwarded_at']);
        });
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->dropConstrainedForeignId('assigned_to'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
        Schema::table('offices', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->dropColumn('number');
        });
    }
};
