<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- jobs: hàng đợi queue (driver database) ---
        Schema::create('jobs', function (Blueprint $table) {
            $table->id(); // ID job
            $table->string('queue')->index(); // Tên queue
            $table->longText('payload'); // Job đã serialize (class + data)
            $table->unsignedTinyInteger('attempts'); // Số lần đã thử chạy
            $table->unsignedInteger('reserved_at')->nullable(); // Unix time worker “giữ” job
            $table->unsignedInteger('available_at'); // Unix time được phép chạy
            $table->unsignedInteger('created_at'); // Unix time tạo job
        });

        // --- job_batches: theo dõi batch nhiều job ---
        Schema::create('job_batches', function (Blueprint $table) {
            $table->string('id')->primary(); // ID batch
            $table->string('name'); // Tên batch (hiển thị / debug)
            $table->integer('total_jobs'); // Tổng số job trong batch
            $table->integer('pending_jobs'); // Số job chưa xong
            $table->integer('failed_jobs'); // Số job lỗi
            $table->longText('failed_job_ids'); // Danh sách id job lỗi
            $table->mediumText('options')->nullable(); // Tuỳ chọn batch (serialize)
            $table->integer('cancelled_at')->nullable(); // Unix time hủy batch
            $table->integer('created_at'); // Unix time tạo batch
            $table->integer('finished_at')->nullable(); // Unix time batch hoàn tất
        });

        // --- failed_jobs: job chạy lỗi sau hết retry ---
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id(); // ID bản ghi failed
            $table->string('uuid')->unique(); // UUID job (unique)
            $table->text('connection'); // Tên connection queue
            $table->text('queue'); // Tên queue
            $table->longText('payload'); // Payload lúc lỗi
            $table->longText('exception'); // Stack trace / message
            $table->timestamp('failed_at')->useCurrent(); // Thời điểm ghi nhận lỗi
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('failed_jobs');
    }
};
