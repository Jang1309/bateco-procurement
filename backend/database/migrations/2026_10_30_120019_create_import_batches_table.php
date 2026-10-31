<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('import_batches')) {
            return;
        }

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('import_type', 80)->index();
            $table->string('original_file_name');
            $table->string('disk', 30)->default('local');
            $table->string('file_path', 500);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->char('file_hash', 64)->nullable()->index();
            $table->string('detected_format', 80)->nullable()->index();
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedBigInteger('total_rows')->default(0);
            $table->unsignedBigInteger('processed_rows')->default(0);
            $table->unsignedBigInteger('success_rows')->default(0);
            $table->unsignedBigInteger('failed_rows')->default(0);
            $table->unsignedBigInteger('skipped_rows')->default(0);
            $table->integer('chunk_size')->default(1000);
            $table->text('options')->nullable();
            $table->text('error_message')->nullable();
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at'], 'idx_import_batches_user_created');
            $table->index(['import_type', 'status'], 'idx_import_batches_type_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
