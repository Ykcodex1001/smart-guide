<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            // manual | roomplan (iOS LiDAR scan) | floor_plan (AR measurement or drawn plan)
            $table->string('capture_source', 16)->default('manual')->after('room_type');
            $table->string('wall_color', 7)->nullable()->after('height');
            $table->json('wall_colors')->nullable()->after('wall_color'); // per wall: {"north": "#e8e2d8", ...}
            $table->string('floor_color', 7)->nullable()->after('wall_colors');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn(['capture_source', 'wall_color', 'wall_colors', 'floor_color']);
        });
    }
};
