<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Examples of work done for a service: an ordered list of public-disk image paths. */
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->json('photos')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('photos');
        });
    }
};
