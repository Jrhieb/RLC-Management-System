<?php

/**
 * Nagse-save ng hiwalay na delivery record kada channel para ma-track ang guardian notice at retry nang hindi inuulit ang matagumpay na send.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppi_household_applications', function (Blueprint $table): void {
            $table->string('contact_preference', 12)->nullable();
        });
        Schema::table('application_appointments', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable();
            $table->uuid('cancellation_key')->nullable()->unique();
        });
        Schema::create('ppi_guardian_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppi_household_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('application_appointments')->cascadeOnDelete();
            $table->string('event_key');
            $table->string('kind', 24);
            $table->string('channel', 12);
            $table->string('status', 24)->index();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['ppi_household_application_id', 'event_key', 'channel'], 'ppi_notice_event_channel_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppi_guardian_notices');
        Schema::table('application_appointments', function (Blueprint $table): void {
            $table->dropUnique(['cancellation_key']);
            $table->dropColumn(['cancelled_at', 'cancellation_key']);
        });
        Schema::table('ppi_household_applications', fn (Blueprint $table) => $table->dropColumn('contact_preference'));
    }
};
