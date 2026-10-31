<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_items')) {
            return;
        }

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_id')->index();
            $table->unsignedBigInteger('quotation_request_item_id')->index();
            $table->string('row_id_qr', 64);
            $table->unsignedBigInteger('status_id')->index();
            $table->integer('lead_time_days')->nullable();
            $table->string('origin', 2)->nullable();
            $table->string('manufacturer', 500)->nullable();
            $table->timestamps();

            $table->unique(['quotation_id', 'quotation_request_item_id'], 'quotation_items_quotation_line_unique');
            $table->foreign('quotation_id')
                ->references('id')->on('quotations')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('quotation_request_item_id')
                ->references('id')->on('quotation_request_items')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('status_id')->references('id')->on('quotation_statuses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_items');
    }
};
