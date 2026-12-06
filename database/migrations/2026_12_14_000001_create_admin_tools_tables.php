<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The platform admin's tools: timeline and audit log, notes, email log, announcements, reports and more. */
return new class extends Migration
{
    public function up(): void
    {
        // What happened to each shop (and who did it), and every admin action: one list for both.
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();   // null: the system or Stripe
            $table->boolean('by_admin')->default(false)->index();                               // done by a platform admin (the audit log)
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();            // the user it's about
            $table->string('event', 60)->index();
            $table->string('description', 500);
            $table->json('properties')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        // Private notes about a shop or a user, for platform admins only.
        Schema::create('admin_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('shop_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        // Every email sent (or that failed), so support can see what someone was sent and resend it.
        Schema::create('email_log', function (Blueprint $table) {
            $table->id();
            $table->string('notifiable_type')->nullable();     // null: sent straight to an address (a shop's inbox)
            $table->unsignedBigInteger('notifiable_id')->nullable();
            $table->string('to');
            $table->foreignId('shop_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notification');
            $table->string('subject')->nullable();
            $table->string('status', 10);                       // sent | failed
            $table->text('error')->nullable();
            $table->longText('payload')->nullable();            // the notification, to resend it
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['notifiable_type', 'notifiable_id']);
        });

        // Banners in shop dashboards.
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('body')->nullable();
            $table->string('level', 10)->default('info');       // info | success | warning
            $table->string('audience', 20)->default('everyone'); // everyone | owners | trialing | active
            $table->string('link_url')->nullable();
            $table->string('link_text', 60)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // "Report this business" from shop websites.
        Schema::create('shop_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 30);
            $table->text('details');
            $table->string('reporter_name')->nullable();
            $table->string('reporter_email')->nullable();
            $table->string('status', 10)->default('open');      // open | resolved
            $table->string('resolution', 500)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        // Emails to shop owners from the admin area.
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->text('body');
            $table->string('audience', 20);
            $table->unsignedInteger('recipients')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        // One row a day, so revenue and subscriber numbers have a history.
        Schema::create('platform_stats_daily', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->unsignedInteger('mrr')->nullable();          // minor units
            $table->unsignedInteger('active')->default(0);
            $table->unsignedInteger('trialing')->default(0);
            $table->unsignedInteger('grace')->default(0);
            $table->unsignedInteger('shops')->default(0);
            $table->unsignedInteger('live_shops')->default(0);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('admin_role', 10)->nullable();        // owner (or null) | support; only matters with is_admin
            $table->timestamp('email_opt_out_at')->nullable();   // unsubscribed from platform updates
        });

        Schema::table('shops', function (Blueprint $table) {
            $table->timestamp('site_reviewed_at')->nullable();   // an admin last looked over the website
            $table->timestamp('canceled_at')->nullable();
            $table->string('cancel_reason', 40)->nullable();     // Stripe's cancellation feedback
            $table->string('cancel_comment', 500)->nullable();
            $table->timestamp('nudged_at')->nullable();          // sent the "finish setting up" email
        });
    }

    public function down(): void
    {
        Schema::table('shops', fn (Blueprint $table) => $table->dropColumn(['site_reviewed_at', 'canceled_at', 'cancel_reason', 'cancel_comment', 'nudged_at']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['admin_role', 'email_opt_out_at']));

        foreach (['platform_stats_daily', 'broadcasts', 'shop_reports', 'announcements', 'email_log', 'admin_notes', 'activity_log'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
