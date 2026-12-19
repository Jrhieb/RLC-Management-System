<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppi_household_applications', function (Blueprint $table): void {
            $table->string('privacy_notice_version', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppi_household_applications', function (Blueprint $table): void {
            $table->dropColumn('privacy_notice_version');
        });
    }
};
