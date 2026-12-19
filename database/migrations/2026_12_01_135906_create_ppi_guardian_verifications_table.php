<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppi_guardian_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppi_household_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('verifier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32);
            $table->string('method', 32);
            $table->string('evidence', 48)->nullable();
            $table->boolean('contact_confirmed');
            $table->string('remarks', 500)->nullable();
            $table->timestamp('recorded_at');
            $table->index(['ppi_household_application_id', 'id'], 'ppi_guardian_verification_history_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppi_guardian_verifications');
    }
};
