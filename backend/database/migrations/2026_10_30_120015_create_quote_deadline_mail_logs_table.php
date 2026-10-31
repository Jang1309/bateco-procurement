<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quote_deadline_mail_logs')) {
            return;
        }

        Schema::create('quote_deadline_mail_logs', function (Blueprint $table) {
            $table->id();
            $table->string('mail_key', 80);
            $table->unsignedBigInteger('quotation_id')->default(0);
            $table->unsignedBigInteger('quotation_item_id')->default(0);
            $table->unsignedBigInteger('quotation_request_id')->nullable();
            $table->unsignedBigInteger('recipient_user_id');
            $table->date('deadline_date');
            $table->string('status', 20)->default('claimed');
            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('sent_at')->useCurrent();
            $table->dateTime('failed_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedTinyInteger('attempt_count')->default(0);

            $table->unique(
                ['mail_key', 'quotation_id', 'quotation_item_id', 'recipient_user_id', 'deadline_date'],
                'quote_deadline_mail_logs_unique'
            );
            $table->index(['mail_key', 'deadline_date']);
            $table->index(['status', 'mail_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_deadline_mail_logs');
    }
};
