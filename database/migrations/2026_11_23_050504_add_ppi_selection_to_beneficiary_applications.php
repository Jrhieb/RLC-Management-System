<?php

/**
 * Idinadagdag ang intake rounds at assessment fields para ma-track ang shortlist, verified score, consent, at final selection sa parehong workflow.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ppi_intake_rounds', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('allocation');
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::table('beneficiary_applications', function (Blueprint $table): void {
            $table->foreignId('ppi_intake_round_id')->nullable()->constrained();
            $table->json('verified_answers')->nullable();
            $table->unsignedSmallInteger('verified_ppi_score')->nullable();
            $table->string('orientation_consent')->nullable();
            $table->timestamp('orientation_consent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('beneficiary_applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ppi_intake_round_id');
            $table->dropColumn(['verified_answers', 'verified_ppi_score', 'orientation_consent', 'orientation_consent_at']);
        });
        Schema::dropIfExists('ppi_intake_rounds');
    }
};
