<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kiban Core Caixa (the small company's money): what customers owe (charges with a down payment and installments,
 * each one open or paid), the company's own Pix key for the "copy and paste" code, and the company's expenses
 * (material, employee, fuel...) with the photo of the receipt. The customers are the company's customers (fd_customers,
 * the same register as the Campo, the Agenda and the Pedidos). Every link between company tables uses (tenant_id, id),
 * so the database never mixes companies. Links to a Campo quote or work order are optional and cleared (never deleted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cx_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            // The company's own Pix key (cpf, cnpj, phone, email, random), the name and city the bank app shows.
            $table->string('pix_key_type', 10)->nullable();
            $table->string('pix_key', 120)->nullable();
            $table->string('pix_name', 25)->nullable();
            $table->string('pix_city', 15)->nullable();
            // The WhatsApp reminder of a payment (editable; empty = the ready one).
            $table->text('charge_message')->nullable();
            $table->unsignedBigInteger('last_receivable_number')->default(0);
            $table->timestamp('configured_at')->nullable();
            $table->timestamps();

            $table->unique('tenant_id');
        });

        Schema::create('cx_receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('number');
            $table->unsignedBigInteger('customer_id');
            $table->string('description', 255);
            $table->unsignedBigInteger('total_cents');
            // pix, cash, card, transfer, boleto (what the customer said they would use).
            $table->string('payment_method', 10)->nullable();
            // Where it came from: an approved Campo quote (one charge per quote) and/or a work order.
            $table->unsignedBigInteger('quote_id')->nullable();
            $table->unsignedBigInteger('work_order_id')->nullable();
            $table->text('notes')->nullable();
            // Cancelled: the open installments stop counting (the paid ones stay as they were).
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'quote_id']);
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('fd_customers')->restrictOnDelete();
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'work_order_id']);
        });

        Schema::create('cx_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('receivable_id');
            // 0 = down payment (entrada); 1..N = installments.
            $table->unsignedSmallInteger('number');
            $table->date('due_on');
            $table->unsignedBigInteger('amount_cents');
            // Paid: the day, how much really came in (a discount or interest may change it) and how.
            $table->date('paid_on')->nullable();
            $table->unsignedBigInteger('paid_cents')->nullable();
            $table->string('paid_method', 10)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            // Last WhatsApp reminder opened for this installment.
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['receivable_id', 'number']);
            $table->foreign(['tenant_id', 'receivable_id'])->references(['tenant_id', 'id'])->on('cx_receivables')->cascadeOnDelete();
            $table->index(['tenant_id', 'paid_on']);
            $table->index(['tenant_id', 'due_on']);
        });

        Schema::create('cx_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('spent_on');
            // material, employee, purchases, fuel, tools, other.
            $table->string('category', 12);
            $table->string('description', 255);
            $table->unsignedBigInteger('amount_cents');
            $table->string('paid_with', 10)->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('work_order_id')->nullable();
            // Photo or PDF of the receipt (private disk, the company's folder).
            $table->string('receipt_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'spent_on']);
        });

        DB::statement('ALTER TABLE cx_receivables ADD CONSTRAINT cx_receivables_quote_fk FOREIGN KEY (tenant_id, quote_id) REFERENCES fd_quotes (tenant_id, id) ON DELETE SET NULL (quote_id)');
        DB::statement('ALTER TABLE cx_receivables ADD CONSTRAINT cx_receivables_order_fk FOREIGN KEY (tenant_id, work_order_id) REFERENCES fd_orders (tenant_id, id) ON DELETE SET NULL (work_order_id)');
        DB::statement('ALTER TABLE cx_expenses ADD CONSTRAINT cx_expenses_customer_fk FOREIGN KEY (tenant_id, customer_id) REFERENCES fd_customers (tenant_id, id) ON DELETE SET NULL (customer_id)');
        DB::statement('ALTER TABLE cx_expenses ADD CONSTRAINT cx_expenses_order_fk FOREIGN KEY (tenant_id, work_order_id) REFERENCES fd_orders (tenant_id, id) ON DELETE SET NULL (work_order_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cx_expenses');
        Schema::dropIfExists('cx_installments');
        Schema::dropIfExists('cx_receivables');
        Schema::dropIfExists('cx_settings');
    }
};
