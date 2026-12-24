<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Scans can also start from the merchant's questionnaire (method "form"), without photos. */
    public function up(): void
    {
        Schema::table('scan_jobs', function (Blueprint $table) {
            $table->string('method', 16)->change();
        });
    }

    public function down(): void
    {
        Schema::table('scan_jobs', function (Blueprint $table) {
            $table->enum('method', ['photos', 'video'])->change();
        });
    }
};
