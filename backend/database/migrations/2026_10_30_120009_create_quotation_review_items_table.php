<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_review_items')) {
            return;
        }

        Schema::create('quotation_review_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_review_id')->index();
            $table->unsignedBigInteger('quotation_request_item_id')->index();
            $table->unsignedBigInteger('recommended_quotation_item_id')->nullable()->index();
            $table->text('recommendation_reason')->nullable();
            $table->unsignedBigInteger('selected_quotation_item_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['quotation_review_id', 'quotation_request_item_id'], 'qrv_item_review_request_unique');
            $table->foreign('quotation_review_id')
                ->references('id')->on('quotation_reviews')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('quotation_request_item_id')->references('id')->on('quotation_request_items');
            $table->foreign('recommended_quotation_item_id')->references('id')->on('quotation_items');
            $table->foreign('selected_quotation_item_id')->references('id')->on('quotation_items');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_review_items');
    }
};
