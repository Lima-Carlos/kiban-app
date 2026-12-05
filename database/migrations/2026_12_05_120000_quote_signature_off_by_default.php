<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 05/12/2026 (owner): approving a quote is one button; the drawn signature becomes an option the company turns on.
 * It was on by default since the morning of the same day, so every company goes back to the simple button.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fd_settings', function (Blueprint $table): void {
            $table->boolean('quote_signature')->default(false)->change();
        });

        DB::table('fd_settings')->update(['quote_signature' => false]);
    }

    public function down(): void
    {
        Schema::table('fd_settings', function (Blueprint $table): void {
            $table->boolean('quote_signature')->default(true)->change();
        });
    }
};
