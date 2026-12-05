<?php

use App\Models\ImportBatch;
use App\Services\Inventory\InventoryImportBatchStore;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$id = (int) ($argv[1] ?? 0);
$mode = (string) ($argv[2] ?? '');
$out = (string) ($argv[3] ?? '');

if ($mode === 'hold') {
    DB::connection('procurement')->beginTransaction();
    ImportBatch::query()->whereKey($id)->lockForUpdate()->first();
    file_put_contents($out, 'held');
    sleep(25);
    DB::connection('procurement')->rollBack();
    exit(0);
}

$started = microtime(true);
$result = app(InventoryImportBatchStore::class)->claim(
    $id,
    'inventory_items',
    ['queued', 'processing'],
    'processing',
);
file_put_contents($out, json_encode([
    'state' => $result['state'],
    'elapsed' => microtime(true) - $started,
    'token' => $result['token'],
]));
