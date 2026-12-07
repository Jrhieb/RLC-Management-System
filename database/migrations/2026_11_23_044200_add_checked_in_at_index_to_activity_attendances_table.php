<?php

/**
 * Ini-index ang oras ng check-in para mas madaling hanapin ng dashboard at reports ang attendance sa date range.
 */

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
        Schema::table('activity_attendances', function (Blueprint $table) {
            $table->index(['checked_in_at', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activity_attendances', function (Blueprint $table) {
            $table->dropIndex(['checked_in_at', 'id']);
        });
    }
};
