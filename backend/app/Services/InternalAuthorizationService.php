<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;

class InternalAuthorizationService
{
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

        $org = $this->resolveOrganization($user);
        if ($org === null) {
            return $this->moduleCache[$userId] = [];
        }

        $codes = DB::connection('procurement')->table('job_position_module_access as jpma')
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

        return $this->moduleCache[$userId] = $codes;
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

        $org = $this->resolveOrganization($user);
        if ($org === null) {
            return $this->functionCache[$userId] = [];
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

        return $this->functionCache[$userId] = $map;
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
        $org = $this->resolveOrganizationFromBravo($user)
            ?? app(\App\Services\AuthIdentityClient::class)->call('organization', ['id' => $userId]);

        return $this->orgCache[$userId] = is_array($org) ? $org : null;
    }

    /**
     * @return array{department_id: int, job_position_id: string, department_name: string, job_position_name: string}|null
     */
    private function resolveOrganizationFromBravo(User $user): ?array
    {
        $username = trim((string) $user->username);
        $profile = $username === '' ? null : $this->userRepository->bravoInternalProfile($username);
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
    }

    private function evaluate(User $user, string $moduleCode, string $functionCode): bool
    {
        $functions = $this->allowedFunctions($user);

        return in_array($functionCode, $functions[$moduleCode] ?? [], true);
    }
}
