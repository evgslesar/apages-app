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
        Schema::create('landings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->restrictOnDelete();
            $table->foreignId('story_id')->constrained()->restrictOnDelete();
            $table->json('components_map')->nullable();
            $table->string('slug')->unique();
            $table->string('domain')->nullable()->unique();
            $table->boolean('obfuscation_enabled')->default(false);
            $table->string('obfuscation_seed', 64)->nullable();
            $table->timestamp('compiled_at')->nullable();
            $table->enum('loading_mode', ['instant', 'chunks_interaction', 'chunks_timer', 'whitepage_swap'])->default('instant');
            $table->foreignId('whitepage_story_id')->nullable()->constrained('stories')->restrictOnDelete();
            $table->json('loading_config')->nullable();
            $table->timestamps();
            $table->index('offer_id');
            $table->index('story_id');
            $table->index('whitepage_story_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('landings');
    }
};
