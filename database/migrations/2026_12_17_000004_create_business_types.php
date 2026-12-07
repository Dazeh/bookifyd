<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Types of business (Barbershop, Nail salon...), managed by platform admins. Shops keep the key in shops.business_type. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();          // what shops.business_type holds; never changes
            $table->string('name', 60);                   // "Nail salon"
            $table->string('plural', 60);                 // "Nail salons", for browsing
            $table->string('staff_noun', 40)->default('stylist');   // "nail technician": job titles and booking wording
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);  // hidden: not offered to new businesses or in search filters
            $table->timestamps();
        });

        $now = now();
        DB::table('business_types')->insert(array_map(fn ($row, $i) => [
            'key' => $row[0], 'name' => $row[1], 'plural' => $row[2], 'staff_noun' => $row[3],
            'sort_order' => $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], $rows = [
            ['barber', 'Barbershop', 'Barbershops', 'barber'],
            ['hair_salon', 'Hair salon', 'Hair salons', 'stylist'],
            ['nail_salon', 'Nail salon', 'Nail salons', 'nail technician'],
            ['unisex', 'Unisex salon', 'Unisex salons', 'stylist'],
            ['beauty', 'Beauty & grooming', 'Beauty & grooming', 'therapist'],
        ], array_keys($rows)));
    }

    public function down(): void
    {
        Schema::dropIfExists('business_types');
    }
};
