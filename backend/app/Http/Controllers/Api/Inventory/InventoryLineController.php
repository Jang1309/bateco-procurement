<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Inventory\InventoryBookQuantityService;
use App\Services\Inventory\InventoryLineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryLineController extends Controller
{
    public function __construct(
        private readonly InventoryLineService $lines,
        private readonly InventoryBookQuantityService $books,
    ) {}

    public function showChemical(int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.line_show'), $this->lines->show($this->user(), 'chemical', $id));
    }

    public function updateChemical(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.line_updated'), $this->lines->update($this->user(), 'chemical', $id, $request->all(), $request->ip()));
    }

    public function destroyChemical(Request $request, int $id): JsonResponse
    {
        $this->lines->delete($this->user(), 'chemical', $id, $request->ip());

        return $this->ok(__('api.inventory.line_deleted'), ['id' => $id]);
    }

    public function countChemical(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.line_counted'), $this->lines->count($this->user(), 'chemical', $id, $request->all(), $request->ip()));
    }

    public function submitChemical(Request $request, int $id): JsonResponse
    {
        return $this->transition($request, 'chemical', $id, 'submit');
    }

    public function approveChemical(Request $request, int $id): JsonResponse
    {
        return $this->transition($request, 'chemical', $id, 'approve');
    }

    public function rejectChemical(Request $request, int $id): JsonResponse
    {
        return $this->transition($request, 'chemical', $id, 'reject');
    }

    public function requestRecountChemical(Request $request, int $id): JsonResponse
    {
        return $this->transition($request, 'chemical', $id, 'reject');
    }

    public function showEquipment(int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.line_show'), $this->lines->show($this->user(), 'equipment', $id));
    }

    public function updateEquipment(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.line_updated'), $this->lines->update($this->user(), 'equipment', $id, $request->all(), $request->ip()));
    }

    public function destroyEquipment(Request $request, int $id): JsonResponse
    {
        $this->lines->delete($this->user(), 'equipment', $id, $request->ip());

        return $this->ok(__('api.inventory.line_deleted'), ['id' => $id]);
    }

    public function countEquipment(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.line_counted'), $this->lines->count($this->user(), 'equipment', $id, $request->all(), $request->ip()));
    }

    public function submitEquipment(Request $request, int $id): JsonResponse
    {
        return $this->transition($request, 'equipment', $id, 'submit');
    }

    public function approveEquipment(Request $request, int $id): JsonResponse
    {
        return $this->transition($request, 'equipment', $id, 'approve');
    }

    public function rejectEquipment(Request $request, int $id): JsonResponse
    {
        return $this->transition($request, 'equipment', $id, 'reject');
    }

    public function requestRecountEquipment(Request $request, int $id): JsonResponse
    {
        return $this->transition($request, 'equipment', $id, 'reject');
    }

    public function updateChemicalBook(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.book_updated'), $this->books->update($this->user(), 'chemical', $id, $request->all(), $request->ip()));
    }

    public function updateEquipmentBook(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.book_updated'), $this->books->update($this->user(), 'equipment', $id, $request->all(), $request->ip()));
    }

    private function transition(Request $request, string $kind, int $id, string $action): JsonResponse
    {
        return $this->ok(__('api.inventory.line_updated'), $this->lines->transition($this->user(), $kind, $id, $action, $request->all(), $request->ip()));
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
