<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('tagline', 120)->nullable()->after('description');
            $table->string('brand_color', 7)->nullable()->after('cover_path');
            $table->string('instagram_url')->nullable()->after('email');
            $table->string('facebook_url')->nullable()->after('instagram_url');
            $table->string('tiktok_url')->nullable()->after('facebook_url');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['tagline', 'brand_color', 'instagram_url', 'facebook_url', 'tiktok_url']);
        });
    }
};
