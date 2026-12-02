<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Man-days for security guards, sweepers and other shift posts (owner, 2 Dec 2026): a 24-hour point is 1 post with
 * 3 shifts of 8 hours = 3 people = 3 man-days a day, billed at a rate per man-day. Additive only: every existing post
 * keeps 1 shift and its monthly rate, so nothing changes for current posts and bills.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            $t->unsignedTinyInteger('shifts_per_day')->default(1)->after('sanctioned_qty');
            $t->boolean('man_day_rate')->default(false)->after('rate');
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn(['shifts_per_day', 'man_day_rate']));
    }
};
