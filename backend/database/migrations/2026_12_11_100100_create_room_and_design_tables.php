<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rooms, openings, designs and placed products.
 * Room dimensions are in centimeters; 3D positions in meters (Unity units).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('room_type');
            $table->decimal('length', 8, 2);
            $table->decimal('width', 8, 2);
            $table->decimal('height', 8, 2);
            $table->string('scan_media_url')->nullable();
            $table->boolean('retain_scan_media')->default(false);
            $table->string('room_model_url')->nullable();
            $table->timestamps();
        });

        Schema::create('room_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->enum('opening_type', ['door', 'window']);
            $table->string('wall_id', 16);
            $table->decimal('position_x', 8, 2);
            $table->decimal('position_y', 8, 2)->default(0);
            $table->decimal('width', 8, 2);
            $table->decimal('height', 8, 2);
            $table->timestamps();
        });

        Schema::create('designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('budget', 12, 2);
            $table->decimal('total_price', 12, 2)->default(0);
            $table->string('design_status', 32)->default('draft');
            $table->timestamps();
        });

        Schema::create('design_store', function (Blueprint $table) {
            $table->foreignId('design_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->primary(['design_id', 'store_id']);
        });

        Schema::create('design_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->decimal('position_x', 8, 3)->default(0);
            $table->decimal('position_y', 8, 3)->default(0);
            $table->decimal('position_z', 8, 3)->default(0);
            $table->decimal('rotation_y', 6, 2)->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price_snapshot', 12, 2);
            $table->timestamps();
        });

        Schema::create('purchase_inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('design_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->decimal('total_price', 12, 2);
            $table->text('message')->nullable();
            $table->enum('status', ['pending', 'contacted', 'confirmed', 'cancelled'])->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('inquiry_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained('purchase_inquiries')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('price_snapshot', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_items');
        Schema::dropIfExists('purchase_inquiries');
        Schema::dropIfExists('design_products');
        Schema::dropIfExists('design_store');
        Schema::dropIfExists('designs');
        Schema::dropIfExists('room_openings');
        Schema::dropIfExists('rooms');
    }
};
