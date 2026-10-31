<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_review_criteria')) {
            return;
        }

        Schema::create('quotation_review_criteria', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('prompt');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_review_criteria');
    }
};
