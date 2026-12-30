<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client viewer logins (owner, 30 Dec 2026): a read-only login for the client's officer (e.g. the ICMR AO) is tied to one
 * client record. Additive: a new nullable column, null for every existing login, so nothing changes for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->foreignId('client_id')->nullable()->after('agency_id')->constrained('clients')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('client_id'));
    }
};
