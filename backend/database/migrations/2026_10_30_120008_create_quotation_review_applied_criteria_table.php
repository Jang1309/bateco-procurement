<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_review_applied_criteria')) {
            return;
        }

        Schema::create('quotation_review_applied_criteria', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_review_id')->index();
            $table->unsignedBigInteger('criterion_id')->index();
            $table->string('criterion_name')->nullable();
            $table->text('criterion_snapshot')->nullable();
            $table->timestamps();

            $table->unique(['quotation_review_id', 'criterion_id'], 'qrv_criteria_review_criterion_unique');
            $table->foreign('quotation_review_id')
                ->references('id')->on('quotation_reviews')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('criterion_id')->references('id')->on('quotation_review_criteria');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_review_applied_criteria');
    }
};
