<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_requests')) {
            return;
        }

        Schema::create('quotation_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->date('request_date')->nullable();
            $table->date('expired_date')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->unsignedBigInteger('status_id');
            $table->unsignedBigInteger('created_by_user_id');
            $table->unsignedBigInteger('person_in_charge_user_id')->index();
            $table->timestamps();

            $table->index('status_id');
            $table->foreign('status_id')->references('id')->on('quotation_statuses');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_requests');
    }
};
