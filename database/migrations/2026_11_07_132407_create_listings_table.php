<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('make_id')->constrained()->restrictOnDelete();
            $table->foreignId('car_model_id')->constrained()->restrictOnDelete();
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('production_year');
            $table->unsignedInteger('mileage');
            $table->unsignedBigInteger('price_cents');
            $table->string('fuel_type');
            $table->string('transmission');
            $table->string('body_type');
            $table->unsignedSmallInteger('engine_power_kw')->nullable();
            $table->unsignedInteger('engine_capacity_cc')->nullable();
            $table->string('condition');
            $table->text('description');
            $table->string('region');
            $table->string('contact_phone');
            $table->string('vin')->nullable()->index();
            $table->date('technical_inspection_valid_until')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('price_changed_at')->nullable();
            $table->timestamps();

            $table->index(['make_id', 'car_model_id', 'status', 'production_year', 'mileage'], 'listings_comparables_index');
            $table->index(['status', 'published_at']);
            $table->index(['seller_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
