<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quote_review_qc_sync_outbox')) {
            return;
        }

        Schema::create('quote_review_qc_sync_outbox', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_review_id');
            $table->unsignedBigInteger('submission_generation')->nullable();
            $table->string('operation', 32);
            $table->string('status', 32)->default('pending');
            $table->unsignedBigInteger('generation')->default(1);
            $table->string('active_slot', 80)->nullable();
            $table->string('biz_doc_id_qc', 64)->nullable();
            $table->smallInteger('expected_doc_status')->nullable();
            $table->smallInteger('target_doc_status')->nullable();
            $table->integer('retry_count')->default(0);
            $table->string('last_error', 1000)->nullable();
            $table->string('ops_owner', 64)->nullable();
            $table->dateTime('ops_sla_at')->nullable();
            $table->dateTime('ops_alerted_at')->nullable();
            $table->dateTime('ops_resolved_at')->nullable();
            $table->unsignedBigInteger('ops_resolved_by_user_id')->nullable();
            $table->string('ops_resolution_note', 1000)->nullable();
            $table->text('payload')->nullable();
            $table->timestamps();

            $table->index(['status', 'id'], 'qr_qc_outbox_status_id_idx');
            $table->index(['quotation_review_id', 'operation'], 'qr_qc_outbox_review_op_idx');
            $table->index(['status', 'ops_sla_at'], 'qr_qc_outbox_needs_ops_sla_idx');
        });

        DB::statement(
            'CREATE UNIQUE INDEX qr_qc_outbox_active_slot_uidx ON quote_review_qc_sync_outbox (active_slot) WHERE active_slot IS NOT NULL'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_review_qc_sync_outbox');
    }
};
