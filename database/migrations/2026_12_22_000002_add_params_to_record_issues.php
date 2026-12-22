<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The sentence and its values are stored apart, so it can be shown in the reader's language. */
    public function up(): void
    {
        Schema::table('record_issues', fn (Blueprint $table) => $table->json('params')->nullable());
    }

    public function down(): void
    {
        Schema::table('record_issues', fn (Blueprint $table) => $table->dropColumn('params'));
    }
};
