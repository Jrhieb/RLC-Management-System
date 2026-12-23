<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistance_transactions', function (Blueprint $table): void {
            $table->string('source', 10)->nullable();
            // One release per beneficiary, category and Manila date. Null on records from before this rule.
            $table->string('daily_key', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('assistance_transactions', function (Blueprint $table): void {
            $table->dropUnique(['daily_key']);
        });
        Schema::table('assistance_transactions', function (Blueprint $table): void {
            $table->dropColumn(['source', 'daily_key']);
        });
    }
};
