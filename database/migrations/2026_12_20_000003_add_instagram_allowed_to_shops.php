<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Admin: this shop may connect Instagram (while the connection is on for chosen shops only). */
    public function up(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->boolean('instagram_allowed')->default(false)->after('sms_allowed');
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('instagram_allowed');
        });
    }
};
