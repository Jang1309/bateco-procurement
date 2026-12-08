<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class InternalAuthorizationService
{
    private const CACHE_VERSION_KEY = 'authz:version';

    private array $orgCache = [];

    /** @var array<string, bool> */
    private array $canCache = [];

    /** @var array<int, list<string>> */
    private array $moduleCache = [];

    /** @var array<int, array<string, list<string>>> */
    private array $functionCache = [];

    public function __construct(
        private readonly UserRepository $userRepository,
    ) {}

    public function can(?User $user, string $moduleCode, string $functionCode): bool
    {
        if ($user === null || ! $user->isInternalLike()) {
            return false;
        }

        $moduleCode = strtoupper(trim($moduleCode));
        $functionCode = strtoupper(trim($functionCode));
        $cacheKey = ((int) $user->id).'|'.$moduleCode.'|'.$functionCode;
        if (array_key_exists($cacheKey, $this->canCache)) {
            return $this->canCache[$cacheKey];
        }

        return $this->canCache[$cacheKey] = $this->evaluate($user, $moduleCode, $functionCode);
    }

    public function authorize(?User $user, string $moduleCode, string $functionCode): void
    {
        abort_unless(
            $this->can($user, $moduleCode, $functionCode),
            403,
            __('api.exceptions.forbidden')
        );
    }

    /** @return list<string> */
    public function accessibleModules(?User $user): array
    {
        if ($user === null || ! $user->isInternalLike()) {
            return [];
        }

        $userId = (int) $user->id;
        if (array_key_exists($userId, $this->moduleCache)) {
            return $this->moduleCache[$userId];
        }

        return $this->moduleCache[$userId] = $this->remember('modules', $userId, fn () => $this->loadModules($user));
    }

    /** @return list<string> */
    private function loadModules(User $user): array
    {
        $org = $this->resolveOrganization($user);
        if ($org === null) {
            return [];
        }

        return DB::connection('procurement')->table('job_position_module_access as jpma')
            ->join('modules as m', 'm.id', '=', 'jpma.module_id')
            ->where('jpma.department_id', $org['department_id'])
            ->where('jpma.job_position_id', $org['job_position_id'])
            ->where('m.is_active', true)
            ->orderBy('m.id')
            ->pluck('m.code')
            ->map(static fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->values()
            ->all();
    }

    /** @return array<string, list<string>> */
    public function allowedFunctions(?User $user): array
    {
        if ($user === null || ! $user->isInternalLike()) {
            return [];
        }

        $userId = (int) $user->id;
        if (array_key_exists($userId, $this->functionCache)) {
            return $this->functionCache[$userId];
        }

        return $this->functionCache[$userId] = $this->remember('functions', $userId, fn () => $this->loadFunctions($user));
    }

    /** @return array<string, list<string>> */
    private function loadFunctions(User $user): array
    {
        $userId = (int) $user->id;
        $org = $this->resolveOrganization($user);
        if ($org === null) {
            return [];
        }

        $rows = DB::connection('procurement')->table('user_function_access as ufa')
            ->join('module_functions as f', 'f.id', '=', 'ufa.function_id')
            ->join('modules as m', 'm.id', '=', 'f.module_id')
            ->join('job_position_module_access as jpma', function ($join) use ($org): void {
                $join->on('jpma.module_id', '=', 'm.id')
                    ->where('jpma.department_id', '=', $org['department_id'])
                    ->where('jpma.job_position_id', '=', $org['job_position_id']);
            })
            ->where('ufa.user_id', $userId)
            ->where('f.is_active', true)
            ->where('m.is_active', true)
            ->select(['m.code as module_code', 'f.code as function_code'])
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $module = strtoupper(trim((string) $row->module_code));
            $fn = strtoupper(trim((string) $row->function_code));
            if ($module === '' || $fn === '') {
                continue;
            }
            $map[$module] ??= [];
            if (! in_array($fn, $map[$module], true)) {
                $map[$module][] = $fn;
            }
        }

        return $map;
    }

    /**
     * @return array{department_id: int, job_position_id: string, department_name: string, job_position_name: string}|null
     */
    public function resolveOrganization(?User $user): ?array
    {
        if ($user === null || ! $user->isInternalLike()) {
            return null;
        }

        $userId = (int) $user->id;
        if (array_key_exists($userId, $this->orgCache)) {
            return $this->orgCache[$userId];
        }

        // Read org from this app's Bravo (BRAVO_DB_*) so RBAC follows the same ERP as PMSX; Auth may point elsewhere.
        $org = $this->remember('org', $userId, function () use ($user, $userId) {
            $org = $this->resolveOrganizationFromBravo($user)
                ?? app(\App\Services\AuthIdentityClient::class)->call('organization', ['id' => $userId]);

            return is_array($org) ? $org : null;
        });

        return $this->orgCache[$userId] = $org;
    }

    /**
     * @return array{department_id: int, job_position_id: string, department_name: string, job_position_name: string}|null
     */
    private function resolveOrganizationFromBravo(User $user): ?array
    {
        $username = trim((string) $user->username);
        $profile = $username === '' ? null : $this->userRepository->bravoOrganizationByUsername($username);
        $departmentId = (int) ($profile['dept_id'] ?? 0);
        $jobPositionId = trim((string) ($profile['row_id_job_position'] ?? ''));
        if ($departmentId < 1 || $jobPositionId === '') {
            return null;
        }

        return [
            'department_id' => $departmentId,
            'job_position_id' => $jobPositionId,
            'department_name' => trim((string) ($profile['dept_name'] ?? '')),
            'job_position_name' => trim((string) ($profile['job_position_name'] ?? '')),
        ];
    }

    /**
     * @return array{department_id: int, job_position_id: string, department_name: string, job_position_name: string}|null
     */
    private function resolveOrganizationFromLocalProfile(User $user): ?array
    {
        $user->loadMissing('profile');
        $profile = $user->profile;
        if ($profile === null) {
            return null;
        }

        $departmentId = (int) ($profile->dept_id ?? 0);
        $jobPositionId = trim((string) ($profile->row_id_job_position ?? ''));
        if ($departmentId < 1 || $jobPositionId === '') {
            return null;
        }

        return [
            'department_id' => $departmentId,
            'job_position_id' => $jobPositionId,
            'department_name' => trim((string) ($this->userRepository->bravoResolveDeptName($departmentId) ?? '')),
            'job_position_name' => trim((string) ($this->userRepository->bravoResolveHrmOtherName($jobPositionId, 'CVU') ?? '')),
        ];
    }

    /** @return array{modules: list<string>, functions: array<string, list<string>>} */
    public function accessPayload(?User $user): array
    {
        return [
            'modules' => $this->accessibleModules($user),
            'functions' => $this->allowedFunctions($user),
        ];
    }

    public function hasModule(?User $user, string $moduleCode): bool
    {
        return in_array(strtoupper(trim($moduleCode)), $this->accessibleModules($user), true);
    }

    /** @return list<int> */
    public function userIdsWithFunction(string $moduleCode, string $functionCode): array
    {
        $moduleCode = strtoupper(trim($moduleCode));
        $functionCode = strtoupper(trim($functionCode));

        $candidateIds = DB::connection('procurement')->table('user_function_access as ufa')
            ->join('module_functions as f', 'f.id', '=', 'ufa.function_id')
            ->join('modules as m', 'm.id', '=', 'f.module_id')
            ->where('m.code', $moduleCode)
            ->where('f.code', $functionCode)
            ->where('f.is_active', true)
            ->where('m.is_active', true)
            ->distinct()
            ->pluck('ufa.user_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->values()
            ->all();

        if ($candidateIds === []) {
            return [];
        }

        $users = app(\App\Services\AuthIdentityClient::class)->users([
            'ids' => $candidateIds,
            'types' => ['internal', 'other'],
        ]);
        if ($users->isEmpty()) {
            return [];
        }

        $out = [];
        foreach ($users as $user) {
            if ($this->can($user, $moduleCode, $functionCode)) {
                $out[] = (int) $user->id;
            }
        }

        return $out;
    }

    public function forgetUser(int $userId): void
    {
        unset(
            $this->orgCache[$userId],
            $this->moduleCache[$userId],
            $this->functionCache[$userId],
        );
        if ($this->cacheSeconds() > 0) {
            $version = $this->cacheVersion();
            foreach (['org', 'modules', 'functions'] as $kind) {
                Cache::forget($this->cacheKey($version, $kind, $userId));
            }
        }
        $prefix = $userId.'|';
        foreach (array_keys($this->canCache) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->canCache[$key]);
            }
        }
    }

    public function flush(): void
    {
        $this->orgCache = [];
        $this->moduleCache = [];
        $this->functionCache = [];
        $this->canCache = [];
        if ($this->cacheSeconds() > 0) {
            // Đổi phiên bản thay vì xóa từng khóa: mọi kết quả đã lưu của mọi user hết hiệu lực ngay.
            Cache::forever(self::CACHE_VERSION_KEY, $this->cacheVersion() + 1);
        }
    }

    /**
     * Lưu phòng ban, chức vụ, module và function của user giữa các request trong AUTHZ_CACHE_SECONDS giây.
     * Thay đổi quyền làm trong app này (AccessControlService) xóa cache ngay qua forgetUser/flush.
     * Thay đổi phòng ban, chức vụ trên Bravo có hiệu lực chậm tối đa bằng thời gian cache. 0 = tắt.
     *
     * @template T
     *
     * @param  Closure(): T  $load
     * @return T
     */
    private function remember(string $kind, int $userId, Closure $load): mixed
    {
        $seconds = $this->cacheSeconds();
        if ($seconds <= 0) {
            return $load();
        }
        $key = $this->cacheKey($this->cacheVersion(), $kind, $userId);
        $hit = Cache::get($key);
        if (is_array($hit) && array_key_exists('value', $hit)) {
            return $hit['value'];
        }
        $value = $load();
        // Bọc trong mảng để cả kết quả null (user không có phòng ban) cũng được lưu.
        Cache::put($key, ['value' => $value], $seconds);

        return $value;
    }

    private function cacheSeconds(): int
    {
        return max(0, (int) config('auth.authz_cache_seconds', 0));
    }

    private function cacheVersion(): int
    {
        return (int) Cache::get(self::CACHE_VERSION_KEY, 0);
    }

    private function cacheKey(int $version, string $kind, int $userId): string
    {
        return 'authz:v'.$version.':'.$kind.':'.$userId;
    }

    private function evaluate(User $user, string $moduleCode, string $functionCode): bool
    {
        $functions = $this->allowedFunctions($user);

        return in_array($functionCode, $functions[$moduleCode] ?? [], true);
    }
}
