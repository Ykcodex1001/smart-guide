<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Description of the piece read from its photos by Claude (photo -> 3D scans). */
    public function up(): void
    {
        Schema::table('scan_jobs', function (Blueprint $table) {
            $table->json('ai_spec')->nullable()->after('quality_report');
        });
    }

    public function down(): void
    {
        Schema::table('scan_jobs', function (Blueprint $table) {
            $table->dropColumn('ai_spec');
        });
    }
};
