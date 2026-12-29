<?php

use App\Services\PhoneLoginCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phones saved before the app added +237 by itself ("650093238") get it now, so SMS reach them
 * and sign-in finds them. A number whose +237 form already belongs to another account is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('phone')->orderBy('id')->get(['id', 'phone'])->each(function ($user) {
            $phone = PhoneLoginCode::normalizePhone($user->phone);
            if ($phone === '' || $phone === $user->phone) {
                return;
            }
            if (DB::table('users')->where('phone', $phone)->where('id', '!=', $user->id)->exists()) {
                return;
            }
            DB::table('users')->where('id', $user->id)->update(['phone' => $phone]);
        });
    }

    public function down(): void
    {
        // Nothing to undo: the +237 form is the correct one.
    }
};
