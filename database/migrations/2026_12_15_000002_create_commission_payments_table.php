<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_payments', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7)->index(); // YYYY-MM; a month can be settled in several instalments
            // Months paid in the same action share a batch, so they show as one event in the agenda.
            $table->uuid('batch')->nullable()->index();
            $table->string('reference', 20)->nullable()->unique();
            $table->unsignedBigInteger('amount'); // commission settled, as calculated on the day it was paid
            // The month's commission as calculated when this instalment was recorded.
            $table->unsignedBigInteger('due')->default(0);
            $table->unsignedBigInteger('rent_total');
            $table->date('paid_at');
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_payments');
    }
};
