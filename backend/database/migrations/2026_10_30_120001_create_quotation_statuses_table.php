<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quotation_statuses')) {
            return;
        }

        Schema::create('quotation_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name_vi')->unique();
            $table->string('name_en');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_statuses');
    }
};
