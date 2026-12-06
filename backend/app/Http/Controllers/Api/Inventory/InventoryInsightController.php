<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Inventory\InventoryInsightService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryInsightController extends Controller
{
    public function __construct(private readonly InventoryInsightService $insights) {}

    public function summary(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'session_id' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->ok(__('api.inventory.dashboard_summary'), $this->insights->summary($this->user(), $filters));
    }

    public function statistics(int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.session_statistics'), $this->insights->statistics($this->user(), $id));
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->filters($request);
        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($query['per_page'] ?? 50)));
        $result = $this->insights->report($this->user(), $query, $page, $perPage);

        return $this->ok(__('api.inventory.report_list'), [
            'items' => $result['items'],
            'pagination' => [
                'total' => $result['total'],
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->insights->export($this->user(), $this->filters($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'session_id' => ['nullable', 'integer', 'min:1'],
            'item_group' => ['nullable', 'in:chemical,equipment'],
            'status' => ['nullable', 'in:pending,counted,pending_review,approved,recount_required'],
            'expiry' => ['nullable', 'in:expired,urgent,soon,watch,valid,unknown,insufficient'],
            'proposed_action_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'bravo' => ['nullable', 'string', 'max:100'],
            'item_name' => ['nullable', 'string', 'max:200'],
            'batch' => ['nullable', 'string', 'max:100'],
            'serial' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();
        abort_if($user === null, 401);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ok(string $message, array $data): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
