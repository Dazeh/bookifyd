<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extras a shop suggests when a client books a service ("Add a beard trim?").
        Schema::create('service_add_ons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('add_on_id')->constrained('services')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unique(['service_id', 'add_on_id']);
        });

        // Services only offered as an extra, never booked on their own (e.g. "Nail art").
        Schema::table('services', function (Blueprint $table) {
            $table->boolean('is_add_on_only')->default(false);
        });

        // Extras on a booking, done straight after the main service. Name, price and length
        // are copied, so later changes to the service don't rewrite past bookings.
        Schema::create('booking_extras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_extras');
        Schema::table('services', fn (Blueprint $table) => $table->dropColumn('is_add_on_only'));
        Schema::dropIfExists('service_add_ons');
    }
};
