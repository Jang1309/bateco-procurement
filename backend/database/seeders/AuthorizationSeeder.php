<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\AuthIdentityClient;
use App\Services\InternalAuthorizationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AuthorizationSeeder extends Seeder
{
    /** @var list<string> */
    private const FULL_ACCESS_USERNAMES = ['hieudm', 'tuandh'];

    public function run(): void
    {
        $now = now();

        $this->seedCatalog($now);
        $this->seedInternalUserAccess($now);

        // Ghi thẳng vào bảng quyền nên phải tự xóa cache, nếu không app vẫn dùng quyền cũ tới 5 phút.
        app(InternalAuthorizationService::class)->flush();
    }

    private function seedCatalog($now): void
    {
        DB::connection('procurement')->table('modules')
            ->where('code', 'BUSINESS_PLAN')
            ->update([
                'code' => config('auth.authz.MODULE_REQUEST_INQUIRY'),
                'name_vi' => 'Yêu cầu hỏi hàng',
                'name_en' => 'Request Inquiry',
                'route' => '/goods-requests/request-inquiry',
                'updated_at' => $now,
            ]);

        foreach ($this->modules() as $row) {
            $existing = DB::connection('procurement')->table('modules')->where('code', $row['code'])->first();
            $payload = [
                'name_vi' => $row['name_vi'],
                'name_en' => $row['name_en'],
                'route' => $row['route'],
                'is_active' => true,
                'updated_at' => $now,
            ];

            if ($existing) {
                DB::connection('procurement')->table('modules')->where('id', $existing->id)->update($payload);
            } else {
                DB::connection('procurement')->table('modules')->insert(array_merge($payload, [
                    'code' => $row['code'],
                    'created_at' => $now,
                ]));
            }
        }

        $moduleIds = DB::connection('procurement')->table('modules')->pluck('id', 'code');

        foreach ($this->functionsByModule() as $moduleCode => $functions) {
            $moduleId = (int) ($moduleIds[$moduleCode] ?? 0);
            if ($moduleId < 1) {
                continue;
            }

            foreach ($functions as $fn) {
                DB::connection('procurement')->table('module_functions')->updateOrInsert(
                    ['module_id' => $moduleId, 'code' => $fn['code']],
                    [
                        'name_vi' => $fn['name_vi'],
                        'name_en' => $fn['name_en'],
                        'is_active' => true,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }

        // Retire obsolete Quotation Review permissions (no longer seeded as active).
        $reviewModuleId = (int) ($moduleIds[config('auth.authz.MODULE_QUOTATION_REVIEW')] ?? 0);
        if ($reviewModuleId > 0) {
            DB::connection('procurement')->table('module_functions')
                ->where('module_id', $reviewModuleId)
                ->whereIn('code', ['APPROVE_L2', 'QC_SYNC_RESOLVE'])
                ->update([
                    'is_active' => false,
                    'updated_at' => $now,
                ]);
        }
    }

    private function seedInternalUserAccess($now): void
    {
        /** @var InternalAuthorizationService $authorization */
        $authorization = app(InternalAuthorizationService::class);

        // Users live in the Auth app's DB, not necessarily this one.
        $users = app(AuthIdentityClient::class)->users(['ids' => User::allIds(), 'types' => ['internal']]);

        foreach ($users as $user) {
            $username = (string) $user->username;
            $userId = (int) $user->id;
            $fullAccess = in_array($username, self::FULL_ACCESS_USERNAMES, true);

            // Same org source as runtime checks, else grants land on a job position the user never resolves to.
            $org = $authorization->resolveOrganization($user);
            $departmentId = (int) ($org['department_id'] ?? 0);
            $jobPositionId = trim((string) ($org['job_position_id'] ?? ''));

            if ($departmentId < 1 || $jobPositionId === '') {
                Log::warning('authorization_seeder_org_missing', [
                    'user_id' => $userId,
                    'username' => $username,
                ]);

                continue;
            }

            $excluded = [
                config('auth.authz.MODULE_INVENTORY_DASHBOARD'),
                config('auth.authz.MODULE_INVENTORY_SESSION'),
                config('auth.authz.MODULE_INVENTORY_REPORT'),
                config('auth.authz.MODULE_INVENTORY_CATALOG'),
            ];
            if (! $fullAccess) {
                $excluded = [
                    ...$excluded,
                    config('auth.authz.MODULE_INTERNAL_USER'),
                    config('auth.authz.MODULE_OTHER_USER'),
                    config('auth.authz.MODULE_ACCESS_CONTROL'),
                    config('auth.authz.MODULE_IMAGE_POSITION'),
                ];
            }

            $moduleCodes = array_values(array_filter(
                array_column($this->modules(), 'code'),
                static fn (string $code) => ! in_array($code, $excluded, true)
            ));

            $this->grantModules($departmentId, $jobPositionId, $moduleCodes, $now);
            $this->grantFunctions($userId, $moduleCodes, $now, $fullAccess);
        }
    }

    /**
     * @param  list<string>  $moduleCodes
     */
    private function grantModules(int $departmentId, string $jobPositionId, array $moduleCodes, $now): void
    {
        $ids = DB::connection('procurement')->table('modules')->whereIn('code', $moduleCodes)->pluck('id');
        foreach ($ids as $moduleId) {
            DB::connection('procurement')->table('job_position_module_access')->updateOrInsert(
                [
                    'department_id' => $departmentId,
                    'job_position_id' => $jobPositionId,
                    'module_id' => (int) $moduleId,
                ],
                ['updated_at' => $now, 'created_at' => $now]
            );
        }
    }

    /**
     * @param  list<string>  $moduleCodes
     */
    private function grantFunctions(int $userId, array $moduleCodes, $now, bool $fullAccess = false): void
    {
        $query = DB::connection('procurement')->table('module_functions as f')
            ->join('modules as m', 'm.id', '=', 'f.module_id')
            ->whereIn('m.code', $moduleCodes);

        if (! $fullAccess) {
            $query->where('f.code', '!=', config('auth.authz.FN_FORCE_COMPLETE'));
        }

        $ids = $query->pluck('f.id');
        foreach ($ids as $functionId) {
            DB::connection('procurement')->table('user_function_access')->updateOrInsert(
                [
                    'user_id' => $userId,
                    'function_id' => (int) $functionId,
                ],
                ['updated_at' => $now, 'created_at' => $now]
            );
        }
    }

    /**
     * @return list<array{code: string, name_vi: string, name_en: string, route: string}>
     */
    private function modules(): array
    {
        return [
            [
                'code' => config('auth.authz.MODULE_REQUEST_INQUIRY'),
                'name_vi' => 'Yêu cầu hỏi hàng',
                'name_en' => 'Request Inquiry',
                'route' => '/goods-requests/request-inquiry',
            ],
            [
                'code' => config('auth.authz.MODULE_REQUEST_PURCHASE'),
                'name_vi' => 'Yêu cầu mua hàng',
                'name_en' => 'Purchase request',
                'route' => '/goods-requests/purchase-request',
            ],
            [
                'code' => config('auth.authz.MODULE_REQUEST_PURCHASE_EXCEPTION'),
                'name_vi' => 'Yêu cầu mua hàng ngoại lệ',
                'name_en' => 'Exception purchase request',
                'route' => '/goods-requests/purchase-request-exception',
            ],
            [
                'code' => config('auth.authz.MODULE_PURCHASE_ORDER'),
                'name_vi' => 'Đơn đặt hàng mua',
                'name_en' => 'Purchase orders',
                'route' => '/purchase-orders/purchase-order',
            ],
            [
                'code' => config('auth.authz.MODULE_QUOTATION_REQUEST'),
                'name_vi' => 'Yêu cầu báo giá',
                'name_en' => 'Quotation request',
                'route' => '/quote-management/quotation-request',
            ],
            [
                'code' => config('auth.authz.MODULE_QUOTATION'),
                'name_vi' => 'Quản lý báo giá',
                'name_en' => 'Quotations',
                'route' => '/quote-management/quotation',
            ],
            [
                'code' => config('auth.authz.MODULE_QUOTATION_REVIEW'),
                'name_vi' => 'Phiếu đánh giá báo giá',
                'name_en' => 'Quotation review',
                'route' => '/quote-management/quotation-review',
            ],
            [
                'code' => config('auth.authz.MODULE_SUPPLIER'),
                'name_vi' => 'Nhà cung cấp',
                'name_en' => 'Suppliers',
                'route' => '/catalog/supplier',
            ],
            [
                'code' => config('auth.authz.MODULE_CURRENCY'),
                'name_vi' => 'Tiền tệ',
                'name_en' => 'Currencies',
                'route' => '/catalog/currency',
            ],
            [
                'code' => config('auth.authz.MODULE_PURCHASE_GOODS_PRICE'),
                'name_vi' => 'Bảng giá trị hàng mua',
                'name_en' => 'Purchase goods price',
                'route' => '/purchase-goods-price',
            ],
            [
                'code' => config('auth.authz.MODULE_INTERNAL_USER'),
                'name_vi' => 'Tài khoản nội bộ',
                'name_en' => 'Internal users',
                'route' => '/internal',
            ],
            [
                'code' => config('auth.authz.MODULE_OTHER_USER'),
                'name_vi' => 'Tài khoản khác',
                'name_en' => 'Other users',
                'route' => '/other',
            ],
            [
                'code' => config('auth.authz.MODULE_ACCESS_CONTROL'),
                'name_vi' => 'Phân quyền',
                'name_en' => 'Access control',
                'route' => '/access-control',
            ],
            [
                'code' => config('auth.authz.MODULE_IMAGE_POSITION'),
                'name_vi' => 'Sắp xếp vị trí ảnh',
                'name_en' => 'Image position',
                'route' => '/image-position',
            ],
            [
                'code' => config('auth.authz.MODULE_INVENTORY_DASHBOARD'),
                'name_vi' => 'Tổng quan kiểm kê',
                'name_en' => 'Inventory dashboard',
                'route' => '/inventory/dashboard',
            ],
            [
                'code' => config('auth.authz.MODULE_INVENTORY_SESSION'),
                'name_vi' => 'Đợt kiểm kê',
                'name_en' => 'Inventory sessions',
                'route' => '/inventory/sessions',
            ],
            [
                'code' => config('auth.authz.MODULE_INVENTORY_REPORT'),
                'name_vi' => 'Báo cáo kiểm kê',
                'name_en' => 'Inventory reports',
                'route' => '/inventory/reports',
            ],
            [
                'code' => config('auth.authz.MODULE_INVENTORY_CATALOG'),
                'name_vi' => 'Danh mục kiểm kê',
                'name_en' => 'Inventory catalog',
                'route' => '/inventory/catalog',
            ],
        ];
    }

    /**
     * @return array<string, list<array{code: string, name_vi: string, name_en: string}>>
     */
    private function functionsByModule(): array
    {
        return [
            config('auth.authz.MODULE_REQUEST_INQUIRY') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
            ],
            config('auth.authz.MODULE_REQUEST_PURCHASE') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
            ],
            config('auth.authz.MODULE_REQUEST_PURCHASE_EXCEPTION') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
            ],
            config('auth.authz.MODULE_PURCHASE_ORDER') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
            ],
            config('auth.authz.MODULE_QUOTATION_REQUEST') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_SEND'), 'name_vi' => 'Gửi NCC', 'name_en' => 'Send'],
                ['code' => config('auth.authz.FN_COMPLETE'), 'name_vi' => 'Hoàn thành', 'name_en' => 'Complete'],
                ['code' => config('auth.authz.FN_FORCE_COMPLETE'), 'name_vi' => 'Ép hoàn thành (bypass Review)', 'name_en' => 'Force complete (bypass Review)'],
                ['code' => config('auth.authz.FN_CANCEL'), 'name_vi' => 'Hủy RFQ', 'name_en' => 'Cancel'],
                ['code' => config('auth.authz.FN_EXTEND'), 'name_vi' => 'Gia hạn', 'name_en' => 'Extend'],
                ['code' => config('auth.authz.FN_ADD_LINE'), 'name_vi' => 'Thêm dòng', 'name_en' => 'Add line'],
                ['code' => config('auth.authz.FN_DELETE_LINE'), 'name_vi' => 'Xóa dòng', 'name_en' => 'Delete line'],
                ['code' => config('auth.authz.FN_CANCEL_LINE'), 'name_vi' => 'Hủy dòng', 'name_en' => 'Cancel line'],
                ['code' => config('auth.authz.FN_CANCEL_QUOTATION'), 'name_vi' => 'Hủy báo giá', 'name_en' => 'Cancel quotation'],
            ],
            config('auth.authz.MODULE_QUOTATION') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_RETURN'), 'name_vi' => 'Trả lại NCC', 'name_en' => 'Return'],
                ['code' => config('auth.authz.FN_CANCEL'), 'name_vi' => 'Hủy báo giá', 'name_en' => 'Cancel'],
                ['code' => config('auth.authz.FN_CANCEL_LINE'), 'name_vi' => 'Hủy dòng', 'name_en' => 'Cancel line'],
                ['code' => config('auth.authz.FN_EXTEND'), 'name_vi' => 'Gia hạn', 'name_en' => 'Extend'],
            ],
            config('auth.authz.MODULE_QUOTATION_REVIEW') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_RUN_EVALUATION'), 'name_vi' => 'Chạy đánh giá', 'name_en' => 'Run evaluation'],
                ['code' => config('auth.authz.FN_SUBMIT'), 'name_vi' => 'Gửi duyệt', 'name_en' => 'Submit'],
                ['code' => config('auth.authz.FN_APPROVE'), 'name_vi' => 'Phê duyệt', 'name_en' => 'Approve'],
                ['code' => config('auth.authz.FN_REJECT'), 'name_vi' => 'Từ chối', 'name_en' => 'Reject'],
                ['code' => config('auth.authz.FN_CANCEL'), 'name_vi' => 'Hủy phiếu', 'name_en' => 'Cancel'],
                ['code' => config('auth.authz.FN_MANAGE_SKILL'), 'name_vi' => 'Quản lý tiêu chí', 'name_en' => 'Manage skills'],
            ],
            config('auth.authz.MODULE_SUPPLIER') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_USER_VIEW'), 'name_vi' => 'Xem nhân viên NCC', 'name_en' => 'View supplier users'],
                ['code' => config('auth.authz.FN_USER_CREATE'), 'name_vi' => 'Tạo nhân viên NCC', 'name_en' => 'Create supplier user'],
                ['code' => config('auth.authz.FN_USER_UPDATE'), 'name_vi' => 'Sửa nhân viên NCC', 'name_en' => 'Update supplier user'],
                ['code' => config('auth.authz.FN_USER_DELETE'), 'name_vi' => 'Xóa nhân viên NCC', 'name_en' => 'Delete supplier user'],
            ],
            config('auth.authz.MODULE_CURRENCY') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_DELETE'), 'name_vi' => 'Xóa', 'name_en' => 'Delete'],
            ],
            config('auth.authz.MODULE_PURCHASE_GOODS_PRICE') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_IMPORT'), 'name_vi' => 'Import Excel', 'name_en' => 'Import'],
                ['code' => config('auth.authz.FN_VIEW_IMPORT_STATUS'), 'name_vi' => 'Xem trạng thái import', 'name_en' => 'View import status'],
                ['code' => config('auth.authz.FN_VIEW_IMPORT_ERRORS'), 'name_vi' => 'Xem lỗi import', 'name_en' => 'View import errors'],
                ['code' => config('auth.authz.FN_DOWNLOAD_ORIGINAL'), 'name_vi' => 'Tải file gốc', 'name_en' => 'Download original'],
            ],
            config('auth.authz.MODULE_INTERNAL_USER') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_DELETE'), 'name_vi' => 'Xóa', 'name_en' => 'Delete'],
            ],
            config('auth.authz.MODULE_OTHER_USER') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_DELETE'), 'name_vi' => 'Xóa', 'name_en' => 'Delete'],
                ['code' => config('auth.authz.FN_PROMOTE'), 'name_vi' => 'Chuyển sang nội bộ', 'name_en' => 'Promote'],
            ],
            config('auth.authz.MODULE_ACCESS_CONTROL') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Cập nhật', 'name_en' => 'Update'],
            ],
            config('auth.authz.MODULE_IMAGE_POSITION') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Cập nhật', 'name_en' => 'Update'],
            ],
            config('auth.authz.MODULE_INVENTORY_DASHBOARD') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
            ],
            config('auth.authz.MODULE_INVENTORY_SESSION') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_DELETE'), 'name_vi' => 'Xóa', 'name_en' => 'Delete'],
                ['code' => config('auth.authz.FN_IMPORT'), 'name_vi' => 'Import', 'name_en' => 'Import'],
                ['code' => config('auth.authz.FN_EXPORT'), 'name_vi' => 'Xuất', 'name_en' => 'Export'],
                ['code' => config('auth.authz.FN_MANAGE_MEMBERS'), 'name_vi' => 'Quản lý thành viên', 'name_en' => 'Manage members'],
                ['code' => config('auth.authz.FN_START'), 'name_vi' => 'Bắt đầu', 'name_en' => 'Start'],
                ['code' => config('auth.authz.FN_ADD_LINE'), 'name_vi' => 'Thêm dòng', 'name_en' => 'Add line'],
                ['code' => config('auth.authz.FN_DELETE_LINE'), 'name_vi' => 'Xóa dòng', 'name_en' => 'Delete line'],
                ['code' => config('auth.authz.FN_COUNT'), 'name_vi' => 'Kiểm đếm', 'name_en' => 'Count'],
                ['code' => config('auth.authz.FN_SUBMIT'), 'name_vi' => 'Gửi duyệt', 'name_en' => 'Submit'],
                ['code' => config('auth.authz.FN_APPROVE'), 'name_vi' => 'Phê duyệt', 'name_en' => 'Approve'],
                ['code' => config('auth.authz.FN_REJECT'), 'name_vi' => 'Yêu cầu đếm lại', 'name_en' => 'Reject'],
                ['code' => config('auth.authz.FN_COMPLETE'), 'name_vi' => 'Hoàn thành', 'name_en' => 'Complete'],
                ['code' => config('auth.authz.FN_CANCEL'), 'name_vi' => 'Hủy', 'name_en' => 'Cancel'],
                ['code' => config('auth.authz.FN_VIEW_IMPORT_STATUS'), 'name_vi' => 'Xem trạng thái import', 'name_en' => 'View import status'],
                ['code' => config('auth.authz.FN_VIEW_IMPORT_ERRORS'), 'name_vi' => 'Xem lỗi import', 'name_en' => 'View import errors'],
                ['code' => config('auth.authz.FN_DOWNLOAD_ORIGINAL'), 'name_vi' => 'Tải file gốc', 'name_en' => 'Download original'],
                ['code' => config('auth.authz.FN_VIEW_BOOK_QUANTITY'), 'name_vi' => 'Xem số lượng sổ sách', 'name_en' => 'View book quantity'],
                ['code' => config('auth.authz.FN_UPDATE_BOOK_QUANTITY'), 'name_vi' => 'Sửa số lượng sổ sách', 'name_en' => 'Update book quantity'],
                ['code' => config('auth.authz.FN_IMPORT_BOOK_QUANTITY'), 'name_vi' => 'Import số lượng sổ sách', 'name_en' => 'Import book quantity'],
                ['code' => config('auth.authz.FN_EXPORT_BOOK_QUANTITY'), 'name_vi' => 'Xuất số lượng sổ sách', 'name_en' => 'Export book quantity'],
            ],
            config('auth.authz.MODULE_INVENTORY_REPORT') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_EXPORT'), 'name_vi' => 'Xuất', 'name_en' => 'Export'],
            ],
            config('auth.authz.MODULE_INVENTORY_CATALOG') => [
                ['code' => config('auth.authz.FN_VIEW'), 'name_vi' => 'Xem', 'name_en' => 'View'],
                ['code' => config('auth.authz.FN_CREATE'), 'name_vi' => 'Tạo', 'name_en' => 'Create'],
                ['code' => config('auth.authz.FN_UPDATE'), 'name_vi' => 'Sửa', 'name_en' => 'Update'],
                ['code' => config('auth.authz.FN_DELETE'), 'name_vi' => 'Xóa hoặc ngừng dùng', 'name_en' => 'Delete or deactivate'],
            ],
        ];
    }
}
