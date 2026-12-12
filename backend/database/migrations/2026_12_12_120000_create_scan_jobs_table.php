<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->enum('method', ['photos', 'video']);
            // uploaded -> validating -> reconstructing -> finishing -> review -> approved
            // side exits: capture_rejected, failed, rejected
            $table->string('status', 32)->default('uploaded')->index();
            $table->string('provider', 16);
            $table->string('provider_task_id')->nullable()->index();
            $table->integer('provider_status')->nullable();
            $table->string('work_dir');
            $table->json('quality_report')->nullable();
            $table->json('result_report')->nullable();
            $table->json('corrections')->nullable();
            $table->string('raw_model_path')->nullable();
            $table->string('preview_model_path')->nullable();
            $table->string('failure_reason')->nullable();
            $table->unsignedInteger('polls')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_jobs');
    }
};
