<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Resend is the only email provider: keep (or create from the old default) a single Resend row, default. */
    public function up(): void
    {
        $emails = DB::table('messaging_providers')->where('channel', 'email');
        $resend = (clone $emails)->where('driver', 'resend')->first();

        if ($resend) {
            DB::table('messaging_providers')->where('channel', 'email')->where('id', '!=', $resend->id)->delete();
            DB::table('messaging_providers')->where('id', $resend->id)->update(['is_default' => true]);

            return;
        }

        DB::table('messaging_providers')->where('channel', 'email')->orderByDesc('is_default')->orderBy('id')->limit(1)
            ->update(['driver' => 'resend', 'is_default' => true]);
        $keep = DB::table('messaging_providers')->where('channel', 'email')->where('driver', 'resend')->value('id');
        DB::table('messaging_providers')->where('channel', 'email')->where('id', '!=', $keep)->delete();
    }

    public function down(): void {}
};
