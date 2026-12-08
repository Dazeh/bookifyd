<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Clients can add photos (a style they'd like, say) when they book, if the business turns it on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('booking_photos')->default(false);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->json('photos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('photos');
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('booking_photos');
        });
    }
};
