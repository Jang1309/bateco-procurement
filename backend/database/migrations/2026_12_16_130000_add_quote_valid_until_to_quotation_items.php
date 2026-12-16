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
            $table->date('quote_valid_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection(self::CONNECTION)->table('quotation_items', function (Blueprint $table): void {
            $table->dropColumn('quote_valid_until');
        });
    }
};
