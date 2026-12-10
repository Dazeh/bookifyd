<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // A copy of the discount on their subscription in Stripe, e.g. "20% off for 6 months".
            $table->string('discount_label')->nullable()->after('plan_extra_amount');
            $table->timestamp('discount_ends_at')->nullable()->after('discount_label');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['discount_label', 'discount_ends_at']);
        });
    }
};
