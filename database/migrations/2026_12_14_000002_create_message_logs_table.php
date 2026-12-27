<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('messaging_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10); // sms | email
            $table->string('driver', 30); // snapshot at send time
            $table->string('recipient');
            $table->string('subject')->nullable(); // email subject, or the start of the SMS
            $table->string('status', 10); // sent | failed | blocked (provider off or monthly limit reached)
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamps();
            $table->index(['channel', 'status', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_logs');
    }
};
