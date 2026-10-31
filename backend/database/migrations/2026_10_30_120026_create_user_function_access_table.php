<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_function_access')) {
            return;
        }

        Schema::create('user_function_access', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('function_id');
            $table->timestamps();

            $table->unique(['user_id', 'function_id'], 'user_function_access_unique');
            $table->foreign('function_id')->references('id')->on('module_functions');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_function_access');
    }
};
