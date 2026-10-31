<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_review_candidates')) {
            return;
        }

        Schema::create('quotation_review_candidates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_review_item_id')->index();
            $table->unsignedBigInteger('quotation_item_id')->index();
            $table->decimal('score', 5, 2)->nullable();
            $table->integer('rank')->nullable()->index();
            $table->text('evaluation_reason')->nullable();
            $table->text('analysis')->nullable();
            $table->timestamps();

            $table->unique(['quotation_review_item_id', 'quotation_item_id'], 'qrv_candidate_review_item_unique');
            $table->foreign('quotation_review_item_id')
                ->references('id')->on('quotation_review_items')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('quotation_item_id')->references('id')->on('quotation_items');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_review_candidates');
    }
};
