<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quality-of-life features: clients moving their own bookings, favourite team member, repeat
 * bookings, tips, filling gaps, packages, client photos, booking questions, blocking clients,
 * the team's morning email, birthday messages and taking payment in the shop.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable();             // can't book online
            $table->boolean('always_deposit')->default(false);       // asked for a deposit or card whatever the shop's rule
            $table->foreignId('favourite_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->date('birthday')->nullable();                     // year 2000 when the year isn't known
            $table->unsignedSmallInteger('birthday_sent_year')->nullable();
            $table->json('photos')->nullable();                       // the shop's own photos of the client's cuts
            $table->timestamp('gap_offer_sent_at')->nullable();       // last "a time's come up" message
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->json('answers')->nullable();                      // the shop's booking questions
            $table->string('series', 36)->nullable()->index();        // repeat bookings made together
            $table->timestamp('paid_at')->nullable();                 // taken in the shop
            $table->string('paid_method', 20)->nullable();
            $table->unsignedInteger('paid_amount')->nullable();
            $table->unsignedInteger('tip_amount')->default(0);        // in the shop or online
            $table->unsignedInteger('online_tip')->default(0);        // the part paid online
            $table->string('tip_checkout_session_id')->nullable();
            $table->string('tip_payment_intent_id')->nullable();
            $table->unsignedBigInteger('customer_package_id')->nullable()->index();
            $table->unsignedInteger('package_amount')->default(0);    // the part of the price a package covers
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->json('booking_questions')->nullable();
            $table->boolean('tips_enabled')->default(false);
            $table->boolean('birthday_messages')->default(false);
            $table->string('birthday_offer', 160)->nullable();
        });

        Schema::table('staff', function (Blueprint $table) {
            $table->boolean('daily_email')->default(true);
            $table->date('daily_email_sent_on')->nullable();
        });

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('sessions');
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('valid_months')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customer_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('sessions');
            $table->unsignedSmallInteger('used')->default(0);
            $table->unsignedInteger('price_paid');
            $table->string('paid_method', 20)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_packages');
        Schema::dropIfExists('packages');

        Schema::table('staff', fn (Blueprint $table) => $table->dropColumn(['daily_email', 'daily_email_sent_on']));
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn(['booking_questions', 'tips_enabled', 'birthday_messages', 'birthday_offer']));
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn([
            'answers', 'series', 'paid_at', 'paid_method', 'paid_amount', 'tip_amount', 'online_tip',
            'tip_checkout_session_id', 'tip_payment_intent_id', 'customer_package_id', 'package_amount',
        ]));
        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('favourite_staff_id');
            $table->dropColumn(['blocked_at', 'always_deposit', 'birthday', 'birthday_sent_year', 'photos', 'gap_offer_sent_at']);
        });
    }
};
