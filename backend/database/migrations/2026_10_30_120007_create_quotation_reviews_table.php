<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_reviews')) {
            return;
        }

        Schema::create('quotation_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->unsignedBigInteger('quotation_request_id')->index();
            $table->string('biz_doc_id_qc', 64)->nullable();
            $table->unsignedBigInteger('submission_generation')->default(0);
            $table->text('qc_content_snapshot')->nullable();
            $table->unsignedBigInteger('selection_revision')->default(0);
            $table->string('active_op', 16)->nullable();
            $table->string('active_op_token', 64)->nullable();
            $table->unsignedBigInteger('active_op_actor_user_id')->nullable();
            $table->unsignedBigInteger('active_op_outbox_id')->nullable();
            $table->dateTime('active_op_started_at')->nullable();
            $table->text('active_op_payload')->nullable();
            $table->unsignedBigInteger('status_id')->index();
            $table->unsignedBigInteger('created_by_user_id')->index();
            $table->text('ai_summary')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['active_op', 'active_op_started_at'], 'qr_reviews_active_op_idx');
            $table->index('created_at');
            $table->foreign('quotation_request_id')->references('id')->on('quotation_requests');
            $table->foreign('status_id')->references('id')->on('quotation_statuses');
        });

        DB::statement(
            'CREATE UNIQUE INDEX qr_reviews_biz_doc_id_qc_uidx ON quotation_reviews (biz_doc_id_qc) WHERE biz_doc_id_qc IS NOT NULL'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_reviews');
    }
};
