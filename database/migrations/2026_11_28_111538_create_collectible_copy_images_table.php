<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collectible_copy_images', function (Blueprint $table) {
            $table->id();

            $table->foreignId('collectible_copy_id')
                ->constrained('collectible_copies')
                ->cascadeOnDelete();

            $table->string('path');
            $table->string('image_type')->default('front');
            $table->string('alt_text')->nullable();
            $table->boolean('is_primary')->default(false);

            $table->timestamps();

            $table->index(['collectible_copy_id', 'image_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collectible_copy_images');
    }
};
