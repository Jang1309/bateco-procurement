<?php

namespace App\Services\Inventory;

use App\Jobs\ProcessInventoryItemsImportJob;
use App\Models\ImportBatch;
use App\Models\ImportBatchError;
use App\Models\ImportBatchRow;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventorySession;
use App\Models\User;
use App\Services\InternalAuthorizationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class InventoryImportService
{
    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InventoryImportBatchStore $batches,
        private readonly InventoryWorkbookReader $reader,
        private readonly InternalAuthorizationService $authorization,
        private readonly InventoryAudit $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(User $user, int $sessionId, UploadedFile $file, bool $includeCount): array
    {
        $this->batches->assertImport($user, 'FN_IMPORT');
        $session = $this->openSession($user, $sessionId);
        if ($includeCount) {
            $includeCount = $this->authorization->can(
                $user,
                (string) config('auth.authz.MODULE_INVENTORY_SESSION'),
                (string) config('auth.authz.FN_COUNT'),
            );
        }
        $batch = $this->batches->storeUpload($user, $session, $file, InventoryImportBatchStore::TYPE_ITEMS, [
            'include_count' => $includeCount,
        ]);
        if ($batch->status === 'queued') {
            ProcessInventoryItemsImportJob::dispatchSync((int) $batch->id, 'preview');
        }

        return $this->batches->summary($batch->fresh() ?? $batch, true, false);
    }

    /**
     * @return array<string, mixed>
     */
    public function confirm(User $user, int $sessionId, string $uuid): array
    {
        $this->batches->assertImport($user, 'FN_IMPORT');
        $batch = $this->batches->findForSession($uuid, $sessionId, InventoryImportBatchStore::TYPE_ITEMS);
        $this->openSession($user, $sessionId);
        if ((int) $batch->user_id !== (int) $user->id) {
            abort(403, __('api.exceptions.forbidden'));
        }
        if (in_array($batch->status, ['completed', 'completed_with_errors'], true)) {
            return $this->batches->summary($batch, false, false);
        }
        $this->assertPreview($batch);
        ProcessInventoryItemsImportJob::dispatchSync((int) $batch->id, 'confirm');

        return $this->batches->summary($batch->fresh() ?? $batch, false, false);
    }

    public function runPreview(int $batchId): string
    {
        $claim = $this->batches->claim($batchId, InventoryImportBatchStore::TYPE_ITEMS, ['queued', 'processing'], 'processing');
        if ($claim['state'] !== 'owned') {
            return $claim['state'];
        }
        $token = (string) $claim['token'];
        $batch = ImportBatch::query()->findOrFail($batchId);
        $session = InventorySession::query()->with('warehouse')->find($batch->inventory_session_id);
        if ($session === null || $this->access->sessionIsLocked((string) $session->status)) {
            $this->batches->owned($batchId, $token, function (ImportBatch $locked): void {
                $this->fail($locked, __('api.inventory.session_locked'));
            });

            return 'done';
        }
        try {
            if (! $this->batches->renew($batchId, $token)) {
                return 'busy';
            }
            $parsed = $this->reader->readItems(
                Storage::disk($batch->disk)->path($batch->file_path),
                (string) $session->warehouse?->code,
                (string) $session->warehouse?->name,
                (bool) ($batch->options['include_count'] ?? false),
                fn (string $type, string $label, string $kind) => $this->batches->lookupId($type, $label, $kind),
                fn (): bool => $this->batches->renew($batchId, $token),
            );
            if (! $this->batches->renew($batchId, $token)) {
                return 'busy';
            }
            $wrote = $this->batches->owned($batchId, $token, function (ImportBatch $locked) use ($parsed): void {
                $this->replaceRows($locked, $parsed['rows']);
                $this->batches->clearLease($locked);
                $locked->status = 'preview_ready';
                $locked->finished_at = now();
                $locked->save();
            });

            return $wrote ? 'done' : 'busy';
        } catch (InventoryLeaseLost) {
            return 'busy';
        } catch (\Throwable $exception) {
            $this->batches->owned($batchId, $token, function (ImportBatch $locked) use ($exception): void {
                $this->fail($locked, $exception->getMessage());
            });

            return 'done';
        }
    }

    public function runConfirm(int $batchId): string
    {
        $claim = $this->batches->claim($batchId, InventoryImportBatchStore::TYPE_ITEMS, ['preview_ready', 'confirming'], 'confirming');
        if ($claim['state'] !== 'owned') {
            return $claim['state'];
        }
        $token = (string) $claim['token'];
        $locked = false;
        try {
            $wrote = $this->batches->owned($batchId, $token, function (ImportBatch $batch) use (&$locked): void {
                $session = InventorySession::query()->whereKey($batch->inventory_session_id)->lockForUpdate()->first();
                if ($session === null || $this->access->sessionIsLocked((string) $session->status)) {
                    $this->batches->clearLease($batch);
                    $batch->status = 'preview_ready';
                    $batch->save();
                    $locked = true;

                    return;
                }
                $inserted = 0;
                $rows = ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('status', 'valid')->orderBy('id')->get();
                foreach ($rows as $row) {
                    $raw = is_array($row->raw_data) ? $row->raw_data : [];
                    unset($raw['fields']['book_quantity'], $raw['book_quantity']);
                    $fields = is_array($raw['fields'] ?? null) ? $raw['fields'] : [];
                    $model = ($raw['kind'] ?? '') === 'equipment' ? new InventoryEquipmentItem : new InventoryChemicalItem;
                    $model->fill([
                        ...$fields,
                        'inventory_session_id' => $session->id,
                        'status' => 'pending',
                        'source_type' => 'import',
                        'version' => 1,
                        'created_by_user_id' => (int) $batch->user_id,
                        'updated_by_user_id' => (int) $batch->user_id,
                    ]);
                    $model->save();
                    $row->status = 'imported';
                    $row->save();
                    $inserted++;
                }
                $errors = ImportBatchError::query()->where('import_batch_id', $batch->id)->where('severity', 'error')->exists();
                $this->batches->clearLease($batch);
                $batch->status = $errors ? 'completed_with_errors' : 'completed';
                $batch->success_rows = $inserted;
                $batch->finished_at = now();
                $batch->save();
                $actor = new User;
                $actor->id = (int) $batch->user_id;
                $this->audit->write((int) $session->id, 'session', (int) $session->id, 'items_imported', $actor, null, [
                    'rows' => $inserted,
                ], null);
            });
            if (! $wrote) {
                return 'busy';
            }
        } catch (\Throwable $exception) {
            $this->batches->owned($batchId, $token, function (ImportBatch $batch): void {
                $this->batches->clearLease($batch);
                $batch->status = 'preview_ready';
                $batch->save();
            });
            throw $exception;
        }
        if ($locked) {
            abort(423, __('api.inventory.session_locked'));
        }

        return 'done';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function replaceRows(ImportBatch $batch, array $rows): void
    {
        ImportBatchError::query()->where('import_batch_id', $batch->id)->delete();
        ImportBatchRow::query()->where('import_batch_id', $batch->id)->delete();
        $valid = 0;
        $failed = 0;
        foreach ($rows as $row) {
            $errors = $row['errors'] ?? [];
            $warnings = $row['warnings'] ?? [];
            $status = $errors === [] ? 'valid' : 'invalid';
            $valid += $status === 'valid' ? 1 : 0;
            $failed += $status === 'invalid' ? 1 : 0;
            $stored = ImportBatchRow::query()->create([
                'import_batch_id' => $batch->id,
                'sheet_index' => $row['sheet_index'],
                'sheet_name' => $row['sheet_name'],
                'row_number' => $row['row_number'],
                'row_type' => $row['kind'],
                'raw_data' => [
                    'kind' => $row['kind'],
                    'fields' => $row['fields'],
                ],
                'status' => $status,
            ]);
            foreach ([...$errors, ...$warnings] as $issue) {
                ImportBatchError::query()->create([
                    'import_batch_id' => $batch->id,
                    'import_batch_row_id' => $stored->id,
                    'row_number' => $row['row_number'],
                    'attribute' => $issue['field'],
                    'column_name' => $issue['column'],
                    'error_code' => $issue['field'],
                    'severity' => in_array($issue, $warnings, true) ? 'warning' : 'error',
                    'message' => $issue['message'],
                    'value' => $issue['field'] === 'book_quantity' ? null : ($issue['value'] ?? null),
                ]);
            }
        }
        $batch->total_rows = count($rows);
        $batch->success_rows = $valid;
        $batch->failed_rows = $failed;
        $batch->processed_rows = count($rows);
    }

    private function openSession(User $user, int $sessionId): InventorySession
    {
        $session = InventorySession::query()->find($sessionId);
        if ($session === null) {
            abort(404);
        }
        if (! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }
        $this->access->assertUnlocked($session);

        return $session;
    }

    private function assertPreview(ImportBatch $batch): void
    {
        $expires = $batch->options['expires_at'] ?? null;
        if (is_string($expires) && now()->greaterThan($expires)) {
            $batch->status = 'expired';
            $batch->save();
            abort(422, __('api.inventory.import_expired'));
        }
        if ($batch->status !== 'preview_ready') {
            abort(422, __('api.inventory.import_not_ready'));
        }
    }

    private function fail(ImportBatch $batch, string $message): void
    {
        $this->batches->clearLease($batch);
        $batch->status = 'failed';
        $batch->error_message = mb_substr($message, 0, 1000);
        $batch->finished_at = now();
        $batch->save();
    }
}
