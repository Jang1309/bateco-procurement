<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quote_estimated_date_sync_outbox')) {
            return;
        }

        Schema::create('quote_estimated_date_sync_outbox', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_item_id')->index();
            $table->string('row_id_qr', 64);
            $table->string('old_value', 32)->nullable();
            $table->string('new_value', 32)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('status', 32)->default('pending_audit');
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_estimated_date_sync_outbox');
    }
};
