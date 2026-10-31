<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotations')) {
            return;
        }

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_request_id')->index();
            $table->string('biz_doc_id_qr', 64);
            $table->date('expired_date')->nullable();
            $table->unsignedBigInteger('status_id')->index();
            $table->unsignedBigInteger('responder')->nullable()->index();
            $table->timestamps();

            $table->foreign('quotation_request_id')->references('id')->on('quotation_requests');
            $table->foreign('status_id')->references('id')->on('quotation_statuses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
