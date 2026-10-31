<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_review_comparisons')) {
            return;
        }

        Schema::create('quotation_review_comparisons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_review_item_id')->index();
            $table->unsignedBigInteger('compared_quotation_item_id')->index();
            $table->text('comparison_details')->nullable();
            $table->timestamps();

            $table->unique(['quotation_review_item_id', 'compared_quotation_item_id'], 'qrv_comparison_review_compared_unique');
            $table->foreign('quotation_review_item_id')
                ->references('id')->on('quotation_review_items')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('compared_quotation_item_id')->references('id')->on('quotation_items');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_review_comparisons');
    }
};
