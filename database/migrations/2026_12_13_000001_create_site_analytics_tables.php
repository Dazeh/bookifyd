<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per visit or booking step on a shop's website. No cookies, no IP addresses:
        // "visitor" is a hash that changes every day (see App\Services\SiteAnalytics).
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8);                 // view, start (picked a service), book
            $table->char('visitor', 16);
            $table->string('source', 40)->nullable();  // Instagram, Google, Direct...
            $table->string('device', 8)->nullable();   // mobile, tablet, desktop
            $table->char('country', 2)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['shop_id', 'created_at']);
        });

        // Daily totals, kept after the raw visits are cleared out.
        Schema::create('site_stats_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->date('date');                       // in the shop's time zone
            $table->string('dimension', 8);             // all, source, device, country
            $table->string('value', 40)->default('');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('visitors')->default(0);
            $table->unsignedInteger('starts')->default(0);
            $table->unsignedInteger('books')->default(0);

            $table->unique(['shop_id', 'date', 'dimension', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_stats_daily');
        Schema::dropIfExists('site_visits');
    }
};
