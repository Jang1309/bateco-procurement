<?php

namespace App\Services;

use App\Models\User;
use App\Support\LocalizedCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccessControlService
{
    public function __construct(
        private readonly InternalAuthorizationService $authorization,
        private readonly LookupService $lookupService,
    ) {}

    /** @return array{modules: list<array<string, mixed>>} */
    public function catalog(): array
    {
        $modules = DB::connection('procurement')->table('modules')->orderBy('id')->get();
        $functions = DB::connection('procurement')->table('module_functions')->orderBy('id')->get()->groupBy('module_id');

        return [
            'modules' => $modules->map(function ($row) use ($functions) {
                $payload = $this->mapModule($row);
                $payload['functions'] = collect($functions->get($row->id, collect()))
                    ->map(fn ($fn) => $this->mapFunction($fn))
                    ->values()
                    ->all();

                return $payload;
            })->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function jobPositionModuleRows(): array
    {
        $rows = DB::connection('procurement')->table('job_position_module_access as jpma')
            ->join('modules as m', 'm.id', '=', 'jpma.module_id')
            ->select([
                'jpma.department_id',
                'jpma.job_position_id',
                'jpma.module_id',
                'm.code as module_code',
            ])
            ->orderBy('jpma.department_id')
            ->orderBy('jpma.job_position_id')
            ->get();

        $deptNames = $this->departmentNameMap();
        $positionNames = $this->positionNameMap();

        $grouped = [];
        foreach ($rows as $row) {
            $key = ((int) $row->department_id).'|'.((string) $row->job_position_id);
            $grouped[$key] ??= [
                'department_id' => (int) $row->department_id,
                'department_name' => $deptNames[(int) $row->department_id] ?? '',
                'job_position_id' => (string) $row->job_position_id,
                'job_position_name' => $positionNames[(string) $row->job_position_id] ?? '',
                'module_ids' => [],
                'module_codes' => [],
            ];
            $grouped[$key]['module_ids'][] = (int) $row->module_id;
            $grouped[$key]['module_codes'][] = (string) $row->module_code;
        }

        return array_values($grouped);
    }

    /**
     * @param  list<int>  $moduleIds
     */
    public function syncJobPositionModules(int $departmentId, string $jobPositionId, array $moduleIds): void
    {
        $this->assertDepartmentExists($departmentId);
        $jobPositionId = trim($jobPositionId);
        $this->assertJobPositionExists($jobPositionId);
        $moduleIds = $this->normalizePositiveInts($moduleIds);
        $this->assertModuleIds($moduleIds);

        $previousModuleIds = DB::connection('procurement')->table('job_position_module_access')
            ->where('department_id', $departmentId)
            ->where('job_position_id', $jobPositionId)
            ->pluck('module_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        DB::connection('procurement')->transaction(function () use ($departmentId, $jobPositionId, $moduleIds, $previousModuleIds): void {
            DB::connection('procurement')->table('job_position_module_access')
                ->where('department_id', $departmentId)
                ->where('job_position_id', $jobPositionId)
                ->delete();
            $now = now();
            foreach ($moduleIds as $moduleId) {
                DB::connection('procurement')->table('job_position_module_access')->insert([
                    'department_id' => $departmentId,
                    'job_position_id' => $jobPositionId,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $removedModuleIds = array_values(array_diff($previousModuleIds, $moduleIds));
            if ($removedModuleIds !== []) {
                $this->pruneOrphanFunctionsForOrg($departmentId, $jobPositionId, $removedModuleIds);
            }
        });

        $this->authorization->flush();
    }

    /**
     * Drop user function grants for modules no longer assigned to this org.
     *
     * @param  list<int>  $removedModuleIds
     */
    private function pruneOrphanFunctionsForOrg(int $departmentId, string $jobPositionId, array $removedModuleIds): void
    {
        $functionIds = DB::connection('procurement')->table('module_functions')
            ->whereIn('module_id', $removedModuleIds)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        if ($functionIds === []) {
            return;
        }

        $candidateUserIds = DB::connection('procurement')->table('user_function_access')
            ->whereIn('function_id', $functionIds)
            ->distinct()
            ->pluck('user_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->values()
            ->all();

        if ($candidateUserIds === []) {
            return;
        }

        $users = app(\App\Services\AuthIdentityClient::class)->users([
            'ids' => $candidateUserIds,
            'types' => ['internal', 'other'],
        ]);

        foreach ($users as $user) {
            $org = $this->authorization->resolveOrganization($user);
            if ($org === null) {
                continue;
            }
            if (
                (int) $org['department_id'] !== $departmentId
                || (string) $org['job_position_id'] !== $jobPositionId
            ) {
                continue;
            }

            DB::connection('procurement')->table('user_function_access')
                ->where('user_id', (int) $user->id)
                ->whereIn('function_id', $functionIds)
                ->delete();
        }
    }

    /** @return list<array<string, mixed>> */
    public function userFunctionRows(): array
    {
        $rows = DB::connection('procurement')->table('user_function_access as ufa')
            ->join('module_functions as f', 'f.id', '=', 'ufa.function_id')
            ->join('modules as m', 'm.id', '=', 'f.module_id')
            ->select([
                'ufa.user_id',
                'ufa.function_id',
                'f.code as function_code',
                'm.id as module_id',
                'm.code as module_code',
            ])
            ->get();

        $userIds = $rows->pluck('user_id')->map(static fn ($id) => (int) $id)->unique()->filter()->values()->all();
        $users = $userIds === []
            ? collect()
            : app(\App\Services\AuthIdentityClient::class)->users([
                'ids' => $userIds,
                'types' => ['internal', 'other'],
            ])->keyBy(static fn ($user) => (int) $user->id);

        $grouped = [];
        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            $user = $users->get($userId);
            if ($user === null) {
                continue;
            }
            $grouped[$userId] ??= [
                'user_id' => $userId,
                'username' => (string) $user->username,
                'function_ids' => [],
                'functions' => [],
            ];
            $grouped[$userId]['function_ids'][] = (int) $row->function_id;
            $grouped[$userId]['functions'][] = [
                'id' => (int) $row->function_id,
                'code' => (string) $row->function_code,
                'module_id' => (int) $row->module_id,
                'module_code' => (string) $row->module_code,
            ];
        }

        $result = array_values($grouped);
        $order = [];
        foreach ($users->values() as $index => $user) {
            $order[(int) $user->id] = $index;
        }
        usort($result, static function (array $left, array $right) use ($order): int {
            return ($order[$left['user_id']] ?? PHP_INT_MAX) <=> ($order[$right['user_id']] ?? PHP_INT_MAX);
        });

        return $result;
    }

    /**
     * @param  list<int>  $functionIds
     */
    public function syncUserFunctions(int $userId, array $functionIds): void
    {
        $user = app(\App\Services\AuthIdentityClient::class)->users([
            'ids' => [$userId],
            'types' => ['internal', 'other'],
        ])->first();
        abort_if($user === null || ! $user->isInternalLike(), 422, __('api.access_control.val_user_invalid'));

        $org = $this->authorization->resolveOrganization($user);
        if ($org === null) {
            throw ValidationException::withMessages([
                'user_id' => [__('api.access_control.val_user_org_missing')],
            ]);
        }

        $functionIds = $this->normalizePositiveInts($functionIds);
        $this->assertFunctionsEffectiveForOrg($org['department_id'], $org['job_position_id'], $functionIds);

        DB::connection('procurement')->transaction(function () use ($userId, $functionIds): void {
            DB::connection('procurement')->table('user_function_access')->where('user_id', $userId)->delete();
            $now = now();
            foreach ($functionIds as $functionId) {
                DB::connection('procurement')->table('user_function_access')->insert([
                    'user_id' => $userId,
                    'function_id' => $functionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        $this->authorization->forgetUser($userId);
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function normalizePositiveInts(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $value = (int) $id;
            if ($value > 0) {
                $out[$value] = $value;
            }
        }

        return array_values($out);
    }

    private function assertDepartmentExists(int $departmentId): void
    {
        $found = collect($this->lookupService->departments())
            ->contains(fn (array $row) => (int) ($row['id'] ?? 0) === $departmentId);
        if (! $found) {
            throw ValidationException::withMessages([
                'department_id' => [__('api.access_control.val_department_invalid')],
            ]);
        }
    }

    private function assertJobPositionExists(string $jobPositionId): void
    {
        if ($jobPositionId === '') {
            throw ValidationException::withMessages([
                'job_position_id' => [__('api.access_control.val_position_invalid')],
            ]);
        }

        $found = collect($this->lookupService->positions())
            ->contains(fn (array $row) => (string) ($row['row_id'] ?? '') === $jobPositionId);
        if (! $found) {
            throw ValidationException::withMessages([
                'job_position_id' => [__('api.access_control.val_position_invalid')],
            ]);
        }
    }

    /** @param  list<int>  $moduleIds */
    private function assertModuleIds(array $moduleIds): void
    {
        if ($moduleIds === []) {
            return;
        }

        $count = DB::connection('procurement')->table('modules')->whereIn('id', $moduleIds)->count();
        if ($count !== count($moduleIds)) {
            throw ValidationException::withMessages([
                'module_ids' => [__('api.access_control.val_module_invalid')],
            ]);
        }
    }

    /**
     * @param  list<int>  $functionIds
     */
    private function assertFunctionsEffectiveForOrg(int $departmentId, string $jobPositionId, array $functionIds): void
    {
        if ($functionIds === []) {
            return;
        }

        $allowedModuleIds = DB::connection('procurement')->table('job_position_module_access')
            ->where('department_id', $departmentId)
            ->where('job_position_id', $jobPositionId)
            ->pluck('module_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $functions = DB::connection('procurement')->table('module_functions as f')
            ->join('modules as m', 'm.id', '=', 'f.module_id')
            ->whereIn('f.id', $functionIds)
            ->select(['f.id', 'f.module_id', 'm.code as module_code'])
            ->get();

        if ($functions->count() !== count($functionIds)) {
            throw ValidationException::withMessages([
                'function_ids' => [__('api.access_control.val_function_invalid')],
            ]);
        }

        $outside = $functions
            ->reject(fn ($fn) => in_array((int) $fn->module_id, $allowedModuleIds, true))
            ->pluck('module_code')
            ->unique();
        if ($outside->isNotEmpty()) {
            throw ValidationException::withMessages([
                'function_ids' => [__('api.access_control.val_function_outside_module', ['modules' => $outside->implode(', ')])],
            ]);
        }
    }

    /** @return array<int, string> */
    private function departmentNameMap(): array
    {
        $map = [];
        foreach ($this->lookupService->departments() as $row) {
            $map[(int) ($row['id'] ?? 0)] = (string) ($row['name'] ?? '');
        }

        return $map;
    }

    /** @return array<string, string> */
    private function positionNameMap(): array
    {
        $map = [];
        foreach ($this->lookupService->positions() as $row) {
            $id = (string) ($row['row_id'] ?? '');
            if ($id !== '') {
                $map[$id] = (string) ($row['name'] ?? '');
            }
        }

        return $map;
    }

    private function mapModule(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'code' => (string) $row->code,
            'name' => LocalizedCatalog::resolveName($row->name_vi ?? null, $row->name_en ?? null),
            'name_vi' => (string) ($row->name_vi ?? ''),
            'name_en' => (string) ($row->name_en ?? ''),
            'route' => $row->route,
            'is_active' => (bool) $row->is_active,
        ];
    }

    private function mapFunction(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'module_id' => (int) $row->module_id,
            'code' => (string) $row->code,
            'name' => LocalizedCatalog::resolveName($row->name_vi ?? null, $row->name_en ?? null),
            'name_vi' => (string) ($row->name_vi ?? ''),
            'name_en' => (string) ($row->name_en ?? ''),
            'is_active' => (bool) $row->is_active,
        ];
    }
}
