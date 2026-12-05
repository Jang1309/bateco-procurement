<?php

namespace App\Http\Controllers\Api\Inventory;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Inventory\InventoryBookQuantityService;
use App\Services\Inventory\InventoryLineService;
use App\Services\Inventory\InventorySessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventorySessionController extends Controller
{
    public function __construct(
        private readonly InventorySessionService $sessions,
        private readonly InventoryLineService $lines,
        private readonly InventoryBookQuantityService $books,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'search' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'string', 'max:50'],
            'order' => ['nullable', 'in:asc,desc'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:draft,in_progress,pending_review,completed,cancelled'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'filters' => ['nullable', 'array'],
        ]);

        return $this->page(__('api.inventory.session_list'), $this->sessions->list($this->user(), $this->pageNumber($query), $this->perPage($query), $query), $query);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->ok(__('api.inventory.session_created'), $this->sessions->create($this->user(), $request->all(), $request->ip()), 201);
    }

    public function show(int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.session_show'), $this->sessions->show($this->user(), $id));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.session_updated'), $this->sessions->update($this->user(), $id, $request->all(), $request->ip()));
    }

    public function destroy(int $id): JsonResponse
    {
        $this->sessions->delete($this->user(), $id);

        return $this->ok(__('api.inventory.session_deleted'), ['id' => $id]);
    }

    public function members(int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.member_list'), $this->sessions->members($this->user(), $id));
    }

    public function syncMembers(Request $request, int $id): JsonResponse
    {
        $payload = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'min:1'],
        ]);

        return $this->ok(__('api.inventory.member_updated'), $this->sessions->syncMembers($this->user(), $id, $payload['user_ids'], $request->ip()));
    }

    public function activity(int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.activity_list'), $this->sessions->activity($this->user(), $id));
    }

    public function activityLogs(Request $request, int $id): JsonResponse
    {
        $query = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->page(
            __('api.inventory.activity_list'),
            $this->sessions->activityLogs($this->user(), $id, $this->pageNumber($query), $this->perPage($query), $query['q'] ?? null),
            $query,
        );
    }

    public function submit(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.session_submitted'), $this->sessions->submit($this->user(), $id, $request->ip()));
    }

    public function start(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.session_started'), $this->sessions->start($this->user(), $id, $request->ip()));
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.session_completed'), $this->sessions->complete($this->user(), $id, $request->ip()));
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $payload = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:4000'],
        ]);

        return $this->ok(__('api.inventory.session_cancelled'), $this->sessions->cancel($this->user(), $id, $payload['cancel_reason'], $request->ip()));
    }

    public function chemicals(Request $request, int $id): JsonResponse
    {
        return $this->linePage($request, $id, 'chemical');
    }

    public function storeChemical(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.line_created'), $this->lines->create($this->user(), $id, 'chemical', $request->all(), $request->ip()), 201);
    }

    public function equipment(Request $request, int $id): JsonResponse
    {
        return $this->linePage($request, $id, 'equipment');
    }

    public function storeEquipment(Request $request, int $id): JsonResponse
    {
        return $this->ok(__('api.inventory.line_created'), $this->lines->create($this->user(), $id, 'equipment', $request->all(), $request->ip()), 201);
    }

    public function bookQuantities(Request $request, int $id): JsonResponse
    {
        $query = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'kind' => ['nullable', 'in:chemical,equipment'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);

        return $this->page(
            __('api.inventory.book_list'),
            $this->books->list($this->user(), $id, $this->pageNumber($query), $this->perPage($query), $query['kind'] ?? null, $query['search'] ?? null),
            $query,
        );
    }

    private function linePage(Request $request, int $id, string $kind): JsonResponse
    {
        $query = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'search' => ['nullable', 'string', 'max:200'],
            'sort' => ['nullable', 'string', 'max:50'],
            'order' => ['nullable', 'in:asc,desc'],
            'status' => ['nullable', 'string', 'max:30'],
            'filters' => ['nullable', 'array'],
        ]);

        return $this->page(__('api.inventory.line_list'), $this->lines->list($this->user(), $id, $kind, $this->pageNumber($query), $this->perPage($query), $query), $query);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();
        abort_if($user === null, 401);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function pageNumber(array $query): int
    {
        return max(1, (int) ($query['page'] ?? 1));
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function perPage(array $query): int
    {
        return max(1, min(200, (int) ($query['per_page'] ?? 50)));
    }

    /**
     * @param  array{items: list<array<string, mixed>>, total: int}  $result
     * @param  array<string, mixed>  $query
     */
    private function page(string $message, array $result, array $query): JsonResponse
    {
        $page = $this->pageNumber($query);
        $perPage = $this->perPage($query);

        return $this->ok($message, [
            'items' => $result['items'],
            'pagination' => [
                'total' => $result['total'],
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
            ],
        ]);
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
