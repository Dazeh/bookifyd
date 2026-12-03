<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            // Website builder: template, brand colour and ordered sections. See App\Support\ShopSite.
            $table->json('site')->nullable()->after('brand_color');        // what visitors see
            $table->json('site_draft')->nullable()->after('site');         // what the owner is editing
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn(['site', 'site_draft']);
        });
    }
};
