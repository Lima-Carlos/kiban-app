<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kiban Campo: how the customer pays a quote (down payment in money or percent, number of installments, first due date,
 * interval and method), shown on the quote, on the customer's link and on the report; and the customer's signature
 * drawn with the finger when approving on the link (with the typed name, the IP, the device and the time).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fd_quotes', function (Blueprint $table) {
            $table->string('payment_method', 10)->nullable();
            // The down payment: a percent of the total (kept, so a new total keeps the same percent) or an amount.
            $table->decimal('down_payment_percent', 5, 2)->nullable();
            $table->unsignedBigInteger('down_payment_cents')->default(0);
            // Installments after the down payment (1 = the rest at once).
            $table->unsignedSmallInteger('installments')->default(1);
            $table->date('first_due_on')->nullable();
            $table->string('installment_interval', 10)->default('monthly');
            $table->string('signature_path')->nullable();
        });

        Schema::table('fd_settings', function (Blueprint $table) {
            // The customer draws the signature with the finger to approve a quote on the link.
            $table->boolean('quote_signature')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('fd_quotes', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'down_payment_percent', 'down_payment_cents', 'installments', 'first_due_on', 'installment_interval', 'signature_path']);
        });

        Schema::table('fd_settings', function (Blueprint $table) {
            $table->dropColumn('quote_signature');
        });
    }
};
