<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 40)->nullable()->after('email');
            $table->boolean('is_admin')->default(false)->after('password');
        });

        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('business_type', 30)->default('barber'); // barber, hair_salon, unisex
            $table->text('description')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('postcode', 20)->nullable();
            $table->string('country', 2)->default('GB');
            $table->string('timezone', 64)->default('Europe/London');
            $table->string('currency', 3)->default('gbp');
            $table->string('logo_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->boolean('is_published')->default(false);

            // Booking rules
            $table->unsignedSmallInteger('slot_interval')->default(15);          // minutes between bookable start times
            $table->unsignedInteger('min_notice_minutes')->default(60);          // earliest a customer can book from now
            $table->unsignedSmallInteger('max_advance_days')->default(60);       // furthest ahead a customer can book
            $table->unsignedSmallInteger('cancellation_notice_hours')->default(24);
            $table->boolean('allow_staff_selection')->default(true);

            // Deposits
            $table->string('deposit_type', 10)->default('none');                 // none, fixed, percent, full
            $table->unsignedInteger('deposit_value')->default(0);                // pence for fixed, % for percent

            // Stripe Connect
            $table->string('stripe_account_id')->nullable();
            $table->boolean('stripe_charges_enabled')->default(false);

            $table->timestamps();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('title')->nullable();      // e.g. "Senior Barber"
            $table->text('bio')->nullable();
            $table->string('avatar_path')->nullable();
            $table->string('color', 7)->default('#6366f1'); // calendar colour
            $table->string('role', 10)->default('staff');   // staff, manager
            $table->boolean('is_active')->default(true);
            $table->boolean('is_bookable')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['shop_id', 'user_id']);
        });

        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('buffer_minutes')->default(0); // clean-up time after the appointment
            $table->unsignedInteger('price');                            // minor units (pence)
            $table->boolean('price_from')->default(false);              // show "from £x"
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('service_staff', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->primary(['service_id', 'staff_id']);
        });

        // Weekly hours. staff_id null = shop opening hours; staff rows override the shop's hours for that staff member.
        Schema::create('working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0 = Sunday … 6 = Saturday
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();

            $table->index(['shop_id', 'staff_id', 'day_of_week']);
        });

        // Holidays, sickness, breaks. staff_id null = whole shop closed.
        Schema::create('time_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->cascadeOnDelete();
            $table->dateTime('starts_at'); // UTC
            $table->dateTime('ends_at');   // UTC
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'starts_at']);
        });

        // Per-shop client list (CRM).
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable(); // internal notes, e.g. "No. 2 on sides"
            $table->boolean('marketing_opt_in')->default(false);
            $table->timestamps();

            $table->unique(['shop_id', 'email']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 12)->unique();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at'); // UTC
            $table->dateTime('ends_at');   // UTC, excludes buffer
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->string('status', 20)->default('confirmed'); // pending_payment, confirmed, completed, cancelled, no_show
            $table->string('source', 20)->default('online');     // online, dashboard, walk_in
            $table->unsignedInteger('price');
            $table->unsignedInteger('deposit_amount')->default(0);
            $table->timestamp('deposit_paid_at')->nullable();
            $table->timestamp('hold_expires_at')->nullable();   // pending_payment slots are released after this
            $table->string('stripe_checkout_session_id')->nullable()->index();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->text('customer_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 20)->nullable();      // customer, shop, system
            $table->string('cancellation_reason')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'starts_at']);
            $table->index(['staff_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('time_off');
        Schema::dropIfExists('working_hours');
        Schema::dropIfExists('service_staff');
        Schema::dropIfExists('services');
        Schema::dropIfExists('service_categories');
        Schema::dropIfExists('staff');
        Schema::dropIfExists('shops');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'is_admin']);
        });
    }
};
