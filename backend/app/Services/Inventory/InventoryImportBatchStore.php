<?php

namespace App\Services\Inventory;

use App\Models\ImportBatch;
use App\Models\ImportBatchError;
use App\Models\ImportBatchRow;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\User;
use App\Services\InternalAuthorizationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InventoryImportBatchStore
{
    public const TYPE_ITEMS = 'inventory_items';

    public const TYPE_BOOK = 'inventory_book_quantities';

    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InternalAuthorizationService $authorization,
    ) {}

    public function storeUpload(User $user, InventorySession $session, UploadedFile $file, string $type, array $options): ImportBatch
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension !== 'xlsx' || $file->getSize() > ((int) config('inventory.import.max_kilobytes')) * 1024) {
            abort(422, __('api.inventory.import_file'));
        }
        $hash = hash_file('sha256', (string) $file->getRealPath());
        $existing = ImportBatch::query()
            ->where('inventory_session_id', $session->id)
            ->where('import_type', $type)
            ->where('file_hash', $hash)
            ->whereIn('status', ['queued', 'processing', 'preview_ready'])
            ->first();
        if ($existing !== null) {
            return $existing;
        }

        $uuid = (string) Str::uuid();
        $path = 'inventory-imports/'.$uuid.'.xlsx';
        Storage::disk('local')->put($path, (string) file_get_contents((string) $file->getRealPath()));
        $options['expires_at'] = now()->addHours((int) config('inventory.import.preview_hours'))->toIso8601String();

        return ImportBatch::query()->create([
            'uuid' => $uuid,
            'user_id' => (int) $user->id,
            'import_type' => $type,
            'inventory_session_id' => (int) $session->id,
            'original_file_name' => $this->safeName($file->getClientOriginalName()),
            'disk' => 'local',
            'file_path' => $path,
            'file_size' => (int) $file->getSize(),
            'file_hash' => $hash,
            'detected_format' => 'xlsx',
            'status' => 'queued',
            'options' => $options,
            'queued_at' => now(),
        ]);
    }

    public function findForSession(string $uuid, int $sessionId, string $type): ImportBatch
    {
        $batch = ImportBatch::query()->where('uuid', $uuid)->first();
        if ($batch === null || (int) $batch->inventory_session_id !== $sessionId || $batch->import_type !== $type) {
            abort(404);
        }

        return $batch;
    }

    public function findReadable(User $user, string $uuid): ImportBatch
    {
        $batch = ImportBatch::query()->where('uuid', $uuid)->first();
        if ($batch === null || $batch->inventory_session_id === null) {
            abort(404);
        }
        $session = InventorySession::query()->find($batch->inventory_session_id);
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }

        return $batch;
    }

    public function assertImport(User $user, string $function): void
    {
        $this->authorization->authorize(
            $user,
            (string) config('auth.authz.MODULE_INVENTORY_SESSION'),
            (string) config('auth.authz.'.$function),
        );
    }

    public function assertBookReader(User $user): void
    {
        $this->access->assertCanViewBookQuantity($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(ImportBatch $batch, bool $includeRows, bool $includeBook): array
    {
        $rows = ImportBatchRow::query()->where('import_batch_id', $batch->id)->orderBy('id')->get();
        $errors = ImportBatchError::query()->where('import_batch_id', $batch->id)->get();
        $payload = [
            'uuid' => (string) $batch->uuid,
            'import_type' => $batch->import_type,
            'inventory_session_id' => (int) $batch->inventory_session_id,
            'status' => $batch->status,
            'total_rows' => (int) $batch->total_rows,
            'valid_rows' => (int) $rows->where('status', 'valid')->count() + (int) $rows->where('status', 'imported')->count(),
            'error_rows' => (int) $errors->where('severity', 'error')->unique('row_number')->count(),
            'warning_rows' => (int) $errors->where('severity', 'warning')->unique('row_number')->count(),
            'image_notice' => __('api.inventory.import_image_unsupported'),
        ];
        if ($includeRows) {
            $payload['rows'] = $rows->take(100)->map(function (ImportBatchRow $row) use ($includeBook) {
                $raw = is_array($row->raw_data) ? $row->raw_data : [];
                if (! $includeBook) {
                    unset($raw['book_quantity'], $raw['fields']['book_quantity']);
                }

                return [
                    'sheet' => $row->sheet_name,
                    'row_number' => (int) $row->row_number,
                    'status' => $row->status,
                    'data' => $raw,
                ];
            })->all();
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function errors(ImportBatch $batch, bool $includeBook): array
    {
        return ImportBatchError::query()
            ->where('import_batch_id', $batch->id)
            ->orderBy('id')
            ->get()
            ->map(function (ImportBatchError $error) use ($includeBook, $batch) {
                $row = ImportBatchRow::query()->find($error->import_batch_row_id);

                return [
                    'sheet' => $row?->sheet_name,
                    'row_number' => $error->row_number === null ? null : (int) $error->row_number,
                    'column' => $error->column_name,
                    'field' => $error->attribute,
                    'message' => $error->message,
                    'value' => $this->visibleValue($batch, $error, $includeBook),
                ];
            })->all();
    }

    public function download(User $user, ImportBatch $batch)
    {
        $this->assertImport($user, 'FN_DOWNLOAD_ORIGINAL');
        $this->assertBookReader($user);
        $session = InventorySession::query()->find($batch->inventory_session_id);
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }
        if (! Storage::disk($batch->disk)->exists($batch->file_path)) {
            abort(404);
        }

        return Storage::disk($batch->disk)->download($batch->file_path, $batch->original_file_name);
    }

    public function lookupId(string $type, string $label, string $kind = ''): ?int
    {
        $needle = mb_strtolower(trim($label));
        $value = InventoryLookupValue::query()
            ->whereHas('type', fn ($query) => $query->where('code', $type))
            ->where('is_active', true)
            ->get()
            ->first(fn (InventoryLookupValue $row) => mb_strtolower(trim($row->name_vi)) === $needle);
        if ($value === null || $this->proposedActionBlocked($kind, (string) $value->code)) {
            return null;
        }

        return (int) $value->id;
    }

    public const LEASE_SECONDS = 180;

    /**
     * Short row lock. Excel parsing stays outside this transaction.
     *
     * @param  list<string>  $statuses
     * @return array{state: string, token: ?string}
     */
    public function claim(int $batchId, string $type, array $statuses, string $workingStatus): array
    {
        return DB::connection('procurement')->transaction(function () use ($batchId, $type, $statuses, $workingStatus): array {
            $batch = ImportBatch::query()->whereKey($batchId)->lockForUpdate()->first();
            if ($batch === null || $batch->import_type !== $type || ! in_array($batch->status, $statuses, true)) {
                return ['state' => 'skip', 'token' => null];
            }
            if ($batch->status === 'confirming' && ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('status', 'imported')->exists()) {
                return ['state' => 'skip', 'token' => null];
            }
            if ($this->leaseFresh($batch)) {
                return ['state' => 'busy', 'token' => null];
            }
            $token = (string) Str::uuid();
            $options = is_array($batch->options) ? $batch->options : [];
            $options['lease_token'] = $token;
            $options['lease_until'] = now()->addSeconds(self::LEASE_SECONDS)->toIso8601String();
            $batch->options = $options;
            $batch->status = $workingStatus;
            if ($batch->started_at === null) {
                $batch->started_at = now();
            }
            $batch->save();

            return ['state' => 'owned', 'token' => $token];
        });
    }

    public function renew(int $batchId, string $token): bool
    {
        return DB::connection('procurement')->transaction(function () use ($batchId, $token): bool {
            $batch = ImportBatch::query()->whereKey($batchId)->lockForUpdate()->first();
            if ($batch === null || ! $this->owns($batch, $token)) {
                return false;
            }
            $options = is_array($batch->options) ? $batch->options : [];
            $options['lease_until'] = now()->addSeconds(self::LEASE_SECONDS)->toIso8601String();
            $batch->options = $options;
            $batch->save();

            return true;
        });
    }

    public function owned(int $batchId, string $token, callable $callback): bool
    {
        $ran = false;
        DB::connection('procurement')->transaction(function () use ($batchId, $token, $callback, &$ran): void {
            $batch = ImportBatch::query()->whereKey($batchId)->lockForUpdate()->first();
            if ($batch === null || ! $this->owns($batch, $token)) {
                return;
            }
            $ran = true;
            $callback($batch);
        });

        return $ran;
    }

    /**
     * Queue gave up, or the worker died, while this batch was still open.
     * A live lease is left alone. Confirm that already wrote rows is closed
     * without writing those rows again.
     */
    public function releaseExpiredLease(int $batchId): void
    {
        DB::connection('procurement')->transaction(function () use ($batchId): void {
            $batch = ImportBatch::query()->whereKey($batchId)->lockForUpdate()->first();
            if ($batch === null || ! in_array($batch->status, ['processing', 'confirming'], true) || $this->leaseFresh($batch)) {
                return;
            }
            $imported = ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('status', 'imported')->exists();
            $this->clearLease($batch);
            if ($batch->status === 'confirming' && $imported) {
                $open = ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('status', 'valid')->exists();
                if ($open) {
                    $batch->status = 'preview_ready';
                    $batch->error_message = __('api.inventory.import_worker_stopped');
                    $batch->save();

                    return;
                }
                $batch->status = 'completed';
                $batch->finished_at = now();
                $batch->save();

                return;
            }
            if ($batch->status === 'confirming') {
                $batch->status = 'preview_ready';
                $batch->error_message = __('api.inventory.import_worker_stopped');
                $batch->save();

                return;
            }
            $batch->status = 'failed';
            $batch->error_message = __('api.inventory.import_worker_stopped');
            $batch->finished_at = now();
            $batch->save();
        });
    }

    public function clearLease(ImportBatch $batch): void
    {
        $options = is_array($batch->options) ? $batch->options : [];
        unset($options['lease_token'], $options['lease_until']);
        $batch->options = $options;
    }

    private function owns(ImportBatch $batch, string $token): bool
    {
        $current = $batch->options['lease_token'] ?? null;

        return is_string($current) && $current !== '' && hash_equals($current, $token);
    }

    private function leaseFresh(ImportBatch $batch): bool
    {
        $until = $batch->options['lease_until'] ?? null;
        $token = $batch->options['lease_token'] ?? null;
        if (! is_string($until) || ! is_string($token) || $token === '') {
            return false;
        }
        try {
            return now()->lt(CarbonImmutable::parse($until));
        } catch (\Throwable) {
            return false;
        }
    }

    private function proposedActionBlocked(string $kind, string $code): bool
    {
        return ($kind === 'chemical' && $code === 'cach_ly_cho_danh_gia_khong_phay')
            || ($kind === 'equipment' && $code === 'cach_ly_cho_danh_gia');
    }

    private function visibleValue(ImportBatch $batch, ImportBatchError $error, bool $includeBook): ?string
    {
        if (! $includeBook || $batch->import_type !== self::TYPE_BOOK) {
            return $error->attribute === 'book_quantity' ? null : $error->value;
        }

        return $error->value;
    }

    private function safeName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = str_replace(['..', '/', '\\'], '', $base);

        return $base === '' ? 'import.xlsx' : $base;
    }
}
