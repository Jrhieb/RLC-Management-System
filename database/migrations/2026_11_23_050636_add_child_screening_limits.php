<?php

/**
 * Naglalagay ng fingerprint at expiry para ma-enforce ang screening cooldown sa bata. Nire-recompute rin ang fingerprint para sa lumang application records.
 */

use App\Support\PpiChildFingerprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ppi_screening_cooldowns', function (Blueprint $table): void {
            $table->char('child_fingerprint', 64)->primary();
            $table->date('expires_at')->index();
        });
        Schema::table('ppi_household_applications', function (Blueprint $table): void {
            $table->dropUnique(['household_key']);
            $table->char('child_fingerprint', 64)->nullable()->index();
        });
        DB::table('ppi_household_applications')->select('id', 'child_first_name', 'child_middle_name', 'child_last_name', 'child_suffix', 'child_date_of_birth')
            ->chunkById(250, function ($applications): void {
                foreach ($applications as $application) {
                    DB::table('ppi_household_applications')->where('id', $application->id)
                        ->update(['child_fingerprint' => PpiChildFingerprint::make((array) $application)]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ppi_household_applications', function (Blueprint $table): void {
            $table->unique('household_key');
            $table->dropIndex(['child_fingerprint']);
            $table->dropColumn('child_fingerprint');
        });
        Schema::dropIfExists('ppi_screening_cooldowns');
    }
};
