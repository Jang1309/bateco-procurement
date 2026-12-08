<?php

namespace Tests\Unit\Auth;

use App\Http\Middleware\AuthenticateViaAuth;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\AuthIdentityClient;
use App\Services\InternalAuthorizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cache giữa các request cho kiểm tra token (Identity) và phân quyền (Bravo + bảng quyền).
 */
class AuthCachingTest extends TestCase
{
    private int $bravoCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'services.identity.url' => 'http://identity.test',
            'services.identity.client_id' => 'procurement-web',
            'services.identity.client_secret' => 'secret',
        ]);
    }

    private function introspect(string $token): int
    {
        $request = Request::create('/api/inventory/sessions', 'GET');
        $request->headers->set('Authorization', 'Bearer '.$token);
        $seen = 0;
        $response = $this->app->make(AuthenticateViaAuth::class)->handle($request, function (Request $request) use (&$seen) {
            $seen = (int) $request->user()->id;

            return response('ok');
        });

        return $response->getStatusCode() === 200 ? $seen : -$response->getStatusCode();
    }

    private function fakeIdentity(int $status = 200): void
    {
        Http::fake([
            'identity.test/api/auth/introspect' => Http::response(
                $status === 200 ? ['user' => ['id' => 4242, 'username' => 'kiemke', 'type' => 'internal'], 'token_abilities' => ['*']] : ['message' => 'no'],
                $status,
            ),
        ]);
    }

    public function test_successful_introspection_is_reused_per_token_within_ttl(): void
    {
        config(['services.identity.introspect_cache_seconds' => 60]);
        $this->fakeIdentity();

        $this->assertSame(4242, $this->introspect('token-a'));
        $this->assertSame(4242, $this->introspect('token-a'));
        Http::assertSentCount(1);

        $this->assertSame(4242, $this->introspect('token-b'));
        Http::assertSentCount(2);

        // Token không được lưu dạng rõ trong khóa cache.
        $this->assertFalse(Cache::has('auth:introspect:token-a'));
    }

    public function test_failed_introspection_is_not_cached(): void
    {
        config(['services.identity.introspect_cache_seconds' => 60]);
        $this->fakeIdentity(401);

        $this->assertSame(-401, $this->introspect('bad'));
        $this->assertSame(-401, $this->introspect('bad'));
        Http::assertSentCount(2);
    }

    public function test_zero_ttl_disables_the_introspection_cache(): void
    {
        config(['services.identity.introspect_cache_seconds' => 0]);
        $this->fakeIdentity();

        $this->introspect('token-a');
        $this->introspect('token-a');
        Http::assertSentCount(2);
    }

    private function authorization(): InternalAuthorizationService
    {
        $repository = \Mockery::mock(UserRepository::class);
        $repository->shouldReceive('bravoOrganizationByUsername')->andReturnUsing(function (string $username) {
            $this->bravoCalls++;

            return ['dept_id' => 77, 'row_id_job_position' => 'CV-TEST', 'dept_name' => 'Kho', 'job_position_name' => 'Thủ kho'];
        });

        // Mỗi request HTTP có một instance mới: dựng lại để chỉ còn cache giữa các request.
        return new InternalAuthorizationService($repository);
    }

    private function user(): User
    {
        return (new AuthIdentityClient)->userFromRow(['id' => 4243, 'username' => 'kiemke', 'type' => 'internal']);
    }

    /** @return array{0: int, 1: int} module id, function id */
    private function seedPermission(): array
    {
        $db = DB::connection('procurement');
        $now = now();
        $code = 'TMOD'.random_int(10000, 99999);
        $moduleId = $db->table('modules')->insertGetId(['code' => $code, 'name_vi' => 'M', 'name_en' => 'M', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $functionId = $db->table('module_functions')->insertGetId(['module_id' => $moduleId, 'code' => 'VIEW', 'name_vi' => 'Xem', 'name_en' => 'View', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $db->table('job_position_module_access')->insert(['department_id' => 77, 'job_position_id' => 'CV-TEST', 'module_id' => $moduleId, 'created_at' => $now, 'updated_at' => $now]);
        $db->table('user_function_access')->insert(['user_id' => 4243, 'function_id' => $functionId, 'created_at' => $now, 'updated_at' => $now]);

        return [$moduleId, $functionId];
    }

    public function test_permissions_are_cached_across_requests_and_cleared_when_changed_in_the_app(): void
    {
        config(['auth.authz_cache_seconds' => 300]);
        $db = DB::connection('procurement');
        $db->beginTransaction();
        try {
            [$moduleId, $functionId] = $this->seedPermission();
            $code = (string) $db->table('modules')->where('id', $moduleId)->value('code');

            $this->assertTrue($this->authorization()->can($this->user(), $code, 'VIEW'));
            $this->assertTrue($this->authorization()->can($this->user(), $code, 'VIEW'));
            $this->assertSame(1, $this->bravoCalls, 'request thứ hai vẫn hỏi Bravo');

            // Gỡ quyền trực tiếp trong DB: cache vẫn giữ quyền cũ cho tới khi hết hạn hoặc bị xóa.
            $db->table('user_function_access')->where('user_id', 4243)->where('function_id', $functionId)->delete();
            $this->assertTrue($this->authorization()->can($this->user(), $code, 'VIEW'));

            // AccessControlService gọi forgetUser sau khi đổi quyền user: có hiệu lực ngay.
            $this->authorization()->forgetUser(4243);
            $this->assertFalse($this->authorization()->can($this->user(), $code, 'VIEW'));

            // flush (đổi quyền theo phòng ban/chức vụ) làm mất hiệu lực cache của mọi user.
            $db->table('user_function_access')->insert(['user_id' => 4243, 'function_id' => $functionId, 'created_at' => now(), 'updated_at' => now()]);
            $this->assertFalse($this->authorization()->can($this->user(), $code, 'VIEW'));
            $this->authorization()->flush();
            $this->assertTrue($this->authorization()->can($this->user(), $code, 'VIEW'));
        } finally {
            $db->rollBack();
        }
    }

    public function test_zero_ttl_disables_the_permission_cache(): void
    {
        config(['auth.authz_cache_seconds' => 0]);
        $db = DB::connection('procurement');
        $db->beginTransaction();
        try {
            [$moduleId] = $this->seedPermission();
            $code = (string) $db->table('modules')->where('id', $moduleId)->value('code');
            $this->authorization()->can($this->user(), $code, 'VIEW');
            $this->authorization()->can($this->user(), $code, 'VIEW');
            $this->assertSame(2, $this->bravoCalls);
        } finally {
            $db->rollBack();
        }
    }
}
