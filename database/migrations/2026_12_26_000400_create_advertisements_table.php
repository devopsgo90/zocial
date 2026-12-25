<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // TASK-236: advertisement creational table (plan B.2/B.6). Soft deletes
        // keep rows and their daily stats for reporting. The composite index
        // serves the delivery query: placement + active + schedule window.
        Schema::create('advertisements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('format', 20);
            $table->string('placement', 30);
            $table->string('media_path');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('destination_url', 2048);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(
                ['placement', 'is_active', 'starts_at', 'ends_at'],
                'advertisements_placement_active_starts_ends_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisements');
    }
};