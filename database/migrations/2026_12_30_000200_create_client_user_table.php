<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client viewer logins linked to more than one client record (owner, 30 Dec 2026: one ICMR AO login switches between the
 * SWACHHA and the Z Plus ICMR records). Additive: a new table; each existing client login is linked to its own client.
 * users.client_id stays as the client the login is looking at now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'client_id']);
        });
        $now = now();
        DB::table('users')->where('role', 'client')->whereNotNull('client_id')->orderBy('id')->get(['id', 'client_id'])
            ->each(fn ($u) => DB::table('client_user')->insert(['user_id' => $u->id, 'client_id' => $u->client_id, 'created_at' => $now, 'updated_at' => $now]));
    }

    public function down(): void
    {
        Schema::dropIfExists('client_user');
    }
};
