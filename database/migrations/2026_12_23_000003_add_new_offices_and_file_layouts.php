<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Completes a mobile number that starts with 0.
        Schema::table('offices', fn (Blueprint $table) => $table->string('dial_code', 4)->nullable());
        foreach (['NHO' => '62', 'IHS' => '92', 'APO' => '90'] as $code => $dial) {
            DB::table('offices')->where('code', $code)->update(['dial_code' => $dial]);
        }

        // Which column of an office's file holds what, confirmed by a person. A layout is never changed:
        // a file in a new layout gets a new row, so older files can still be read the way they were.
        Schema::create('file_layouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained();
            $table->json('titles');  // every column title, in order
            $table->json('columns'); // our field name => the office's title
            $table->string('delimiter', 1);
            $table->foreignId('confirmed_by')->nullable()->constrained('users');
            $table->timestamp('created_at');
        });

        // Empty for the three offices that have their own parser.
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->unsignedBigInteger('file_layout_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->dropColumn('file_layout_id'));
        Schema::dropIfExists('file_layouts');
        Schema::table('offices', fn (Blueprint $table) => $table->dropColumn('dial_code'));
    }
};
