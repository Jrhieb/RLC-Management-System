<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_activities', function (Blueprint $table) {
            $table->timestamp('attendance_closed_at')->nullable();
        });

        Schema::create('activity_attendance_sheet_entries', function (Blueprint $table) {
            $table->foreignId('program_activity_id')->constrained('program_activities')->restrictOnDelete();
            $table->foreignId('beneficiary_id')->constrained()->restrictOnDelete();
            $table->string('status', 7);
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('corrected_at')->nullable();
            $table->primary(['program_activity_id', 'beneficiary_id'], 'attendance_sheet_entry_primary');
            $table->index('beneficiary_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_attendance_sheet_entries');
        Schema::table('program_activities', function (Blueprint $table) {
            $table->dropColumn('attendance_closed_at');
        });
    }
};
