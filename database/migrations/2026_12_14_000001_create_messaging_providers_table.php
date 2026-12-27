<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messaging_providers', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10); // sms | email
            $table->string('driver', 30);
            $table->string('sender');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('monthly_limit')->default(0); // 0 = no limit
            $table->text('api_key')->nullable(); // encrypted
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['channel', 'driver']);
        });

        // Start from what the settings page had saved before, or from the defaults.
        $saved = json_decode((string) DB::table('settings')->where('key', 'providers')->value('value'), true) ?: [];
        $defaults = [
            'sms' => ['driver' => 'log', 'sender' => 'BoutikFlow', 'enabled' => true, 'monthlyLimit' => 1000],
            'email' => ['driver' => 'log', 'sender' => 'billing@boutikflow.cm', 'enabled' => true, 'monthlyLimit' => 5000],
        ];
        foreach ($defaults as $channel => $default) {
            $p = array_replace($default, $saved[$channel] ?? []);
            DB::table('messaging_providers')->insert([
                'channel' => $channel, 'driver' => $p['driver'], 'sender' => $p['sender'], 'enabled' => (bool) $p['enabled'],
                'monthly_limit' => (int) $p['monthlyLimit'], 'api_key' => $p['apiKey'] ?? null, 'is_default' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('messaging_providers');
    }
};
