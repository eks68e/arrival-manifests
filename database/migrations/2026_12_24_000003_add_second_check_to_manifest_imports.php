<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the second check compared. Empty for files that were imported before it existed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->json('second_check')->nullable());
    }

    public function down(): void
    {
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->dropColumn('second_check'));
    }
};
