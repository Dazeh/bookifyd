<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A shop's website on its own domain (www.jossbarbers.co.uk), as well as its subdomain. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('custom_domain', 253)->nullable()->unique();
            $table->timestamp('custom_domain_verified_at')->nullable();   // set once it points here and its certificate is live
            $table->string('custom_domain_cf_id', 64)->nullable();        // its custom hostname in Cloudflare for SaaS
            $table->timestamp('custom_domain_checked_at')->nullable();
            $table->string('custom_domain_error', 255)->nullable();       // why the last check failed, for the owner
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropUnique(['custom_domain']);
            $table->dropColumn(['custom_domain', 'custom_domain_verified_at', 'custom_domain_cf_id', 'custom_domain_checked_at', 'custom_domain_error']);
        });
    }
};
