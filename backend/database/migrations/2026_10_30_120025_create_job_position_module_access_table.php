<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('job_position_module_access')) {
            return;
        }

        Schema::create('job_position_module_access', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->string('job_position_id', 100);
            $table->unsignedBigInteger('module_id');
            $table->timestamps();

            $table->unique(
                ['department_id', 'job_position_id', 'module_id'],
                'job_pos_module_access_unique'
            );
            $table->foreign('module_id')->references('id')->on('modules');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_position_module_access');
    }
};
