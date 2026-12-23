<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_reference_counters', function (Blueprint $table) {
            $table->string('prefix', 20)->primary();
            $table->unsignedInteger('next_number');
        });

        Schema::table('ppi_household_applications', function (Blueprint $table) {
            $table->string('legacy_reference', 40)->nullable()->unique();
        });

        // The last four digits become the beneficiary ID, so numbers already in use are skipped.
        $taken = DB::table('beneficiaries')->pluck('beneficiary_id')->flip();
        $next = 300;

        foreach (DB::table('ppi_household_applications')->orderByRaw('coalesce(submitted_at, created_at)')->orderBy('id')->get(['id', 'reference']) as $application) {
            while ($taken->has(sprintf('%04d', $next))) {
                $next++;
            }

            if ($next > 9999) {
                throw new RuntimeException('There are more applications than four-digit reference numbers.');
            }

            DB::table('ppi_household_applications')->where('id', $application->id)->update([
                'legacy_reference' => $application->reference,
                'reference' => sprintf('PH0437-%04d', $next++),
            ]);
        }

        DB::table('application_reference_counters')->insert(['prefix' => 'PH0437', 'next_number' => $next]);
    }

    public function down(): void
    {
        DB::table('ppi_household_applications')->whereNotNull('legacy_reference')
            ->update(['reference' => DB::raw('legacy_reference')]);

        Schema::table('ppi_household_applications', function (Blueprint $table) {
            $table->dropUnique(['legacy_reference']);
            $table->dropColumn('legacy_reference');
        });

        Schema::dropIfExists('application_reference_counters');
    }
};
