<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 05/12/2026 (owner): a title on the quote ("Instalação de ar-condicionado") and, on the company identity, the
 * owner's name and a second phone, shown next to the logo on the pages the customers see.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fd_quotes', function (Blueprint $table): void {
            $table->string('title', 120)->nullable();
        });

        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->string('owner_name', 120)->nullable();
            $table->string('phone_2', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fd_quotes', function (Blueprint $table): void {
            $table->dropColumn('title');
        });

        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->dropColumn(['owner_name', 'phone_2']);
        });
    }
};
