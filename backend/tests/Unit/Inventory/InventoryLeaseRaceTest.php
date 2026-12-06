<?php

namespace Tests\Unit\Inventory;

use App\Models\ImportBatch;
use App\Services\Inventory\InventoryImportBatchStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryLeaseRaceTest extends TestCase
{
    private ?int $batchId = null;

    protected function tearDown(): void
    {
        if ($this->batchId !== null) {
            DB::connection('procurement')->statement('SET LOCK_TIMEOUT 5000');
            ImportBatch::query()->whereKey($this->batchId)->delete();
            DB::connection('procurement')->statement('SET LOCK_TIMEOUT -1');
        }
        parent::tearDown();
    }

    public function test_two_sql_server_connections_fence_the_same_batch(): void
    {
        $batch = ImportBatch::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => 910011,
            'import_type' => 'inventory_items',
            'original_file_name' => 'lease-race.xlsx',
            'disk' => 'local',
            'file_path' => 'imports/lease-race.xlsx',
            'status' => 'queued',
        ]);
        $this->batchId = (int) $batch->id;
        $store = app(InventoryImportBatchStore::class);

        $first = $store->claim($this->batchId, 'inventory_items', ['queued', 'processing'], 'processing');
        $this->assertSame('owned', $first['state']);
        $second = $store->claim($this->batchId, 'inventory_items', ['queued', 'processing'], 'processing');
        $this->assertSame('busy', $second['state']);

        DB::connection('procurement')->beginTransaction();
        ImportBatch::query()->whereKey($this->batchId)->lockForUpdate()->first();
        $blocked = $this->spawn('claim');
        usleep(3000000);
        ImportBatch::query()->whereKey($this->batchId)->update(['status' => 'preview_ready']);
        DB::connection('procurement')->commit();
        $waited = $this->finish($blocked);
        $this->assertGreaterThan(1.5, $waited['elapsed']);
        $this->assertSame('skip', $waited['state']);

        $token = (string) Str::uuid();
        ImportBatch::query()->whereKey($this->batchId)->update([
            'status' => 'processing',
            'options' => json_encode([
                'lease_token' => $token,
                'lease_until' => now()->subMinute()->toIso8601String(),
            ]),
        ]);
        $taken = $store->claim($this->batchId, 'inventory_items', ['queued', 'processing'], 'processing');
        $this->assertSame('owned', $taken['state']);
        $this->assertNotSame($token, $taken['token']);
        $wrote = false;
        $this->assertFalse($store->owned($this->batchId, $token, function () use (&$wrote): void {
            $wrote = true;
        }));
        $this->assertFalse($wrote);

        $holder = $this->spawn('hold');
        $ready = $holder['out'];
        $deadline = microtime(true) + 8;
        while (! is_file($ready) && microtime(true) < $deadline) {
            usleep(100000);
        }
        $this->assertFileExists($ready);
        proc_terminate($holder['process']);
        DB::connection('procurement')->statement('SET LOCK_TIMEOUT 8000');
        $started = microtime(true);
        $released = ImportBatch::query()->whereKey($this->batchId)->lockForUpdate()->first();
        $this->assertLessThan(8, microtime(true) - $started);
        $this->assertNotNull($released);
        $this->finish($holder);
    }

    /**
     * @return array{process: resource, out: string}
     */
    private function spawn(string $mode): array
    {
        $out = tempnam(sys_get_temp_dir(), 'lease');
        $this->assertNotFalse($out);
        @unlink($out);
        $command = [PHP_BINARY, __DIR__.'/lease_race_child.php', (string) $this->batchId, $mode, $out];
        $process = proc_open($command, [], $pipes, base_path(), null);
        $this->assertIsResource($process);

        return ['process' => $process, 'out' => $out];
    }

    /**
     * @param  array{process: resource, out: string}  $child
     * @return array{state: string, elapsed: float, token: ?string}
     */
    private function finish(array $child): array
    {
        $deadline = microtime(true) + 20;
        while (microtime(true) < $deadline) {
            $status = proc_get_status($child['process']);
            if (! $status['running']) {
                break;
            }
            usleep(100000);
        }
        proc_close($child['process']);
        $raw = is_file($child['out']) ? (string) file_get_contents($child['out']) : '';
        @unlink($child['out']);
        $decoded = json_decode($raw, true);

        return [
            'state' => is_array($decoded) ? (string) ($decoded['state'] ?? '') : '',
            'elapsed' => is_array($decoded) ? (float) ($decoded['elapsed'] ?? 0) : 0,
            'token' => is_array($decoded) ? ($decoded['token'] ?? null) : null,
        ];
    }
}
