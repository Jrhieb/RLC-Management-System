<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiary_applications', function (Blueprint $table): void {
            $table->string('retention_classification', 24)->nullable();
            $table->timestamp('retention_due_at')->nullable()->index();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('last_meaningful_applicant_activity_at')->nullable();
            $table->timestamp('program_exited_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('beneficiary_applications', function (Blueprint $table): void {
            $table->dropIndex(['retention_due_at']);
            $table->dropColumn([
                'retention_classification', 'retention_due_at', 'withdrawn_at',
                'last_meaningful_applicant_activity_at', 'program_exited_at',
            ]);
        });
    }
};
