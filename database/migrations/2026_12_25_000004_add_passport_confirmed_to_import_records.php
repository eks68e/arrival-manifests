<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** True when somebody saw the passport and said that its unusual number is right. */
    public function up(): void
    {
        Schema::table('import_records', fn (Blueprint $table) => $table->boolean('passport_confirmed')->default(false));
    }

    public function down(): void
    {
        Schema::table('import_records', fn (Blueprint $table) => $table->dropColumn('passport_confirmed'));
    }
};
