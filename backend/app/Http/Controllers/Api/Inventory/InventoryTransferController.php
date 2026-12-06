<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Inventory\InventoryAttachmentService;
use App\Services\Inventory\InventoryBookQuantityImportService;
use App\Services\Inventory\InventoryExportService;
use App\Services\Inventory\InventoryImportBatchStore;
use App\Services\Inventory\InventoryImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryTransferController extends Controller
{
    public function __construct(
        private readonly InventoryImportService $items,
        private readonly InventoryBookQuantityImportService $books,
        private readonly InventoryImportBatchStore $batches,
        private readonly InventoryExportService $exports,
        private readonly InventoryAttachmentService $attachments,
    ) {}

    public function previewItems(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file'],
            'include_count' => ['nullable', 'boolean'],
        ]);

        return $this->ok(__('api.inventory.import_preview'), $this->items->preview(
            $this->user(),
            $id,
            $request->file('file'),
            $request->boolean('include_count'),
        ));
    }

    public function confirmItems(Request $request, int $id): JsonResponse
    {
        $uuid = (string) $request->validate(['uuid' => ['required', 'uuid']])['uuid'];

        return $this->ok(__('api.inventory.import_confirmed'), $this->items->confirm($this->user(), $id, $uuid));
    }

    public function previewBook(Request $request, int $id): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);

        return $this->ok(__('api.inventory.import_preview'), $this->books->preview($this->user(), $id, $request->file('file')));
    }

    public function confirmBook(Request $request, int $id): JsonResponse
    {
        $uuid = (string) $request->validate(['uuid' => ['required', 'uuid']])['uuid'];

        return $this->ok(__('api.inventory.import_confirmed'), $this->books->confirm($this->user(), $id, $uuid));
    }

    public function show(string $uuid): JsonResponse
    {
        $batch = $this->readable($uuid, 'FN_VIEW_IMPORT_STATUS');

        return $this->ok(__('api.inventory.import_status'), $this->batches->summary(
            $batch,
            true,
            $batch->import_type === InventoryImportBatchStore::TYPE_BOOK,
        ));
    }

    public function errors(string $uuid): JsonResponse
    {
        $batch = $this->readable($uuid, 'FN_VIEW_IMPORT_ERRORS');

        return $this->ok(__('api.inventory.import_errors'), $this->batches->errors(
            $batch,
            $batch->import_type === InventoryImportBatchStore::TYPE_BOOK,
        ));
    }

    public function original(string $uuid): StreamedResponse
    {
        return $this->batches->download($this->user(), $this->batches->findReadable($this->user(), $uuid));
    }

    public function export(int $id): StreamedResponse
    {
        return $this->exports->download($this->user(), $id, null);
    }

    public function exportChemicals(int $id): StreamedResponse
    {
        return $this->exports->download($this->user(), $id, 'chemicals');
    }

    public function exportEquipment(int $id): StreamedResponse
    {
        return $this->exports->download($this->user(), $id, 'equipment');
    }

    public function storeChemicalPhoto(Request $request, int $id): JsonResponse
    {
        return $this->storePhoto($request, 'chemical', $id);
    }

    public function storeEquipmentPhoto(Request $request, int $id): JsonResponse
    {
        return $this->storePhoto($request, 'equipment', $id);
    }

    public function downloadPhoto(int $id): StreamedResponse
    {
        return $this->attachments->download($this->user(), $id);
    }

    public function gallery(int $session, string $kind, int $item): JsonResponse
    {
        return $this->ok(__('api.inventory.gallery'), $this->attachments->gallery($this->user(), $session, $kind, $item));
    }

    public function galleryFile(int $session, string $kind, int $item, int $attachment): StreamedResponse
    {
        return $this->attachments->fileForItem($this->user(), $session, $kind, $item, $attachment);
    }

    public function deletePhoto(int $id): JsonResponse
    {
        $this->attachments->delete($this->user(), $id);

        return $this->ok(__('api.inventory.attachment_deleted'), null);
    }

    private function storePhoto(Request $request, string $kind, int $id): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);

        return $this->ok(
            __('api.inventory.attachment_uploaded'),
            $this->attachments->store($this->user(), $kind, $id, $request->file('file')),
            201,
        );
    }

    private function readable(string $uuid, string $function): ImportBatch
    {
        $user = $this->user();
        $this->batches->assertImport($user, $function);
        $batch = $this->batches->findReadable($user, $uuid);
        if ($batch->import_type === InventoryImportBatchStore::TYPE_BOOK) {
            $this->batches->assertBookReader($user);
        }

        return $batch;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();
        abort_if($user === null, 401);

        return $user;
    }

    private function ok(string $message, mixed $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status, [], JSON_UNESCAPED_UNICODE);
    }
}
