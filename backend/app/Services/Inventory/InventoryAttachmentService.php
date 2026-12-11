<?php

namespace App\Services\Inventory;

use App\Models\InventoryAttachment;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventorySession;
use App\Models\User;
use App\Services\AuthIdentityClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryAttachmentService
{
    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InventoryAudit $audit,
        private readonly AuthIdentityClient $identity,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function store(User $user, string $kind, int $lineId, UploadedFile $file): array
    {
        $this->access->assertAny($user, ['FN_COUNT']);
        $line = $this->line($kind, $lineId);
        $session = $this->session($line);
        if (! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }
        $this->access->assertUnlocked($session);
        if (in_array((string) $line->status, ['pending_review', 'approved'], true)) {
            abort(422, __('api.inventory.status_not_allowed'));
        }
        $this->access->assertLineAction($user, $session, (string) $line->status, 'count', $line->counted_by_user_id === null ? null : (int) $line->counted_by_user_id);
        $limit = (int) config('inventory.attachments.max_files');
        $count = InventoryAttachment::query()->where('attachable_type', $kind)->where('attachable_id', $line->id)->count();
        if ($count >= $limit) {
            abort(422, __('api.inventory.attachment_limit'));
        }
        $stored = $this->inspect($file);
        $uuid = (string) Str::uuid();
        $path = 'inventory/attachments/'.$uuid.'.'.$stored['extension'];
        Storage::disk((string) config('inventory.attachments.disk'))->put($path, $stored['bytes']);
        try {
            $attachment = DB::connection('procurement')->transaction(function () use ($kind, $line, $file, $uuid, $path, $stored, $user) {
                return InventoryAttachment::query()->create([
                    'attachable_type' => $kind,
                    'attachable_id' => (int) $line->id,
                    'original_name' => $this->safeName($file->getClientOriginalName(), $stored['extension']),
                    'file_name' => $uuid.'.'.$stored['extension'],
                    'file_path' => $path,
                    'mime_type' => $stored['mime'],
                    'file_size' => strlen($stored['bytes']),
                    'uploaded_by_user_id' => (int) $user->id,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk((string) config('inventory.attachments.disk'))->delete($path);
            throw $exception;
        }
        $this->audit->write((int) $session->id, $kind, (int) $line->id, 'attachment_uploaded', $user, null, [
            'attachment_id' => (int) $attachment->id,
            'original_name' => $attachment->original_name,
        ], null);

        return $this->present($attachment);
    }

    public function download(User $user, int $id): StreamedResponse
    {
        $this->access->assertAny($user, ['FN_VIEW']);
        $attachment = $this->find($id);
        $line = $attachment->attachable;
        if (! $line instanceof Model) {
            abort(404);
        }
        $session = $this->session($line);
        if (! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }
        return $this->stream($attachment);
    }

    /**
     * Identity and photos for one line. Book quantity is never included.
     *
     * @return array<string, mixed>
     */
    public function gallery(User $user, int $sessionId, string $kind, int $itemId): array
    {
        $this->access->assertAny($user, ['FN_VIEW']);
        $line = $this->lineInSession($kind, $sessionId, $itemId);
        $session = InventorySession::query()->with('warehouse')->find($sessionId);
        if ($session === null || ! $this->access->isMember($user, $sessionId)) {
            abort(404);
        }
        $files = InventoryAttachment::query()
            ->where('attachable_type', $kind)
            ->where('attachable_id', $itemId)
            ->orderBy('id')
            ->get();
        $names = $this->uploaderNames($files->pluck('uploaded_by_user_id')->filter()->map(fn ($id) => (int) $id)->all());

        return [
            'session_id' => (int) $session->id,
            'session_code' => (string) $session->code,
            'session_name' => (string) $session->name,
            'warehouse_name' => (string) ($session->warehouse?->name ?? ''),
            'item_type' => $kind,
            'item_id' => (int) $line->getAttribute('id'),
            'bravo_item_code' => $line->getAttribute('bravo_item_code'),
            'item_name' => (string) $line->getAttribute('item_name'),
            'batch_no' => $kind === 'chemical' ? $line->getAttribute('batch_no') : null,
            'model_no' => $kind === 'equipment' ? $line->getAttribute('model_no') : null,
            'serial_no' => $kind === 'equipment' ? $line->getAttribute('serial_no') : null,
            'attachments' => $files->map(fn (InventoryAttachment $file) => [
                'id' => (int) $file->id,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'file_size' => (int) $file->file_size,
                'description' => $file->description,
                'uploaded_at' => optional($file->created_at)->toDateTimeString(),
                'uploaded_by' => $names[(int) $file->uploaded_by_user_id] ?? null,
            ])->values()->all(),
        ];
    }

    public function fileForItem(User $user, int $sessionId, string $kind, int $itemId, int $attachmentId): StreamedResponse
    {
        $this->access->assertAny($user, ['FN_VIEW']);
        $this->lineInSession($kind, $sessionId, $itemId);
        if (! $this->access->isMember($user, $sessionId)) {
            abort(404);
        }
        $attachment = InventoryAttachment::query()
            ->whereKey($attachmentId)
            ->where('attachable_type', $kind)
            ->where('attachable_id', $itemId)
            ->first();
        if ($attachment === null) {
            abort(404);
        }

        return $this->stream($attachment);
    }

    public function delete(User $user, int $id): void
    {
        $this->access->assertAny($user, ['FN_COUNT']);
        $attachment = $this->find($id);
        $line = $attachment->attachable;
        if (! $line instanceof Model) {
            abort(404);
        }
        $session = $this->session($line);
        if (! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }
        $this->access->assertUnlocked($session);
        if (in_array((string) $line->status, ['pending_review', 'approved'], true)) {
            abort(422, __('api.inventory.status_not_allowed'));
        }
        $this->access->assertLineAction($user, $session, (string) $line->status, 'count');
        $path = $attachment->file_path;
        $this->audit->write((int) $session->id, (string) $attachment->attachable_type, (int) $attachment->attachable_id, 'attachment_deleted', $user, null, [
            'attachment_id' => (int) $attachment->id,
            'original_name' => $attachment->original_name,
        ], null);
        DB::connection('procurement')->transaction(function () use ($attachment): void {
            $attachment->delete();
        });
        Storage::disk((string) config('inventory.attachments.disk'))->delete($path);
    }

    public function pruneOrphans(): int
    {
        $disk = Storage::disk((string) config('inventory.attachments.disk'));
        $known = InventoryAttachment::query()->pluck('file_name')->all();
        $removed = 0;
        foreach ($disk->files('inventory/attachments') as $path) {
            if (! in_array(basename($path), $known, true)) {
                $disk->delete($path);
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * @return array{bytes: string, mime: string, extension: string}
     */
    private function inspect(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $allowedExtensions = config('inventory.attachments.extensions');
        $allowedMimes = config('inventory.attachments.mimes');
        if (! in_array($extension, $allowedExtensions, true)) {
            abort(422, __('api.inventory.attachment_type'));
        }
        $bytes = (string) file_get_contents((string) $file->getRealPath());
        $max = (int) config('inventory.attachments.max_kilobytes') * 1024;
        if ($bytes === '' || strlen($bytes) > $max) {
            abort(422, __('api.inventory.attachment_size'));
        }
        // Chỉ soi phần đầu file: ảnh chụp thật nhiều MB gần như luôn chứa ngẫu nhiên 2 byte "MZ" ở giữa dữ liệu nén.
        // Định dạng thật được finfo và getimagesizefromstring xác minh ngay bên dưới.
        if (str_starts_with($bytes, 'MZ') || str_contains(strtolower(substr($bytes, 0, 1024)), '<svg')) {
            abort(422, __('api.inventory.attachment_type'));
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($bytes) ?: '';
        if (! in_array($mime, $allowedMimes, true)) {
            abort(422, __('api.inventory.attachment_type'));
        }
        $image = @getimagesizefromstring($bytes);
        if ($image === false) {
            abort(422, __('api.inventory.attachment_type'));
        }
        $width = (int) ($image[0] ?? 0);
        $height = (int) ($image[1] ?? 0);
        if ($width < 1 || $height < 1 || $width > (int) config('inventory.attachments.max_width') || $height > (int) config('inventory.attachments.max_height')) {
            abort(422, __('api.inventory.attachment_dimensions'));
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'extension' => $extension === 'jpg' ? 'jpg' : $extension];
    }

    private function line(string $kind, int $id): Model
    {
        $line = $kind === 'equipment'
            ? InventoryEquipmentItem::query()->find($id)
            : InventoryChemicalItem::query()->find($id);
        if ($line === null) {
            abort(404);
        }

        return $line;
    }

    private function session(Model $line): InventorySession
    {
        $session = InventorySession::query()->find($line->getAttribute('inventory_session_id'));
        if ($session === null) {
            abort(404);
        }

        return $session;
    }

    private function find(int $id): InventoryAttachment
    {
        $attachment = InventoryAttachment::query()->with('attachable')->find($id);
        if ($attachment === null) {
            abort(404);
        }

        return $attachment;
    }

    /**
     * @return array<string, mixed>
     */
    private function stream(InventoryAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk((string) config('inventory.attachments.disk'));
        if (! $disk->exists($attachment->file_path)) {
            abort(404);
        }
        $response = $disk->download($attachment->file_path, $attachment->original_name);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function uploaderNames(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }
        try {
            $users = $this->identity->users(['ids' => $ids, 'types' => ['internal', 'other']]);
        } catch (\Throwable) {
            return [];
        }
        $names = [];
        foreach ($users as $person) {
            $names[(int) $person->id] = (string) ($person->username !== '' ? $person->username : $person->id);
        }

        return $names;
    }

    private function lineInSession(string $kind, int $sessionId, int $itemId): Model
    {
        if (! in_array($kind, ['chemical', 'equipment'], true)) {
            abort(404);
        }
        $line = $kind === 'equipment'
            ? InventoryEquipmentItem::query()->where('inventory_session_id', $sessionId)->find($itemId)
            : InventoryChemicalItem::query()->where('inventory_session_id', $sessionId)->find($itemId);
        if ($line === null) {
            abort(404);
        }

        return $line;
    }

    private function present(InventoryAttachment $attachment): array
    {
        return [
            'id' => (int) $attachment->id,
            'original_name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type,
            'file_size' => (int) $attachment->file_size,
        ];
    }

    private function safeName(string $name, string $extension): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = str_replace(['..', '/', '\\'], '', $base);
        $base = preg_replace('/[^A-Za-z0-9._ -]/', '', $base) ?: 'image.'.$extension;

        return mb_substr((string) $base, 0, 255);
    }
}
