<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            // Stable public identifier used in URLs and by the screens.
            $table->string('slug')->nullable()->unique();
            // The tenant's login account (email, phone, password and access live on users).
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('business_name');
            $table->string('contact_name');
            $table->string('category')->nullable();
            // Notifications (SMS, email, in-app) to this tenant are sent in this language.
            $table->string('language', 2)->default('en');
            $table->date('joined_date');
            $table->string('avatar_initials', 2)->nullable();
            $table->string('accent_color', 9)->default('#0071E3');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
