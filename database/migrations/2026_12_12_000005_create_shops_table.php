<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained()->restrictOnDelete();
            $table->string('code')->unique();
            $table->string('category', 20)->default('shop');
            $table->string('block')->nullable();
            $table->string('floor')->nullable();
            $table->unsignedInteger('area_sqm');
            $table->unsignedBigInteger('monthly_rent');
            // The caution is a number of months of the shop's rent (1 or 2 extra months), not a fixed amount.
            $table->unsignedSmallInteger('caution_months')->default(2);
            $table->unsignedSmallInteger('min_months')->nullable();
            // paid | due_soon | overdue | available. Stored for fast filtering; kept in sync with payments and invoices.
            $table->string('status')->default('available')->index();
            $table->json('amenities')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shops');
    }
};
