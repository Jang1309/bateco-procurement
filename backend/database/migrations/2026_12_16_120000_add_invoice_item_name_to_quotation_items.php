<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'procurement';

    public function up(): void
    {
        Schema::connection(self::CONNECTION)->table('quotation_items', function (Blueprint $table): void {
            $table->string('invoice_item_name', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection(self::CONNECTION)->table('quotation_items', function (Blueprint $table): void {
            $table->dropColumn('invoice_item_name');
        });
    }
};
