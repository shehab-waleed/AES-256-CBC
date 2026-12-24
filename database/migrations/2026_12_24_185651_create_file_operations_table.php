<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('operation');
            $table->string('status')->index();
            $table->string('original_name');
            $table->unsignedBigInteger('original_size');
            $table->string('original_extension')->nullable();
            $table->string('output_name');
            $table->string('input_path');
            $table->string('output_path')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_operations');
    }
};
