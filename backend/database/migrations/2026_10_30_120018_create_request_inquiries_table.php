<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('request_inquiries')) {
            return;
        }

        Schema::create('request_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('biz_doc_id_pr', 64)->unique();
            $table->boolean('is_sent_mail')->default(false)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_inquiries');
    }
};
