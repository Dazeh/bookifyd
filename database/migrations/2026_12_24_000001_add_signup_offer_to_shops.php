<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-up codes (e.g. LAUNCH20: 20% off the first 3 months) that a business enters when it subscribes.
 * The offer is copied onto the shop, so changing or switching off the code later doesn't change what
 * they were promised, and applied to their subscription just before the free trial ends
 * (BillingService::applySignupOffer).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->unsignedTinyInteger('percent_off');
            $table->unsignedTinyInteger('months');
            $table->date('expires_on')->nullable();         // last day it can be used
            $table->unsignedInteger('max_uses')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('note', 160)->nullable();         // for admins, e.g. "Barber expo flyers"
            $table->timestamps();
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->foreignId('signup_code_id')->nullable()->constrained('signup_codes')->nullOnDelete();
            $table->unsignedTinyInteger('signup_offer_percent')->nullable();
            $table->unsignedTinyInteger('signup_offer_months')->nullable();
            $table->timestamp('signup_offer_applied_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signup_code_id');
            $table->dropColumn(['signup_offer_percent', 'signup_offer_months', 'signup_offer_applied_at']);
        });

        Schema::dropIfExists('signup_codes');
    }
};
