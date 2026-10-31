<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('import_batch_errors')) {
            return;
        }

        Schema::create('import_batch_errors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('import_batch_id')->index();
            $table->unsignedBigInteger('import_batch_row_id')->nullable()->index();
            $table->unsignedBigInteger('row_number')->nullable();
            $table->string('attribute', 100)->nullable();
            $table->string('column_name', 150)->nullable();
            $table->string('error_code', 100)->nullable();
            $table->string('severity', 20)->default('error');
            $table->text('message');
            $table->text('value')->nullable();
            $table->timestamps();

            $table->index(['import_batch_id', 'row_number'], 'idx_import_errors_batch_row');
            $table->foreign('import_batch_id')->references('id')->on('import_batches');
            $table->foreign('import_batch_row_id')->references('id')->on('import_batch_rows');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batch_errors');
    }
};
