<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Memberships: monthly plans a shop sells ("Unlimited trims, £35 a month"), paid by Stripe
 * subscription on the shop's own account. Bookings note what a membership paid for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 300)->nullable();
            $table->unsignedInteger('price');                       // a month
            $table->json('service_ids')->nullable();                 // services it pays for
            $table->unsignedSmallInteger('visits')->nullable();      // of those a month; null = unlimited
            $table->unsignedTinyInteger('discount_percent')->default(0);   // off everything else
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_plan_id')->nullable()->constrained()->nullOnDelete();
            // What they signed up to, kept as it was if the plan changes later.
            $table->string('name', 120);
            $table->unsignedInteger('price');
            $table->json('service_ids')->nullable();
            $table->unsignedSmallInteger('visits')->nullable();
            $table->unsignedTinyInteger('discount_percent')->default(0);
            $table->string('status', 20)->default('pending');       // pending, active, past_due, cancelled
            $table->string('stripe_checkout_session_id')->nullable();
            $table->string('stripe_subscription_id')->nullable()->index();
            $table->string('stripe_customer_id')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('membership_id')->nullable()->index();
            $table->unsignedInteger('membership_amount')->default(0);
            $table->boolean('membership_covered')->default(false);   // one of the month's visits
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['membership_id', 'membership_amount', 'membership_covered']));
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('membership_plans');
    }
};
