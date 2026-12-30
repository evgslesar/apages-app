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
        Schema::create('components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vertical_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->enum('type', ['header', 'footer', 'order_form', 'comments', 'custom']);
            $table->longText('html_code');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['vertical_id', 'type', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('components');
    }
};
