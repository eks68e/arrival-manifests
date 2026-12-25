<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When data entry deleted a wrong file. The file and its records are kept, but count nowhere. */
    public function up(): void
    {
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->timestamp('withdrawn_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('manifest_imports', fn (Blueprint $table) => $table->dropColumn('withdrawn_at'));
    }
};
