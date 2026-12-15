<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Photorealistic render of a design (Blender Cycles, render/render_design.py). */
    public function up(): void
    {
        Schema::table('designs', function (Blueprint $table) {
            $table->string('render_status', 16)->nullable()->after('design_status'); // queued|rendering|done|failed
            $table->string('render_path')->nullable()->after('render_status');
            $table->string('render_error')->nullable()->after('render_path');
            $table->timestamp('rendered_at')->nullable()->after('render_error');
        });
    }

    public function down(): void
    {
        Schema::table('designs', function (Blueprint $table) {
            $table->dropColumn(['render_status', 'render_path', 'render_error', 'rendered_at']);
        });
    }
};
