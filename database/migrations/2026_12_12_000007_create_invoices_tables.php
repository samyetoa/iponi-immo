<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            // Stable public identifier used by the screens (the invoice number stays the printed reference).
            $table->string('slug')->nullable()->unique();
            $table->string('invoice_number')->unique();
            $table->foreignId('lease_id')->constrained()->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('period_label');
            $table->date('due_date');
            $table->unsignedBigInteger('amount_due');
            // Cached sum of this invoice's receipts, updated in the same transaction as each receipt.
            $table->unsignedBigInteger('amount_paid')->default(0);
            $table->string('status')->default('Due Soon');
            // Day the tenant was told about this invoice by SMS. null = not sent yet (retried by the scheduler).
            $table->date('notified_at')->nullable();
            // null = automatic billing
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // A lease cannot be billed twice for the same period.
            $table->unique(['lease_id', 'period_start']);
            $table->index(['status', 'due_date']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->unsignedBigInteger('amount');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
    }
};
