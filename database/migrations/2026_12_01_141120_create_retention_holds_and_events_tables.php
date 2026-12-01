<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('retention_review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->string('lawful_purpose', 500);
            $table->timestamp('approved_at');
            $table->date('next_review_at');
            $table->timestamp('released_at')->nullable();
            $table->index(['retention_review_id', 'released_at']);
        });
        Schema::create('retention_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('retention_review_id')->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 32);
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_events');
        Schema::dropIfExists('retention_holds');
    }
};
