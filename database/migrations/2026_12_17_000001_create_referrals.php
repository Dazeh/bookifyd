<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shops inviting other businesses: both get a month free once the new one starts paying. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('referral_code', 16)->nullable()->unique();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_shop_id')->constrained('shops')->cascadeOnDelete();
            $table->foreignId('referred_shop_id')->unique()->constrained('shops')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');   // pending → rewarded
            $table->unsignedInteger('credit_amount')->nullable();   // minor units taken off the referrer's bill
            $table->string('credit_currency', 3)->nullable();
            $table->string('stripe_balance_transaction_id')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->index(['referrer_shop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
        Schema::table('shops', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
    }
};
