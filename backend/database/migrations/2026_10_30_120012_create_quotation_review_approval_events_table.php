<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_review_approval_events')) {
            return;
        }

        Schema::create('quotation_review_approval_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_review_id');
            $table->unsignedBigInteger('submission_generation')->default(0);
            $table->unsignedTinyInteger('level');
            $table->string('action', 16);
            $table->string('intent_status', 16)->default('applied');
            $table->unsignedBigInteger('outbox_id')->nullable();
            $table->dateTime('notified_at')->nullable();
            $table->unsignedBigInteger('actor_user_id');
            $table->integer('actor_employee_id')->nullable();
            $table->smallInteger('qc_status_before')->nullable();
            $table->smallInteger('qc_status_after')->nullable();
            $table->string('reason', 1000)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(
                ['quotation_review_id', 'submission_generation', 'level', 'action'],
                'qr_approval_events_round_idx'
            );
            $table->index(
                ['quotation_review_id', 'level', 'created_at'],
                'qr_approval_events_review_level_idx'
            );
            $table->index(
                ['quotation_review_id', 'action'],
                'qr_approval_events_review_action_idx'
            );
        });

        DB::statement(
            "CREATE UNIQUE INDEX qr_approval_events_round_action_uidx
                ON quotation_review_approval_events (quotation_review_id, submission_generation, level, action)
                WHERE intent_status IN (N'pending', N'applied')"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_review_approval_events');
    }
};
