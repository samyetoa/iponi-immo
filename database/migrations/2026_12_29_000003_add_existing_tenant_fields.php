<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenants who rented before the app ("existing tenants"):
 * - leases.billed_until: the last day already settled before the app; automatic billing starts the day after.
 * - invoices.kind: "opening" marks the one invoice holding the debt from before the app (null = a normal invoice).
 * - tenants.sign_in_sent_at: when their sign-in details were texted (existing tenants are entered without SMS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leases', function (Blueprint $table) {
            $table->date('billed_until')->nullable()->after('end_date');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('kind', 20)->nullable()->after('status');
        });
        Schema::table('tenants', function (Blueprint $table) {
            $table->timestamp('sign_in_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leases', fn (Blueprint $table) => $table->dropColumn('billed_until'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('sign_in_sent_at'));
    }
};
