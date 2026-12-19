<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppi_household_applications', function (Blueprint $table): void {
            $table->timestamp('guardian_consented_at')->nullable();
            $table->string('guardian_consent_notice_version', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppi_household_applications', function (Blueprint $table): void {
            $table->dropColumn(['guardian_consented_at', 'guardian_consent_notice_version']);
        });
    }
};
