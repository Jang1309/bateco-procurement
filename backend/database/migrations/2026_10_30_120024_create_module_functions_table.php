<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('module_functions')) {
            return;
        }

        Schema::create('module_functions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('module_id');
            $table->string('code', 64);
            $table->string('name_vi');
            $table->string('name_en');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['module_id', 'code']);
            $table->foreign('module_id')->references('id')->on('modules');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_functions');
    }
};
