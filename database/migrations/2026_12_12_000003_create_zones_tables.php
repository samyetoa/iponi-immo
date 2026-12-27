<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('location')->nullable();
            $table->string('address')->nullable();
            $table->string('town')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            // The rent collector of this zone.
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            // Whole-property management commission (% of rent collected). Null = use the general setting.
            $table->decimal('commission_rate', 5, 2)->nullable();
            $table->timestamps();
        });

        // Which staff users can see and work in which zones (administrators need no rows).
        Schema::create('zone_user', function (Blueprint $table) {
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['zone_id', 'user_id']);
        });

        Schema::create('collector_stints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date')->nullable();
            $table->timestamps();
            $table->index(['zone_id', 'to_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collector_stints');
        Schema::dropIfExists('zone_user');
        Schema::dropIfExists('zones');
    }
};
