<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // --- cache: lưu cache khi driver database ---
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary(); // Khóa cache
            $table->mediumText('value'); // Giá trị đã serialize
            $table->integer('expiration')->index(); // Unix time hết hạn
        });

        // --- cache_locks: khóa khi dùng atomic lock trên cache ---
        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary(); // Khóa lock
            $table->string('owner'); // Id phiên / owner giữ lock
            $table->integer('expiration')->index(); // Unix time hết hạn lock
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};
