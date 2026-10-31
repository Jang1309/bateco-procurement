<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_request_items')) {
            return;
        }

        Schema::create('quotation_request_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_request_id')->index();
            $table->text('arr_row_id_pr');
            $table->unsignedBigInteger('status_id')->index();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->foreign('quotation_request_id')
                ->references('id')->on('quotation_requests')
                ->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreign('status_id')->references('id')->on('quotation_statuses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_request_items');
    }
};
