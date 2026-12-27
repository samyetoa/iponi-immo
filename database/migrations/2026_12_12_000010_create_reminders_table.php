<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            // Snapshots at send time.
            $table->string('invoice_number');
            $table->string('shop_code');
            $table->string('tenant_name');
            $table->string('channel');
            $table->string('level');
            $table->text('message');
            $table->unsignedBigInteger('amount');
            $table->date('sent_at');
            // null = automatic reminder
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['invoice_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
    }
};
