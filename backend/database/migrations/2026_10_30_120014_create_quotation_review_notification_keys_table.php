<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_review_notification_keys')) {
            return;
        }

        Schema::create('quotation_review_notification_keys', function (Blueprint $table) {
            $table->id();
            $table->string('notification_key', 191)->unique('qr_notify_key_uidx');
            $table->unsignedBigInteger('quotation_review_id');
            $table->unsignedBigInteger('submission_generation')->default(0);
            $table->string('event_type', 64);
            $table->dateTime('dispatched_at')->nullable();
            $table->timestamps();

            $table->index(['quotation_review_id', 'event_type'], 'qr_notify_review_event_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_review_notification_keys');
    }
};
