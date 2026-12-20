<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bill layouts per work order (owner, 20 Dec 2026; additive, safe defaults - every bill prints as before until chosen):
 *  - wage_rules.bill_layout: standard | asi (owner's ASI sheet) | tbpm (TBPM letter-head "BILL") | hostel (Khurda, place-wise rows)
 *  - wage_rules.bill_intro: paragraph above the rows (TBPM: "Professional Charges for security Personnel … vide work order …")
 *  - wage_rules.bill_sign_note: line under the signature (e.g. "Mob: 9337185573 / 94370-71819")
 *  - posts.place: hostel / site printed above the designation (Khurda); posts.bill_note: line under it ("w.e.f. 13.11.2023")
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wage_rules', function (Blueprint $table) {
            $table->string('bill_layout', 16)->default('standard');
            $table->text('bill_intro')->nullable();
            $table->string('bill_sign_note', 200)->nullable();
        });
        Schema::table('posts', function (Blueprint $table) {
            $table->string('place', 200)->nullable();
            $table->string('bill_note', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn(['place', 'bill_note']));
        Schema::table('wage_rules', fn (Blueprint $table) => $table->dropColumn(['bill_layout', 'bill_intro', 'bill_sign_note']));
    }
};
