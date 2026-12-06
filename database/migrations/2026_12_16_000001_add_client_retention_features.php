<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keeping clients coming back: "time to book again" emails, verified reviews, waitlists,
 * deposits only for clients who've missed appointments, and syncing team calendars.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->unsignedTinyInteger('rebook_reminder_weeks')->default(0);        // 0 = off
            $table->boolean('review_requests')->default(true);
            $table->boolean('waitlist_enabled')->default(true);
            $table->unsignedTinyInteger('deposit_no_show_threshold')->default(0);    // 0 = everyone pays the deposit
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('review_requested_at')->nullable();
            $table->timestamp('rebook_sent_at')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('emails_opt_out_at')->nullable();   // no follow-up emails (reviews, "book again") from this shop
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('reviewer_name', 60);
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'created_at']);
        });

        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');                       // the shop's local date
            $table->string('name', 120);
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'date']);
        });

        Schema::table('staff', function (Blueprint $table) {
            $table->text('calendar_feed_url')->nullable();        // encrypted: their private calendar address
            $table->timestamp('calendar_synced_at')->nullable();
            $table->string('calendar_sync_error')->nullable();
            $table->string('calendar_token', 40)->nullable()->unique();   // for the feed of their bookings
        });

        Schema::create('calendar_busy_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->dateTime('starts_at');   // UTC
            $table->dateTime('ends_at');
            $table->index(['staff_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_busy_times');
        Schema::table('staff', fn (Blueprint $table) => $table->dropColumn(['calendar_feed_url', 'calendar_synced_at', 'calendar_sync_error', 'calendar_token']));
        Schema::dropIfExists('waitlist_entries');
        Schema::dropIfExists('reviews');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('emails_opt_out_at'));
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['review_requested_at', 'rebook_sent_at']));
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn(['rebook_reminder_weeks', 'review_requests', 'waitlist_enabled', 'deposit_no_show_threshold']));
    }
};
