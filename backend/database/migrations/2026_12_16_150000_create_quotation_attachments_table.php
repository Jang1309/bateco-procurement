<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'procurement';

    public function up(): void
    {
        Schema::connection(self::CONNECTION)->create('quotation_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_id')->constrained('quotations')->cascadeOnDelete();
            $table->string('original_name', 255);
            $table->string('file_path', 255);
            $table->unsignedBigInteger('file_size');
            $table->unsignedBigInteger('uploaded_by_user_id');
            $table->timestamps();
            $table->index('quotation_id');
        });
    }

    public function down(): void
    {
        Schema::connection(self::CONNECTION)->dropIfExists('quotation_attachments');
    }
};
