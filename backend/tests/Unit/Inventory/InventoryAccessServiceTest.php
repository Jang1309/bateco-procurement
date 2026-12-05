<?php

namespace Tests\Unit\Inventory;

use App\Models\User;
use App\Services\InternalAuthorizationService;
use App\Services\Inventory\InventoryAccessService;
use Tests\TestCase as ApplicationTestCase;

class InventoryAccessServiceTest extends ApplicationTestCase
{
    public function test_count_permission_hides_book_quantity_even_when_view_is_granted(): void
    {
        $service = $this->service([
            'INVENTORY_SESSION|COUNT',
            'INVENTORY_SESSION|VIEW_BOOK_QUANTITY',
            'INVENTORY_SESSION|EXPORT_BOOK_QUANTITY',
        ]);
        $user = $this->user();

        $this->assertFalse($service->canViewBookQuantity($user));
        $this->assertFalse($service->canExportBookQuantity($user));
    }

    public function test_book_quantity_is_visible_without_count_permission(): void
    {
        $service = $this->service([
            'INVENTORY_SESSION|VIEW_BOOK_QUANTITY',
            'INVENTORY_SESSION|EXPORT_BOOK_QUANTITY',
        ]);
        $user = $this->user();

        $this->assertTrue($service->canViewBookQuantity($user));
        $this->assertTrue($service->canExportBookQuantity($user));
    }

    public function test_counter_can_read_lookups_without_catalog_admin(): void
    {
        $service = $this->service(['INVENTORY_SESSION|COUNT']);

        $this->assertTrue($service->canReadLookups($this->user()));
        $this->assertFalse($service->canManageCatalog($this->user()));
    }

    public function test_locked_session_blocks_line_actions(): void
    {
        $service = $this->service(['INVENTORY_SESSION|COUNT']);

        $this->assertTrue($service->sessionIsLocked('completed'));
        $this->assertTrue($service->sessionIsLocked('cancelled'));
        $this->assertFalse($service->lineActionAllowed($this->user(), 'completed', 'pending', 'count'));
    }

    public function test_approver_cannot_be_the_counter_of_the_same_line(): void
    {
        $service = $this->service(['INVENTORY_SESSION|APPROVE']);
        $user = $this->user();

        $this->assertFalse($service->lineActionAllowed($user, 'in_progress', 'pending_review', 'approve', 7));
        $this->assertTrue($service->lineActionAllowed($user, 'in_progress', 'pending_review', 'approve', 8));
    }

    public function test_catalog_api_rejects_a_request_without_a_token(): void
    {
        $this->getJson('/api/inventory/warehouses')->assertUnauthorized();
    }

    public function test_delete_line_only_while_pending_and_session_is_open(): void
    {
        $service = $this->service(['INVENTORY_SESSION|DELETE_LINE']);
        $user = $this->user();

        $this->assertTrue($service->lineActionAllowed($user, 'draft', 'pending', 'delete_line'));
        $this->assertFalse($service->lineActionAllowed($user, 'in_progress', 'counted', 'delete_line'));
        $this->assertFalse($service->lineActionAllowed($user, 'pending_review', 'pending', 'delete_line'));
    }

    /**
     * @param  list<string>  $grants
     */
    private function service(array $grants): InventoryAccessService
    {
        $authorization = $this->createMock(InternalAuthorizationService::class);
        $authorization->method('can')->willReturnCallback(
            static function ($user, string $module, string $function) use ($grants): bool {
                return in_array($module.'|'.$function, $grants, true);
            }
        );

        return new InventoryAccessService($authorization);
    }

    private function user(): User
    {
        $user = new User;
        $user->id = 7;
        $user->type = 'internal';

        return $user;
    }
}
