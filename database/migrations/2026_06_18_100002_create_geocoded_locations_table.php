<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geocoded_locations', function (Blueprint $table) {
            $table->id();
            // Coordinates rounded to 3 dp (~110m) so nearby events share a cache row.
            $table->decimal('lat', 10, 3);
            $table->decimal('lng', 10, 3);
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->string('display_name')->nullable();
            $table->string('timezone')->nullable();
            $table->string('source')->default('offline'); // offline | nominatim
            $table->timestamps();

            $table->unique(['lat', 'lng']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geocoded_locations');
    }
};
