<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Written by people who are not logged in, so it holds only what they typed.
        // It is linked to an account when an administrator has checked who asks.
        Schema::create('password_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->enum('role', ['data_entry', 'supervisor', 'reviewer', 'administrator']);
            $table->unsignedInteger('office_number')->nullable();
            $table->enum('status', ['open', 'done', 'declined'])->default('open')->index();
            $table->foreignId('user_id')->nullable()->constrained(); // the account that got a new password
            $table->foreignId('handled_by')->nullable()->constrained('users');
            $table->string('answer_reason', 500)->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_requests');
    }
};
