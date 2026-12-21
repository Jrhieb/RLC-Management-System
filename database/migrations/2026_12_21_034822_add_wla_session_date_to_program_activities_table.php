<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('program_activities', function (Blueprint $table) {
            $table->date('wla_session_date')->nullable()->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('program_activities', function (Blueprint $table) {
            $table->dropUnique(['wla_session_date']);
            $table->dropColumn('wla_session_date');
        });
    }
};
