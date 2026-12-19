<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table): void {
            $table->date('official_exit_date')->nullable();
            $table->timestamp('retention_disposed_at')->nullable();
        });
        Schema::create('retention_disposal_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('review_id');
            $table->unsignedBigInteger('application_id');
            $table->uuid('application_reference')->unique();
            $table->unsignedBigInteger('beneficiary_id')->nullable();
            $table->string('classification', 24);
            $table->string('method', 16);
            $table->unsignedBigInteger('reviewer_id');
            $table->unsignedBigInteger('approver_id');
            $table->timestamp('executed_at')->index();
        });
        Schema::create('retention_exit_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('beneficiary_id')->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('old_date')->nullable();
            $table->date('new_date');
            $table->string('reason', 500);
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_exit_events');
        Schema::dropIfExists('retention_disposal_receipts');
        Schema::table('beneficiaries', function (Blueprint $table): void {
            $table->dropColumn(['official_exit_date', 'retention_disposed_at']);
        });
    }
};
