<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // The shop as a paying customer of the platform (separate from stripe_account_id,
            // which is the shop's own Connect account for taking deposits).
            $table->string('billing_customer_id')->nullable()->index();
            $table->string('subscription_id')->nullable()->index();
            $table->string('subscription_status', 30)->nullable();   // Stripe's status: trialing, active, past_due, canceled…
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('subscription_renews_at')->nullable();
            $table->timestamp('payment_failed_at')->nullable();      // start of the grace period
            $table->unsignedSmallInteger('billed_extra_barbers')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['billing_customer_id', 'subscription_id', 'subscription_status', 'trial_ends_at', 'subscription_renews_at', 'payment_failed_at', 'billed_extra_barbers']);
        });
    }
};
