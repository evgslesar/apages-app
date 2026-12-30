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
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vertical_id')->constrained()->restrictOnDelete();
            $table->foreignId('affiliate_network_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('product_name');
            $table->string('geo', 2);
            $table->string('language', 10);
            $table->string('currency', 3);
            $table->decimal('price_old', 12, 2)->default(0);
            $table->decimal('price_new', 12, 2)->default(0);
            $table->json('network_config')->nullable();
            $table->longText('head_scripts')->nullable();
            $table->longText('body_scripts')->nullable();
            $table->longText('thanks_scripts')->nullable();
            $table->timestamps();
            $table->index('vertical_id');
            $table->index('affiliate_network_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};
