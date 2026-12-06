<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Text message reminders (Twilio): a log of every text, and the switches that control them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to', 20)->nullable();          // cleared after SmsLog::KEEP_DETAILS_DAYS
            $table->text('body')->nullable();              // likewise
            $table->unsignedTinyInteger('segments')->default(1);
            $table->string('status', 20);                  // sent, delivered, failed, undelivered, over_limit
            $table->string('provider_id', 64)->nullable()->index();
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'created_at']);
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('sms_allowed')->default(false);     // admin: this shop may text (when texts are on for chosen shops)
            $table->boolean('sms_reminders')->default(true);    // the shop's own choice
            $table->string('sms_sender', 11)->nullable();       // the name texts come from; defaults to the shop's name
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->boolean('text_reminder')->default(true);    // the client can untick "Text me a reminder"
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('text_reminder'));
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn(['sms_allowed', 'sms_reminders', 'sms_sender']));
        Schema::dropIfExists('sms_log');
    }
};
