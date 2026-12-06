<?php

namespace App\Services\Inventory;

use App\Jobs\ProcessInventoryBookQuantitiesImportJob;
use App\Models\ImportBatch;
use App\Models\ImportBatchError;
use App\Models\ImportBatchRow;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class InventoryBookQuantityImportService
{
    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InventoryImportBatchStore $batches,
        private readonly InventoryWorkbookReader $reader,
        private readonly InventoryAudit $audit,
        private readonly InventoryValueParser $values,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(User $user, int $sessionId, UploadedFile $file): array
    {
        $this->guard($user, $sessionId);
        $session = InventorySession::query()->findOrFail($sessionId);
        $batch = $this->batches->storeUpload($user, $session, $file, InventoryImportBatchStore::TYPE_BOOK, []);
        if ($batch->status === 'queued') {
            ProcessInventoryBookQuantitiesImportJob::dispatchSync((int) $batch->id, 'preview');
        }

        return $this->batches->summary($batch->fresh() ?? $batch, true, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function confirm(User $user, int $sessionId, string $uuid): array
    {
        $this->guard($user, $sessionId);
        $batch = $this->batches->findForSession($uuid, $sessionId, InventoryImportBatchStore::TYPE_BOOK);
        if ((int) $batch->user_id !== (int) $user->id) {
            abort(403, __('api.exceptions.forbidden'));
        }
        if (in_array($batch->status, ['completed', 'completed_with_errors'], true)) {
            return $this->batches->summary($batch, false, true);
        }
        ProcessInventoryBookQuantitiesImportJob::dispatchSync((int) $batch->id, 'confirm');

        return $this->batches->summary($batch->fresh() ?? $batch, false, true);
    }

    public function runPreview(int $batchId): string
    {
        $claim = $this->batches->claim($batchId, InventoryImportBatchStore::TYPE_BOOK, ['queued', 'processing'], 'processing');
        if ($claim['state'] !== 'owned') {
            return $claim['state'];
        }
        $token = (string) $claim['token'];
        $batch = ImportBatch::query()->findOrFail($batchId);
        $session = InventorySession::query()->find($batch->inventory_session_id);
        if ($session === null || $this->access->sessionIsLocked((string) $session->status)) {
            $this->batches->owned($batchId, $token, function (ImportBatch $locked): void {
                $this->batches->clearLease($locked);
                $locked->status = 'failed';
                $locked->error_message = __('api.inventory.session_locked');
                $locked->save();
            });

            return 'done';
        }
        try {
            if (! $this->batches->renew($batchId, $token)) {
                return 'busy';
            }
            $parsed = [];
            $seen = [];
            foreach ($this->reader->readBookSheet(Storage::disk($batch->disk)->path($batch->file_path), fn (): bool => $this->batches->renew($batchId, $token)) as $row) {
                $parsed[] = $this->interpret($session, $row, $seen);
            }
        } catch (InventoryLeaseLost) {
            return 'busy';
        } catch (\Throwable $exception) {
            $this->batches->owned($batchId, $token, function (ImportBatch $locked) use ($exception): void {
                $this->batches->clearLease($locked);
                $locked->status = 'failed';
                $locked->error_message = mb_substr($exception->getMessage(), 0, 1000);
                $locked->finished_at = now();
                $locked->save();
            });

            return 'done';
        }
        if (! $this->batches->renew($batchId, $token)) {
            return 'busy';
        }
        $wrote = $this->batches->owned($batchId, $token, function (ImportBatch $locked) use ($parsed): void {
            $this->storeBookRows($locked, $parsed);
        });

        return $wrote ? 'done' : 'busy';
    }

    public function runConfirm(int $batchId): string
    {
        $claim = $this->batches->claim($batchId, InventoryImportBatchStore::TYPE_BOOK, ['preview_ready', 'confirming'], 'confirming');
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
                $applied = 0;
                $rows = ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('status', 'valid')->orderBy('id')->get();
                foreach ($rows as $row) {
                    $fields = is_array($row->raw_data) ? $row->raw_data : [];
                    $line = $this->line((string) $fields['item_type'], (int) $fields['line_id']);
                    if ($line === null || (int) $line->inventory_session_id !== (int) $session->id || (int) $line->version !== (int) $fields['version']) {
                        $row->status = 'invalid';
                        $row->save();

                        continue;
                    }
                    $before = $line->status;
                    $actual = $line->getAttribute($fields['item_type'] === 'equipment' ? 'actual_quantity' : 'full_package_quantity');
                    $line->book_quantity = $fields['book_quantity'];
                    $line->book_quantity_updated_by_user_id = (int) $batch->user_id;
                    $line->book_quantity_updated_at = now();
                    $line->version = (int) $line->version + 1;
                    $line->save();
                    if ($line->status !== $before || $line->getAttribute($fields['item_type'] === 'equipment' ? 'actual_quantity' : 'full_package_quantity') != $actual) {
                        abort(500);
                    }
                    $actor = new User;
                    $actor->id = (int) $batch->user_id;
                    $this->audit->write((int) $session->id, (string) $fields['item_type'], (int) $line->id, 'book_quantity_updated', $actor, null, null, null);
                    $row->status = 'imported';
                    $row->save();
                    $applied++;
                }
                $this->batches->clearLease($batch);
                $batch->status = ImportBatchError::query()->where('import_batch_id', $batch->id)->where('severity', 'error')->exists()
                    || ImportBatchRow::query()->where('import_batch_id', $batch->id)->where('status', 'invalid')->exists()
                    ? 'completed_with_errors' : 'completed';
                $batch->success_rows = $applied;
                $batch->finished_at = now();
                $batch->save();
                $actor = new User;
                $actor->id = (int) $batch->user_id;
                $this->audit->write((int) $session->id, 'session', (int) $session->id, 'book_quantity_imported', $actor, null, null, null);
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
     * @param  list<array{row_number: int, fields: array<string, mixed>, errors: list<array<string, mixed>>}>  $parsed
     */
    private function storeBookRows(ImportBatch $batch, array $parsed): void
    {
        ImportBatchError::query()->where('import_batch_id', $batch->id)->delete();
        ImportBatchRow::query()->where('import_batch_id', $batch->id)->delete();
        $valid = 0;
        $failed = 0;
        foreach ($parsed as $row) {
            $status = $row['errors'] === [] ? ($row['fields']['book_quantity'] === null ? 'skipped' : 'valid') : 'invalid';
            $valid += $status === 'valid' ? 1 : 0;
            $failed += $status === 'invalid' ? 1 : 0;
            $stored = ImportBatchRow::query()->create([
                'import_batch_id' => $batch->id,
                'sheet_index' => 0,
                'sheet_name' => 'So sach',
                'row_number' => $row['row_number'],
                'row_type' => 'book',
                'raw_data' => $row['fields'],
                'status' => $status,
            ]);
            foreach ($row['errors'] as $issue) {
                ImportBatchError::query()->create([
                    'import_batch_id' => $batch->id,
                    'import_batch_row_id' => $stored->id,
                    'row_number' => $row['row_number'],
                    'attribute' => $issue['field'],
                    'column_name' => $issue['column'],
                    'error_code' => $issue['field'],
                    'severity' => 'error',
                    'message' => $issue['message'],
                    'value' => $issue['value'] ?? null,
                ]);
            }
        }
        $batch->total_rows = count($parsed);
        $batch->success_rows = $valid;
        $batch->failed_rows = $failed;
        $batch->processed_rows = count($parsed);
        $this->batches->clearLease($batch);
        $batch->status = 'preview_ready';
        $batch->finished_at = now();
        $batch->save();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, true>  $seen
     * @return array{row_number: int, fields: array<string, mixed>, errors: list<array<string, mixed>>}
     */
    private function interpret(InventorySession $session, array $row, array &$seen): array
    {
        $errors = [];
        $quantity = $row['book_quantity'];
        $parsedQuantity = null;
        if ($quantity !== null) {
            try {
                $parsedQuantity = $this->values->decimal($quantity, 'book_quantity');
            } catch (ValidationException $exception) {
                $errors[] = ['column' => 'G', 'field' => 'book_quantity', 'message' => __('api.inventory.decimal'), 'value' => (string) $quantity];
            }
        }
        $line = $this->resolve($session, $row, $errors);
        $key = $line === null ? null : $row['item_type'].':'.$line->id;
        if ($key !== null && isset($seen[$key])) {
            $errors[] = ['column' => 'A', 'field' => 'line_id', 'message' => __('api.inventory.import_duplicate_line'), 'value' => (string) $line->id];
        }
        if ($key !== null) {
            $seen[$key] = true;
        }

        return [
            'row_number' => $row['row_number'],
            'fields' => [
                'item_type' => $row['item_type'],
                'line_id' => $line?->id,
                'version' => $line === null ? null : (int) $line->version,
                'book_quantity' => $parsedQuantity,
                'bravo_item_code' => $row['bravo_item_code'],
                'item_name' => $row['item_name'],
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $errors
     */
    private function resolve(InventorySession $session, array $row, array &$errors): ?Model
    {
        $type = $row['item_type'];
        if (! in_array($type, ['chemical', 'equipment'], true)) {
            $errors[] = ['column' => 'B', 'field' => 'item_type', 'message' => __('api.inventory.lookup_invalid'), 'value' => (string) $type];

            return null;
        }
        if ($row['line_id'] !== null) {
            if (! ctype_digit((string) $row['line_id'])) {
                $errors[] = ['column' => 'A', 'field' => 'line_id', 'message' => __('api.inventory.import_line_not_found'), 'value' => (string) $row['line_id']];

                return null;
            }
            $line = $this->line($type, (int) $row['line_id']);
            if ($line === null || (int) $line->inventory_session_id !== (int) $session->id) {
                $errors[] = ['column' => 'A', 'field' => 'line_id', 'message' => __('api.inventory.import_line_not_found'), 'value' => (string) $row['line_id']];

                return null;
            }
            if ($row['bravo_item_code'] !== null && (string) $line->bravo_item_code !== (string) $row['bravo_item_code']) {
                $errors[] = ['column' => 'C', 'field' => 'bravo_item_code', 'message' => __('api.inventory.import_identity_mismatch'), 'value' => (string) $row['bravo_item_code']];
            }
            if ($row['item_name'] !== null && (string) $line->item_name !== (string) $row['item_name']) {
                $errors[] = ['column' => 'D', 'field' => 'item_name', 'message' => __('api.inventory.import_identity_mismatch'), 'value' => (string) $row['item_name']];
            }
            $identity = $type === 'chemical' ? $line->batch_no : $line->serial_no;
            if ($row['identity'] !== null && (string) $identity !== (string) $row['identity']) {
                $errors[] = ['column' => 'E', 'field' => 'identity', 'message' => __('api.inventory.import_identity_mismatch'), 'value' => (string) $row['identity']];
            }
            if ($row['unit_name'] !== null && $line->unit_id !== null) {
                $unit = InventoryLookupValue::query()->find($line->unit_id);
                if ($unit !== null && mb_strtolower(trim($unit->name_vi)) !== mb_strtolower(trim((string) $row['unit_name']))) {
                    $errors[] = ['column' => 'F', 'field' => 'unit', 'message' => __('api.inventory.import_identity_mismatch'), 'value' => (string) $row['unit_name']];
                }
            }
            if ($row['version'] !== null && (int) $row['version'] !== (int) $line->version) {
                $errors[] = ['column' => 'H', 'field' => 'version', 'message' => __('api.inventory.version_conflict'), 'value' => (string) $row['version']];
            }

            return $line;
        }
        if ($row['bravo_item_code'] === null) {
            $errors[] = ['column' => 'C', 'field' => 'bravo_item_code', 'message' => __('api.inventory.import_ambiguous'), 'value' => null];

            return null;
        }
        $query = $type === 'chemical'
            ? InventoryChemicalItem::query()->where('inventory_session_id', $session->id)->where('bravo_item_code', $row['bravo_item_code'])
            : InventoryEquipmentItem::query()->where('inventory_session_id', $session->id)->where('bravo_item_code', $row['bravo_item_code']);
        if ($row['identity'] !== null) {
            $query->where($type === 'chemical' ? 'batch_no' : 'serial_no', $row['identity']);
        }
        $matches = $query->get();
        if ($matches->count() !== 1) {
            $errors[] = ['column' => 'C', 'field' => 'bravo_item_code', 'message' => $matches->isEmpty() ? __('api.inventory.import_line_not_found') : __('api.inventory.import_ambiguous'), 'value' => (string) $row['bravo_item_code']];

            return null;
        }

        return $matches->first();
    }

    private function line(string $type, int $id): ?Model
    {
        $model = $type === 'equipment' ? InventoryEquipmentItem::query() : InventoryChemicalItem::query();

        return $model->find($id);
    }

    private function guard(User $user, int $sessionId): void
    {
        $this->batches->assertImport($user, 'FN_IMPORT_BOOK_QUANTITY');
        $this->batches->assertBookReader($user);
        $session = InventorySession::query()->find($sessionId);
        if ($session === null) {
            abort(404);
        }
        if (! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }
        $this->access->assertUnlocked($session);
    }
}
