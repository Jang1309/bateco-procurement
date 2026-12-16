<?php

namespace App\Services\QuoteManagement;

use App\Models\QuotationAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Documents a supplier attaches to a quotation. Only the supplier adds or removes them, while the quotation can be answered.
 */
class QuotationAttachmentService
{
    public const MAX_FILES = 10;

    public const MAX_KILOBYTES = 20480;

    private const DISK = 'local';

    /** ScanUploads already checked that the content matches the extension. */
    private const MIME_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(
        private readonly QuotationService $quotationService,
        private readonly QuotationRequestService $requestService,
    ) {}

    /** @return list<array<string, mixed>> */
    public function listForSupplier(int $quotationId, int $customerId): array
    {
        $this->quotationService->assertSupplierOwnsQuotation($quotationId, $customerId);

        return $this->list($quotationId);
    }

    /** @return list<array<string, mixed>> */
    public function listForInternal(User $user, int $quotationId): array
    {
        $this->requestService->assertCanAccessQuotationId($user, $quotationId);

        return $this->list($quotationId);
    }

    /** @return array<string, mixed> */
    public function store(UploadedFile $file, int $quotationId, int $customerId, int $userId): array
    {
        $this->quotationService->assertSupplierCanEditQuotation($quotationId, $customerId);

        $path = 'quotations/attachments/'.Str::uuid().'.'.strtolower($file->getClientOriginalExtension());
        abort_if($file->storeAs(dirname($path), basename($path), self::DISK) === false, 500, __('api.quote_attachment.store_failed'));
        try {
            $attachment = DB::connection('procurement')->transaction(function () use ($file, $path, $quotationId, $userId): QuotationAttachment {
                // Parallel uploads wait here, so the limit holds.
                DB::connection('procurement')->table('quotations')->where('id', $quotationId)->lockForUpdate()->first(['id']);
                $count = QuotationAttachment::query()->where('quotation_id', $quotationId)->count();
                abort_if($count >= self::MAX_FILES, 422, __('api.quote_attachment.limit', ['max' => self::MAX_FILES]));

                return QuotationAttachment::query()->create([
                    'quotation_id' => $quotationId,
                    'original_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_size' => (int) $file->getSize(),
                    'uploaded_by_user_id' => $userId,
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);
            throw $exception;
        }

        return $this->present($attachment);
    }

    public function delete(int $id, int $quotationId, int $customerId): void
    {
        $this->quotationService->assertSupplierCanEditQuotation($quotationId, $customerId);
        $attachment = $this->find($id, $quotationId);
        $attachment->delete();
        Storage::disk(self::DISK)->delete($attachment->file_path);
    }

    public function downloadForSupplier(int $id, int $quotationId, int $customerId): StreamedResponse
    {
        $this->quotationService->assertSupplierOwnsQuotation($quotationId, $customerId);

        return $this->stream($this->find($id, $quotationId));
    }

    public function downloadForInternal(User $user, int $id, int $quotationId): StreamedResponse
    {
        $this->requestService->assertCanAccessQuotationId($user, $quotationId);

        return $this->stream($this->find($id, $quotationId));
    }

    /** @return list<array<string, mixed>> */
    private function list(int $quotationId): array
    {
        return QuotationAttachment::query()->where('quotation_id', $quotationId)->orderBy('id')->get()
            ->map(fn (QuotationAttachment $attachment): array => $this->present($attachment))->all();
    }

    private function find(int $id, int $quotationId): QuotationAttachment
    {
        $attachment = QuotationAttachment::query()->where('quotation_id', $quotationId)->find($id);
        abort_if($attachment === null, 404, __('api.exceptions.model_not_found'));

        return $attachment;
    }

    private function stream(QuotationAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($attachment->file_path), 404, __('api.exceptions.model_not_found'));

        return $disk->download($attachment->file_path, $attachment->original_name, [
            'Content-Type' => self::MIME_TYPES[pathinfo($attachment->file_path, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, mixed> */
    private function present(QuotationAttachment $attachment): array
    {
        return [
            'id' => (int) $attachment->id,
            'original_name' => $attachment->original_name,
            'file_size' => (int) $attachment->file_size,
            'created_at' => $attachment->created_at?->toDateTimeString(),
        ];
    }
}
