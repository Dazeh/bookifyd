<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A page of its own for each service (/services/skin-fade): a longer write-up, what's included and questions. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->text('details')->nullable()->after('description');
            $table->json('included')->nullable()->after('details');
            $table->json('faq')->nullable()->after('included');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['details', 'included', 'faq']);
        });
    }
};
