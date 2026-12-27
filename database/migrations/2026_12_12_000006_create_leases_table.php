<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // The business the tenant will run in the shop.
            $table->string('activity', 150)->nullable();
            $table->unsignedBigInteger('monthly_rent');
            $table->string('billing_cycle')->default('Monthly');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedBigInteger('security_deposit')->default(0);
            // How the caution was settled when the lease ended.
            $table->string('deposit_condition')->nullable(); // good | damaged
            $table->unsignedBigInteger('deposit_deducted')->default(0);
            $table->unsignedBigInteger('deposit_refunded')->nullable();
            $table->text('deposit_note')->nullable();
            $table->timestamp('deposit_settled_at')->nullable();
            // Active | Ended. "Expiring soon" is derived from end_date.
            $table->string('status')->default('Active');
            $table->date('ended_at')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'status']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leases');
    }
};
