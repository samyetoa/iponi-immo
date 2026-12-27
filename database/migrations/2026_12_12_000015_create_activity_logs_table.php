<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            // Who did it (null for the system, or when the account was later deleted).
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Machine name, e.g. shop.created or auth.login.
            $table->string('action')->index();
            $table->string('description');
            // What it was done to (shop, zone, work order, user ...).
            $table->nullableMorphs('subject');
            // Extra details: the fields that changed, before and after.
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
