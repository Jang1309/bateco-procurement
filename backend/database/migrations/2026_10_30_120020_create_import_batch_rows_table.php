<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('import_batch_rows')) {
            return;
        }

        Schema::create('import_batch_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('import_batch_id')->index();
            $table->integer('sheet_index')->default(0);
            $table->string('sheet_name', 150)->nullable();
            $table->unsignedBigInteger('row_number');
            $table->string('row_type', 30)->default('detail')->index();
            $table->char('row_hash', 64)->nullable()->index();
            $table->text('raw_data')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->timestamps();

            $table->unique(['import_batch_id', 'sheet_index', 'row_number'], 'uq_import_rows_batch_sheet_row');
            $table->index(['import_batch_id', 'status'], 'idx_import_rows_batch_status');
            $table->index(['import_batch_id', 'row_type'], 'idx_import_rows_batch_type');
            $table->foreign('import_batch_id')->references('id')->on('import_batches');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batch_rows');
    }
};
