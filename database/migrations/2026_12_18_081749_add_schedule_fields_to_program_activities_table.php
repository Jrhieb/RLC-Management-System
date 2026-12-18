<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_activities', function (Blueprint $table): void {
            $table->time('end_time')->nullable();
            $table->uuid('schedule_series')->nullable()->index();
            $table->string('schedule_frequency', 12)->nullable();
            $table->timestamp('archived_at')->nullable();
        });
        Schema::table('beneficiaries', fn (Blueprint $table) => $table->string('sex', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('beneficiaries', fn (Blueprint $table) => $table->dropColumn('sex'));
        Schema::table('program_activities', function (Blueprint $table): void {
            $table->dropIndex(['schedule_series']);
            $table->dropColumn(['end_time', 'schedule_series', 'schedule_frequency', 'archived_at']);
        });
    }
};
