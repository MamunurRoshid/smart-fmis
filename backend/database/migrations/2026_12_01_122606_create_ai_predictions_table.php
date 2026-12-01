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
        Schema::create('ai_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('economic_code_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model_type');                     // forecast | risk | anomaly
            $table->smallInteger('month_id')->nullable();
            $table->string('predicted_month')->nullable();
            $table->decimal('predicted_value', 18, 2)->default(0);
            $table->string('risk_level', 10)->nullable();      // LOW | MEDIUM | HIGH
            $table->decimal('confidence', 10, 2)->default(0);
            $table->json('input_snapshot')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_predictions');
    }
};
