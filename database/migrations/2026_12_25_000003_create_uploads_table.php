<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A large file that is imported in the background, so the person can see how it goes. */
    public function up(): void
    {
        Schema::create('uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('filename');
            $table->string('stored_path');
            $table->boolean('replaces_work')->default(false);
            $table->json('layout')->nullable(); // the columns the person just confirmed
            $table->string('locale', 5);
            $table->string('status')->default('waiting');
            $table->text('message')->nullable();
            $table->foreignId('manifest_import_id')->nullable()->constrained();
            $table->timestamp('started_at')->nullable();
            $table->timestamps();
            $table->index(['office_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uploads');
    }
};
