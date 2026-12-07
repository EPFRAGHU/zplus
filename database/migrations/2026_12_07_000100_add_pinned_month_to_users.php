<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pin month (owner, 7 Dec 2026): each user can pin one month; every month page opens on it, across sign-in and
 * sign-out. Additive only, null = not pinned (pages open on last month, as before).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->date('pinned_month')->nullable()->after('last_login_at'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('pinned_month'));
    }
};
