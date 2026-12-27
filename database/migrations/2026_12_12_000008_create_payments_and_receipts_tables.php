<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('payment_method');
            $table->string('reference_id')->index();
            $table->string('payer_phone', 30)->nullable();
            $table->dateTime('paid_at');
            // null = tenant self-pay
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number')->unique();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            // Snapshots: a receipt is a legal document and must not change when the source data does.
            $table->string('invoice_number');
            $table->string('shop_code');
            $table->string('zone_name');
            $table->string('tenant_business_name');
            $table->string('tenant_contact_name');
            $table->string('period_label');
            $table->unsignedBigInteger('amount_paid');
            $table->unsignedBigInteger('previous_balance');
            $table->unsignedBigInteger('remaining_balance');
            $table->string('payment_method');
            $table->string('reference_id');
            $table->string('payer_phone', 30)->nullable();
            $table->dateTime('paid_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('payments');
    }
};
