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
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_id')->constrained()->restrictOnDelete();
            $table->foreignId('offer_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('phone', 32);
            $table->ipAddress('ip')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('subid')->nullable()->index();
            $table->json('extra_data')->nullable();
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->string('external_id')->nullable();
            $table->json('network_response')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
            $table->index('landing_id');
            $table->index('offer_id');
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
