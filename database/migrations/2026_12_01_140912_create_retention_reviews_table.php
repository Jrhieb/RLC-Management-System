<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('beneficiary_application_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('classification', 24);
            $table->timestamp('due_at');
            $table->string('status', 32)->default('due');
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_reviews');
    }
};
