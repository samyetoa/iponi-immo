<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('notes')->nullable();
            $table->string('priority')->default('Medium');
            $table->string('status')->default('Open');
            $table->string('vendor')->nullable();
            $table->date('scheduled_for')->nullable();
            $table->unsignedBigInteger('cost')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_for']);
        });

        Schema::create('work_order_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->boolean('done')->default(false);
            $table->timestamps();
        });

        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('detail')->nullable();
            $table->string('category');
            $table->string('severity')->default('Medium');
            $table->string('status')->default('Open');
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('resolved_at')->nullable();
            // Paths of stored photos (not inline data URLs).
            $table->json('photos')->nullable();
            $table->timestamps();
            $table->index(['status', 'severity']);
        });

        Schema::create('issue_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('text');
            // Internal notes are hidden from the tenant.
            $table->boolean('internal')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_comments');
        Schema::dropIfExists('issues');
        Schema::dropIfExists('work_order_checklist_items');
        Schema::dropIfExists('work_orders');
    }
};
