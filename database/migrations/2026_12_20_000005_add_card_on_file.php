<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Save card only": clients save a card when they book, nothing is charged, and the shop can
 * charge a no-show, late cancellation or late arrival fee later. See App\Services\BookingFees.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // Each fee is 'fixed' (value in minor units) or 'percent' (value is % of the booking price). 0 = off.
            foreach (['no_show', 'late_cancel', 'late_arrival'] as $fee) {
                $table->string("{$fee}_fee_type", 10)->default('fixed');
                $table->unsignedInteger("{$fee}_fee_value")->default(0);
            }
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->boolean('card_required')->default(false)->after('deposit_paid_at');
            // The card lives in the shop's Stripe account; we only keep its ids and what to call it.
            $table->string('stripe_customer_id')->nullable()->after('card_required');
            $table->string('stripe_payment_method_id')->nullable()->after('stripe_customer_id');
            $table->string('card_brand', 20)->nullable()->after('stripe_payment_method_id');
            $table->string('card_last4', 4)->nullable()->after('card_brand');
            $table->timestamp('card_saved_at')->nullable()->after('card_last4');
        });

        Schema::create('booking_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                       // no_show, late_cancel, late_arrival
            $table->unsignedInteger('amount');
            $table->string('currency', 3);
            $table->string('status', 20);                     // succeeded, failed, refunded
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('failure')->nullable();            // why the card was declined, in plain words
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // who charged it
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_fees');

        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['card_required', 'stripe_customer_id', 'stripe_payment_method_id', 'card_brand', 'card_last4', 'card_saved_at']));

        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn([
            'no_show_fee_type', 'no_show_fee_value', 'late_cancel_fee_type', 'late_cancel_fee_value', 'late_arrival_fee_type', 'late_arrival_fee_value',
        ]));
    }
};
