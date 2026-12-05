<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'procurement';

    public function up(): void
    {
        $schema = Schema::connection(self::CONNECTION);
        if (! $schema->hasTable('import_batches') || $schema->hasColumn('import_batches', 'inventory_session_id')) {
            return;
        }

        $schema->table('import_batches', function (Blueprint $table): void {
            $table->unsignedBigInteger('inventory_session_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(self::CONNECTION);
        if (! $schema->hasColumn('import_batches', 'inventory_session_id')) {
            return;
        }

        $schema->table('import_batches', function (Blueprint $table): void {
            $table->dropColumn('inventory_session_id');
        });
    }
};
