<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 07/12/2026 (electrician customer): in a small company the owner also does the services. With this on, the
 * managers of the Campo can be scheduled like technicians and have "My orders" on the phone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fd_settings', function (Blueprint $table): void {
            $table->boolean('managers_attend')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('fd_settings', function (Blueprint $table): void {
            $table->dropColumn('managers_attend');
        });
    }
};
