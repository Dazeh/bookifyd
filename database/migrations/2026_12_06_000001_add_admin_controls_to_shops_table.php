<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // Set by platform admins only.
            $table->boolean('billing_exempt')->default(false);       // free account: never asked to subscribe
            $table->timestamp('suspended_at')->nullable();            // admin pause: site down, dashboard locked
            $table->string('suspension_reason', 500)->nullable();     // shown to the owner
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['billing_exempt', 'suspended_at', 'suspension_reason']);
        });
    }
};
