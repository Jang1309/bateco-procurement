<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quote_deadline_changes')) {
            return;
        }

        Schema::create('quote_deadline_changes', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 40);
            $table->unsignedBigInteger('entity_id');
            $table->string('field', 64)->default('expired_date');
            $table->string('old_value', 32)->nullable();
            $table->string('new_value', 32)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('reason', 191)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_deadline_changes');
    }
};
