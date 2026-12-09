<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gift vouchers a shop sells on its website (paid through its own Stripe account), used online when
 * booking or marked off in the shop. See App\Services\GiftVouchers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_vouchers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();              // the link to the printable voucher
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20)->unique();        // stored without dashes, e.g. 7KQ2M9XDHP4R
            $table->unsignedInteger('amount');           // minor units, as bought
            $table->unsignedInteger('balance');          // what's left to spend
            $table->string('currency', 3);
            $table->string('buyer_name');
            $table->string('buyer_email');
            $table->string('recipient_name')->nullable();
            $table->string('recipient_email')->nullable();   // set: the voucher is emailed to them, not the buyer
            $table->text('message')->nullable();
            $table->string('status', 20)->default('pending');   // pending (not paid yet), active, refunded, cancelled
            $table->string('stripe_checkout_session_id')->nullable();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
        });

        // Every time money comes off a voucher (positive) or goes back on (negative, e.g. a cancelled booking).
        Schema::create('gift_voucher_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_voucher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // who marked it off in the shop
            $table->integer('amount');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('gift_voucher_id')->nullable()->after('deposit_amount')->constrained()->nullOnDelete();
            $table->unsignedInteger('voucher_amount')->default(0)->after('gift_voucher_id');   // paid by voucher when booking
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('vouchers_enabled')->default(false)->after('instagram_allowed');
            $table->json('voucher_amounts')->nullable()->after('vouchers_enabled');
            $table->unsignedTinyInteger('voucher_months')->default(12)->after('voucher_amounts');
        });
    }

    public function down(): void
    {
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn(['vouchers_enabled', 'voucher_amounts', 'voucher_months']));
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gift_voucher_id');
            $table->dropColumn('voucher_amount');
        });
        Schema::dropIfExists('gift_voucher_uses');
        Schema::dropIfExists('gift_vouchers');
    }
};
