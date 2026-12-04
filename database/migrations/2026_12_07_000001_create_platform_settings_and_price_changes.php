<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform-wide settings an admin can change without editing .env (e.g. current prices).
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Every change to the subscription prices, and its roll-out to existing subscribers.
        Schema::create('price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('base_price_id');
            $table->string('extra_price_id');
            $table->unsignedInteger('base_amount');
            $table->unsignedInteger('extra_amount');
            $table->unsignedInteger('previous_base_amount')->nullable();
            $table->unsignedInteger('previous_extra_amount')->nullable();
            $table->string('currency', 3);
            $table->string('applies_to', 10);                  // new | everyone
            $table->timestamp('effective_at')->nullable();      // when existing subscribers move (applies_to = everyone)
            $table->json('notified_shop_ids')->nullable();      // the subscribers told about it, who move on effective_at
            $table->timestamp('applied_at')->nullable();
            $table->unsignedInteger('moved_count')->nullable();
            $table->timestamps();
        });

        // The prices each shop's own subscription is on (shops can stay on older prices).
        Schema::table('shops', function (Blueprint $table) {
            $table->unsignedInteger('plan_base_amount')->nullable();
            $table->unsignedInteger('plan_extra_amount')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn(['plan_base_amount', 'plan_extra_amount']));
        Schema::dropIfExists('price_changes');
        Schema::dropIfExists('platform_settings');
    }
};
