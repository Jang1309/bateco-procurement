<?php

namespace App\Repositories;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserRepository
{
    public function bravoUsernameExists(string $username): bool
    {
        return $this->bravoResolveIsActive($username) === true;
    }

    public function bravoInternalUserExists(string $username): bool
    {
        return $this->bravoResolveIsActive($username) !== null;
    }

    public function updateBravoIsActive(string $username, bool $isActive): void
    {
        $username = trim($username);
        if ($username === '') {
            return;
        }

        DB::connection('bravo')
            ->table('B00UserList')
            ->where('IsGroup', 0)
            ->where('UserName', '=', $username)
            ->update(['IsActive' => $isActive ? 1 : 0]);
    }

    public function bravoResolveIsActive(string $username): ?bool
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        $row = DB::connection('bravo')
            ->table(DB::raw('B00UserList WITH (NOLOCK)'))
            ->where('IsGroup', 0)
            ->where('UserName', '=', $username)
            ->first(['IsActive']);

        if ($row === null) {
            return null;
        }

        return (int) ($row->IsActive ?? 0) === 1;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    public function filterRowsByBravoActiveUsers(Collection $rows, string $usernameColumn = 'username'): Collection
    {
        return $rows->filter(function ($row) use ($usernameColumn) {
            return $this->bravoResolveIsActive((string) ($row->{$usernameColumn} ?? '')) === true;
        })->values();
    }

    public function bravoResolveEmployeeEmail(string $username): ?string
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        try {
            $row = DB::connection('bravo')
                ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
                ->leftJoin(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'ul.EmployeeId', '=', 'emp.Id')
                ->where('ul.IsGroup', 0)
                ->where('ul.IsActive', 1)
                ->where('ul.UserName', '=', $username)
                ->selectRaw('emp.Email AS email, ul.EmployeeId AS employee_id')
                ->first();

            if ($row === null) {
                return null;
            }

            $employeeId = (int) ($row->employee_id ?? 0);
            if ($employeeId <= 0) {
                return null;
            }

            $email = trim((string) ($row->email ?? ''));

            return $email !== '' ? $email : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Bước 2 — Join sang Bravo lấy thông tin cá nhân:
     * users.username = B00UserList.UserName, B00UserList.EmployeeId = B20Employee.Id.
     *
     * @return array<string, mixed>|null
     */
    /**
     * Chỉ phòng ban và chức vụ, cho phân quyền. Cùng điều kiện và chuẩn hóa như joinBravoPersonalProfile,
     * nhưng một truy vấn nhỏ thay vì hồ sơ đầy đủ cộng hai lần tra tên quản lý.
     *
     * @return array{dept_id: mixed, dept_name: mixed, row_id_job_position: mixed, job_position_name: mixed}|null
     */
    public function bravoOrganizationByUsername(string $username): ?array
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        $row = DB::connection('bravo')
            ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'ul.EmployeeId', '=', 'emp.Id')
            ->leftJoin(DB::raw('B20Dept AS dept WITH (NOLOCK)'), 'emp.DeptId', '=', 'dept.Id')
            ->leftJoin(DB::raw('B20HrmOther AS pos WITH (NOLOCK)'), function ($join): void {
                $join->on('pos.RowId', '=', 'emp.RowId_JobPosition')
                    ->where('pos.Type', '=', 'CVU')
                    ->where('pos.IsGroup', '=', 0);
            })
            ->where('ul.IsGroup', 0)
            ->where('ul.UserName', '=', $username)
            ->selectRaw('
                emp.RowId_JobPosition AS row_id_job_position,
                pos.Name AS job_position_name,
                emp.DeptId AS dept_id,
                dept.Name AS dept_name
            ')
            ->first();

        if ($row === null) {
            return null;
        }

        return [
            'row_id_job_position' => $this->normalizeBravoRowId($row->row_id_job_position ?? null),
            'job_position_name' => $row->job_position_name,
            'dept_id' => $this->normalizeBravoDeptId($row->dept_id ?? null),
            'dept_name' => $row->dept_name,
        ];
    }

    public function joinBravoPersonalProfile(string $username): ?array
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        $row = DB::connection('bravo')
            ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'ul.EmployeeId', '=', 'emp.Id')
            ->leftJoin(DB::raw('B20Dept AS dept WITH (NOLOCK)'), 'emp.DeptId', '=', 'dept.Id')
            ->leftJoin(DB::raw('B20HrmOther AS pos WITH (NOLOCK)'), function ($join): void {
                $join->on('pos.RowId', '=', 'emp.RowId_JobPosition')
                    ->where('pos.Type', '=', 'CVU')
                    ->where('pos.IsGroup', '=', 0);
            })
            ->leftJoin(DB::raw('B20HrmOther AS nat WITH (NOLOCK)'), function ($join): void {
                $join->on('nat.RowId', '=', 'emp.RowId_Nationality')
                    ->where('nat.Type', '=', 'Nation')
                    ->where('nat.IsGroup', '=', 0);
            })
            ->leftJoin(DB::raw('B20HrmOther AS eth WITH (NOLOCK)'), function ($join): void {
                $join->on('eth.RowId', '=', 'emp.RowId_Ethnicity')
                    ->where('eth.Type', '=', 'Ethnicity')
                    ->where('eth.IsGroup', '=', 0);
            })
            ->leftJoin(DB::raw('B20HrmOther AS cul WITH (NOLOCK)'), function ($join): void {
                $join->on('cul.RowId', '=', 'emp.RowId_CulturalLevel')
                    ->where('cul.Type', '=', 'TDVH')
                    ->where('cul.IsGroup', '=', 0);
            })
            ->leftJoin(DB::raw('B20Class AS ms WITH (NOLOCK)'), function ($join): void {
                $join->on('ms.Code', '=', 'emp.MarriageStatus')
                    ->where('ms.ParentCode', '=', 'MarriageStatus')
                    ->where('ms.IsGroup', '=', 0)
                    ->where('ms.IsActive', '=', 1);
            })
            ->where('ul.IsGroup', 0)
            ->where('ul.UserName', '=', $username)
            ->selectRaw('
                ul.IsActive AS is_active,
                ul.EmployeeId AS employee_id,
                ul.FullName AS full_name,
                emp.Name AS name,
                emp.Name2 AS name2,
                emp.RowId_JobPosition AS row_id_job_position,
                pos.Name AS job_position_name,
                emp.DeptId AS dept_id,
                dept.Name AS dept_name,
                emp.BirthDate AS birth_date,
                emp.FirstWorkingDate AS first_working_date,
                emp.PaidStartDate AS official_date,
                emp.ResignDate AS resigned_date,
                emp.Gender AS gender,
                emp.Tel AS tel,
                emp.Address AS address,
                emp.Domicile AS domicile,
                emp.Email AS email,
                emp.RowId_Nationality AS row_id_nationality,
                nat.Name AS nationality_name,
                emp.RowId_Ethnicity AS ethnicity_row_id,
                eth.Name AS ethnicity_name,
                emp.Religion AS religion,
                emp.MarriageStatus AS marriage_status,
                ms.Name AS marriage_status_name,
                emp.RowId_CulturalLevel AS row_id_cultural_level,
                cul.Name AS cultural_level_name,
                emp.IdCardNo AS id_card_no,
                emp.IdCardDate AS id_card_date,
                emp.IdCardIssuePlace AS id_card_issue_place,
                emp.EmployeeHC AS employee_hc,
                emp.DateHC AS date_hc,
                emp.AddressHC AS address_hc,
                emp.ExDateHC AS ex_date_hc,
                emp.PersonalTaxCode AS personal_tax_code,
                emp.EmployeeBHXH AS employee_bhxh,
                emp.DateBHXH AS date_bhxh,
                emp.EmployeeBHYT AS employee_bhyt,
                emp.BankAccount AS bank_account,
                emp.BankName AS bank_name,
                emp.Major AS major,
                emp.School AS school,
                emp.EmployeeIdQLTT AS employee_id_qltt,
                emp.EmployeeIdQLGT AS employee_id_qlgt
            ')
            ->first();

        if ($row === null) {
            return null;
        }

        $employeeId = (int) ($row->employee_id ?? 0);
        $employeeIdQltt = (int) ($row->employee_id_qltt ?? 0);
        $employeeIdQlgt = (int) ($row->employee_id_qlgt ?? 0);

        return [
            'is_active' => (int) ($row->is_active ?? 0) === 1,
            'employee_id' => $employeeId > 0 ? $employeeId : null,
            'employee_id_qltt' => $employeeIdQltt > 0 ? $employeeIdQltt : null,
            'employee_id_qlgt' => $employeeIdQlgt > 0 ? $employeeIdQlgt : null,
            'employee_id_qltt_name' => $this->bravoResolveEmployeeName($employeeIdQltt > 0 ? $employeeIdQltt : null),
            'employee_id_qlgt_name' => $this->bravoResolveEmployeeName($employeeIdQlgt > 0 ? $employeeIdQlgt : null),
            'full_name' => $row->full_name,
            'name' => $row->name,
            'name2' => $row->name2,
            'row_id_job_position' => $this->normalizeBravoRowId($row->row_id_job_position ?? null),
            'job_position_name' => $row->job_position_name,
            'dept_id' => $this->normalizeBravoDeptId($row->dept_id ?? null),
            'dept_name' => $row->dept_name,
            'birth_date' => $this->formatBravoDateValue($row->birth_date),
            'first_working_date' => $this->formatBravoDateValue($row->first_working_date),
            'official_date' => $this->formatBravoDateValue($row->official_date),
            'resigned_date' => $this->formatBravoDateValue($row->resigned_date),
            'gender' => $row->gender,
            'tel' => $row->tel,
            'address' => $row->address,
            'domicile' => $row->domicile,
            'email' => $row->email,
            'row_id_nationality' => $this->normalizeBravoRowId($row->row_id_nationality ?? null),
            'nationality_name' => $row->nationality_name,
            'ethnicity_row_id' => $this->normalizeBravoRowId($row->ethnicity_row_id ?? null),
            'ethnicity_name' => $row->ethnicity_name,
            'religion' => $row->religion,
            'marriage_status' => $this->normalizeBravoRowId($row->marriage_status ?? null),
            'marriage_status_name' => $row->marriage_status_name,
            'row_id_cultural_level' => $this->normalizeBravoRowId($row->row_id_cultural_level ?? null),
            'cultural_level_name' => $row->cultural_level_name,
            'id_card_no' => $row->id_card_no,
            'id_card_date' => $this->formatBravoDateValue($row->id_card_date),
            'id_card_issue_place' => $row->id_card_issue_place,
            'employee_hc' => $row->employee_hc,
            'date_hc' => $this->formatBravoDateValue($row->date_hc),
            'address_hc' => $row->address_hc,
            'ex_date_hc' => $this->formatBravoDateValue($row->ex_date_hc),
            'personal_tax_code' => $row->personal_tax_code,
            'employee_bhxh' => $row->employee_bhxh,
            'date_bhxh' => $this->formatBravoDateValue($row->date_bhxh),
            'employee_bhyt' => $row->employee_bhyt,
            'bank_account' => $row->bank_account,
            'bank_name' => $row->bank_name,
            'major' => $row->major,
            'school' => $row->school,
        ];
    }

    private function formatBravoDateValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        $string = trim((string) $value);
        if ($string === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $string) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $string));

        return checkdate($month, $day, $year) ? $string : null;
    }

    private function normalizeBravoRowId(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeBravoDeptId(mixed $value): ?int
    {
        $id = (int) ($value ?? 0);

        return $id > 0 ? $id : null;
    }

    public function bravoResolveDeptName(?int $deptId): ?string
    {
        if ($deptId === null || $deptId <= 0) {
            return null;
        }

        $name = DB::connection('bravo')
            ->table(DB::raw('B20Dept WITH (NOLOCK)'))
            ->where('Id', $deptId)
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->value('Name');

        $name = is_string($name) ? trim($name) : '';

        return $name !== '' ? $name : null;
    }

    public function bravoResolveEmployeeName(?int $employeeId): ?string
    {
        if ($employeeId === null || $employeeId <= 0) {
            return null;
        }

        $name = DB::connection('bravo')
            ->table(DB::raw('B20Employee WITH (NOLOCK)'))
            ->where('Id', $employeeId)
            ->where('IsGroup', 0)
            ->value('Name');

        $name = is_string($name) ? trim($name) : '';

        return $name !== '' ? $name : null;
    }

    public function bravoResolveHrmOtherName(?string $rowId, string $type): ?string
    {
        $rowId = trim((string) ($rowId ?? ''));
        if ($rowId === '') {
            return null;
        }

        $name = DB::connection('bravo')
            ->table(DB::raw('B20HrmOther WITH (NOLOCK)'))
            ->where('RowId', $rowId)
            ->where('Type', $type)
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->value('Name');

        $name = is_string($name) ? trim($name) : '';

        return $name !== '' ? $name : null;
    }

    public function bravoResolveClassName(?string $code, string $parentCode): ?string
    {
        $code = trim((string) ($code ?? ''));
        if ($code === '') {
            return null;
        }

        $name = DB::connection('bravo')
            ->table(DB::raw('B20Class WITH (NOLOCK)'))
            ->where('Code', $code)
            ->where('ParentCode', $parentCode)
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->value('Name');

        $name = is_string($name) ? trim($name) : '';

        return $name !== '' ? $name : null;
    }

    /** @return array<string, mixed>|null */
    public function bravoInternalDetailByUsername(string $username): ?array
    {
        return $this->joinBravoPersonalProfile($username);
    }

    /** @return array<string, mixed>|null */
    public function bravoInternalProfile(string $username): ?array
    {
        $detail = $this->bravoInternalDetailByUsername($username);
        if ($detail === null) {
            return null;
        }

        return [
            'email' => $detail['email'] ?? null,
            'name' => $detail['name'],
            'name2' => $detail['name2'] ?? null,
            'row_id_job_position' => $detail['row_id_job_position'] ?? null,
            'job_position_name' => $detail['job_position_name'] ?? null,
            'dept_id' => $detail['dept_id'] ?? null,
            'dept_name' => $detail['dept_name'] ?? null,
            'address' => $detail['address'] ?? null,
            'domicile' => $detail['domicile'] ?? null,
            'tel' => $detail['tel'] ?? null,
            'birthday' => $detail['birth_date'] ?? null,
            'first_working_date' => $detail['first_working_date'] ?? null,
            'official_date' => $detail['official_date'] ?? null,
            'resigned_date' => $detail['resigned_date'] ?? null,
            'row_id_nationality' => $detail['row_id_nationality'] ?? null,
            'nationality_name' => $detail['nationality_name'] ?? null,
            'ethnicity_row_id' => $detail['ethnicity_row_id'] ?? null,
            'ethnicity_name' => $detail['ethnicity_name'] ?? null,
            'religion' => $detail['religion'] ?? null,
            'marriage_status' => $detail['marriage_status'] ?? null,
            'marriage_status_name' => $detail['marriage_status_name'] ?? null,
            'row_id_cultural_level' => $detail['row_id_cultural_level'] ?? null,
            'cultural_level_name' => $detail['cultural_level_name'] ?? null,
            'id_card_no' => $detail['id_card_no'] ?? null,
            'id_card_date' => $detail['id_card_date'] ?? null,
            'id_card_issue_place' => $detail['id_card_issue_place'] ?? null,
            'employee_hc' => $detail['employee_hc'] ?? null,
            'date_hc' => $detail['date_hc'] ?? null,
            'address_hc' => $detail['address_hc'] ?? null,
            'ex_date_hc' => $detail['ex_date_hc'] ?? null,
            'personal_tax_code' => $detail['personal_tax_code'] ?? null,
            'employee_bhxh' => $detail['employee_bhxh'] ?? null,
            'date_bhxh' => $detail['date_bhxh'] ?? null,
            'employee_bhyt' => $detail['employee_bhyt'] ?? null,
            'bank_account' => $detail['bank_account'] ?? null,
            'bank_name' => $detail['bank_name'] ?? null,
            'major' => $detail['major'] ?? null,
            'school' => $detail['school'] ?? null,
            'gender' => $detail['gender'] ?? null,
            'employee_id_qltt' => $detail['employee_id_qltt'] ?? null,
            'employee_id_qlgt' => $detail['employee_id_qlgt'] ?? null,
            'employee_id_qltt_name' => $detail['employee_id_qltt_name'] ?? null,
            'employee_id_qlgt_name' => $detail['employee_id_qlgt_name'] ?? null,
        ];
    }

    public function bravoResolveEmployeeId(string $username): ?int
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        $employeeId = DB::connection('bravo')
            ->table(DB::raw('B00UserList WITH (NOLOCK)'))
            ->where('IsGroup', 0)
            ->where('UserName', '=', $username)
            ->value('EmployeeId');

        $id = (int) ($employeeId ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * Username Bravo active gắn với EmployeeId (B00UserList.EmployeeId).
     */
    public function bravoResolveUsernameByEmployeeId(int $employeeId): ?string
    {
        $employeeId = (int) $employeeId;
        if ($employeeId <= 0) {
            return null;
        }

        try {
            $username = DB::connection('bravo')
                ->table(DB::raw('B00UserList WITH (NOLOCK)'))
                ->where('IsGroup', 0)
                ->where('IsActive', 1)
                ->where('EmployeeId', $employeeId)
                ->orderBy('UserName')
                ->value('UserName');

            $username = trim((string) ($username ?? ''));

            return $username !== '' ? $username : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Email nhân viên Bravo theo EmployeeId (B20Employee.Email).
     */
    public function bravoResolveEmailByEmployeeId(int $employeeId): ?string
    {
        $employeeId = (int) $employeeId;
        if ($employeeId <= 0) {
            return null;
        }

        try {
            $email = trim((string) (DB::connection('bravo')
                ->table(DB::raw('B20Employee WITH (NOLOCK)'))
                ->where('Id', $employeeId)
                ->value('Email') ?? ''));

            return $email !== '' ? $email : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * App user id (users) theo Bravo EmployeeId — username khớp B00UserList.
     */
    public function findAppUserIdByBravoEmployeeId(int $employeeId): ?int
    {
        $id = app(\App\Services\AuthIdentityClient::class)->call('findAppUserIdByBravoEmployeeId', ['employee_id' => $employeeId]);

        return $id === null ? null : (int) $id;
        $username = $this->bravoResolveUsernameByEmployeeId($employeeId);
        if ($username === null) {
            return null;
        }

        $userId = (int) (DB::table('users')
            ->whereRaw('LOWER(username) = ?', [mb_strtolower($username)])
            ->value('id') ?? 0);

        return $userId > 0 ? $userId : null;
    }

    /**
     * Username (users.username, lowercase) => {employee_id, name, position}, chỉ những user còn
     * "đang làm việc" trên Bravo (B00UserList.IsActive = 1) — dùng cho module Sắp xếp vị trí ảnh /
     * login-showcase-images để loại nhân viên đã nghỉ việc dù vẫn còn ảnh HRM cũ, và lấy đúng tên +
     * chức vụ hiển thị (B20Employee.Name, B20Employee.RowId_JobPosition → B20HrmOther Type=CVU) trong
     * 1 lượt query thay vì tra cứu riêng — cùng cách join dùng ở joinBravoPersonalProfile().
     *
     * @param  list<string>  $usernames
     * @return array<string, array{employee_id: int, name: string, position: string}>
     */
    public function bravoActiveEmployeesByUsernames(array $usernames): array
    {
        $usernames = array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => mb_strtolower(trim((string) $value)),
            $usernames
        ))));

        if ($usernames === []) {
            return [];
        }

        $rows = DB::connection('bravo')
            ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
            ->join(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'ul.EmployeeId', '=', 'emp.Id')
            ->leftJoin(DB::raw('B20HrmOther AS pos WITH (NOLOCK)'), function ($join): void {
                $join->on('pos.RowId', '=', 'emp.RowId_JobPosition')
                    ->where('pos.Type', '=', 'CVU')
                    ->where('pos.IsGroup', '=', 0)
                    ->where('pos.IsActive', '=', 1);
            })
            ->where('ul.IsGroup', 0)
            ->where('ul.IsActive', 1)
            ->whereIn(DB::raw('LOWER(ul.UserName)'), $usernames)
            ->get(['ul.UserName as UserName', 'emp.Id as EmployeeId', 'emp.Name as Name', 'pos.Name as PositionName']);

        $map = [];
        foreach ($rows as $row) {
            $key = mb_strtolower(trim((string) ($row->UserName ?? '')));
            if ($key === '') {
                continue;
            }
            $map[$key] = [
                'employee_id' => (int) $row->EmployeeId,
                'name' => trim((string) ($row->Name ?? '')),
                'position' => trim((string) ($row->PositionName ?? '')),
            ];
        }

        return $map;
    }

    public function bravoResolveDeptId(string $username): ?int
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        $deptId = DB::connection('bravo')
            ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
            ->join(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'ul.EmployeeId', '=', 'emp.Id')
            ->where('ul.IsGroup', 0)
            ->where('ul.UserName', '=', $username)
            ->value('emp.DeptId');

        $id = (int) ($deptId ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * Username Bravo (lowercase) của nhân viên có quản lý trực tiếp = $managerEmployeeId.
     *
     * @return list<string>
     */
    public function bravoDirectReportUsernames(int $managerEmployeeId): array
    {
        $managerEmployeeId = (int) $managerEmployeeId;
        if ($managerEmployeeId <= 0) {
            return [];
        }

        return DB::connection('bravo')
            ->table(DB::raw('B20Employee AS emp WITH (NOLOCK)'))
            ->join(DB::raw('B00UserList AS ul WITH (NOLOCK)'), 'ul.EmployeeId', '=', 'emp.Id')
            ->where('emp.IsGroup', 0)
            ->where('emp.IsActive', 1)
            ->where('ul.IsGroup', 0)
            ->where('ul.IsActive', 1)
            ->where('emp.EmployeeIdQLTT', '=', $managerEmployeeId)
            ->whereNotNull('ul.UserName')
            ->pluck('ul.UserName')
            ->map(static fn ($username) => mb_strtolower(trim((string) $username)))
            ->filter(static fn (string $username) => $username !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * User id (app) của nhân viên nội bộ cấp dưới trực tiếp (Bravo EmployeeIdQLTT).
     *
     * @return list<int>
     */
    public function internalDirectReportUserIdsForManager(int $managerUserId): array
    {
        $managerUserId = (int) $managerUserId;
        if ($managerUserId <= 0) {
            return [];
        }

        $username = DB::table('users')
            ->where('id', $managerUserId)
            ->where('type', 'internal')
            ->value('username');
        $username = is_string($username) ? trim($username) : '';
        if ($username === '') {
            return [];
        }

        $managerEmployeeId = $this->bravoResolveEmployeeId($username);
        if ($managerEmployeeId === null) {
            return [];
        }

        $reportUsernames = $this->bravoDirectReportUsernames($managerEmployeeId);
        if ($reportUsernames === []) {
            return [];
        }

        return DB::table('users')
            ->where('type', 'internal')
            ->whereIn('username', $reportUsernames)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * EmployeeId (Bravo) của quản lý trực tiếp (QLTT) + gián tiếp (QLGT) của 1 nhân viên.
     *
     * @return array{qltt: int|null, qlgt: int|null}
     */
    public function bravoManagerEmployeeIds(string $username): array
    {
        $username = trim($username);
        if ($username === '') {
            return ['qltt' => null, 'qlgt' => null];
        }

        $row = DB::connection('bravo')
            ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
            ->join(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'ul.EmployeeId', '=', 'emp.Id')
            ->where('ul.IsGroup', 0)
            ->where('ul.UserName', '=', $username)
            ->first(['emp.EmployeeIdQLTT as qltt', 'emp.EmployeeIdQLGT as qlgt']);

        if ($row === null) {
            return ['qltt' => null, 'qlgt' => null];
        }

        $qltt = (int) ($row->qltt ?? 0);
        $qlgt = (int) ($row->qlgt ?? 0);

        return [
            'qltt' => $qltt > 0 ? $qltt : null,
            'qlgt' => $qlgt > 0 ? $qlgt : null,
        ];
    }

    /**
     * User id (app) của quản lý trực tiếp + gián tiếp (Bravo QLTT/QLGT) của 1 user nội bộ.
     *
     * @return list<int>
     */
    public function internalManagerUserIdsFor(int $userId): array
    {
        // Read QLTT/QLGT from this app's Bravo (BRAVO_DB_*) like RBAC does; Auth may point at another Bravo.
        $client = app(\App\Services\AuthIdentityClient::class);
        $username = $userId > 0 ? trim((string) ($client->call('username_by_id', ['id' => $userId]) ?? '')) : '';
        $managerIds = [];
        foreach ($username === '' ? [] : array_filter($this->bravoManagerEmployeeIds($username)) as $employeeId) {
            $managerId = $this->findAppUserIdByBravoEmployeeId((int) $employeeId);
            if ($managerId !== null && $managerId !== $userId) {
                $managerIds[$managerId] = $managerId;
            }
        }
        if ($managerIds !== []) {
            return array_values($managerIds);
        }

        return app(\App\Services\AuthIdentityClient::class)->intList(
            app(\App\Services\AuthIdentityClient::class)->call('internalManagerUserIdsFor', ['id' => $userId])
        );
        $userId = (int) $userId;
        if ($userId <= 0) {
            return [];
        }

        $username = DB::table('users')
            ->where('id', $userId)
            ->where('type', 'internal')
            ->value('username');
        $username = is_string($username) ? trim($username) : '';
        if ($username === '') {
            return [];
        }

        $managerEmployeeIds = array_values(array_filter($this->bravoManagerEmployeeIds($username)));
        if ($managerEmployeeIds === []) {
            return [];
        }

        $managerUsernames = DB::connection('bravo')
            ->table(DB::raw('B00UserList WITH (NOLOCK)'))
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->whereIn('EmployeeId', $managerEmployeeIds)
            ->whereNotNull('UserName')
            ->pluck('UserName')
            ->map(static fn ($username) => mb_strtolower(trim((string) $username)))
            ->filter(static fn (string $username) => $username !== '')
            ->unique()
            ->values()
            ->all();

        if ($managerUsernames === []) {
            return [];
        }

        return DB::table('users')
            ->where('type', 'internal')
            ->whereIn('username', $managerUsernames)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    /**
     * EmployeeId (Bravo) của toàn bộ cấp dưới trực tiếp + gián tiếp theo QLTT/QLGT.
     *
     * @return list<int>
     */
    public function bravoManagedEmployeeIds(int $managerEmployeeId): array
    {
        $managerEmployeeId = (int) $managerEmployeeId;
        if ($managerEmployeeId <= 0) {
            return [];
        }

        $managed = [];
        $frontier = [$managerEmployeeId];

        while ($frontier !== []) {
            $next = [];

            $directIds = DB::connection('bravo')
                ->table(DB::raw('B20Employee AS emp WITH (NOLOCK)'))
                ->where('emp.IsGroup', 0)
                ->where('emp.IsActive', 1)
                ->whereIn('emp.EmployeeIdQLTT', $frontier)
                ->pluck('emp.Id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->all();

            $indirectIds = DB::connection('bravo')
                ->table(DB::raw('B20Employee AS emp WITH (NOLOCK)'))
                ->where('emp.IsGroup', 0)
                ->where('emp.IsActive', 1)
                ->whereIn('emp.EmployeeIdQLGT', $frontier)
                ->pluck('emp.Id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->all();

            foreach (array_merge($directIds, $indirectIds) as $employeeId) {
                if (! isset($managed[$employeeId])) {
                    $managed[$employeeId] = true;
                    $next[] = $employeeId;
                }
            }

            $frontier = $next;
        }

        return array_map('intval', array_keys($managed));
    }

    /**
     * User id (app) của nhân viên nội bộ thuộc quyền quản lý trực tiếp/gián tiếp của manager.
     *
     * @return list<int>
     */
    public function internalManagedUserIdsForManager(int $managerUserId): array
    {
        $managerUserId = (int) $managerUserId;
        if ($managerUserId <= 0) {
            return [];
        }

        $username = DB::table('users')
            ->where('id', $managerUserId)
            ->where('type', 'internal')
            ->value('username');
        $username = is_string($username) ? trim($username) : '';
        if ($username === '') {
            return [];
        }

        $managerEmployeeId = $this->bravoResolveEmployeeId($username);
        if ($managerEmployeeId === null) {
            return [];
        }

        $employeeIds = $this->bravoManagedEmployeeIds($managerEmployeeId);
        if ($employeeIds === []) {
            return [];
        }

        $usernames = DB::connection('bravo')
            ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
            ->join(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'emp.Id', '=', 'ul.EmployeeId')
            ->where('ul.IsGroup', 0)
            ->where('ul.IsActive', 1)
            ->where('emp.IsGroup', 0)
            ->where('emp.IsActive', 1)
            ->whereIn('emp.Id', $employeeIds)
            ->whereNotNull('ul.UserName')
            ->pluck('ul.UserName')
            ->map(static fn ($name) => mb_strtolower(trim((string) $name)))
            ->filter(static fn (string $name) => $name !== '')
            ->unique()
            ->values()
            ->all();

        if ($usernames === []) {
            return [];
        }

        return DB::table('users')
            ->where('type', 'internal')
            ->whereIn('username', $usernames)
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    public function isActiveSupplierUserOfCustomer(int $userId, int $customerId): bool
    {
        return (bool) app(\App\Services\AuthIdentityClient::class)->call('isActiveSupplierUserOfCustomer', [
            'user_id' => $userId,
            'customer_id' => $customerId,
        ]);
        $userId = (int) $userId;
        $customerId = (int) $customerId;
        if ($userId <= 0 || $customerId <= 0) {
            return false;
        }

        return DB::table('users')
            ->join('profiles', 'profiles.user_id', '=', 'users.id')
            ->where('users.id', $userId)
            ->where('users.type', 'supplier')
            ->where('users.can_login_procurement', true)
            ->where('profiles.customer_id', $customerId)
            ->where('profiles.is_active', true)
            ->exists();
    }

    /**
     * User NCC cấp dưới trực tiếp/gián tiếp (theo profiles.employee_id_qltt), không gồm chính manager.
     *
     * @return list<int>
     */
    public function supplierDescendantUserIds(int $managerUserId, int $customerId): array
    {
        $managerUserId = (int) $managerUserId;
        $customerId = (int) $customerId;
        if ($managerUserId <= 0 || $customerId <= 0) {
            return [];
        }

        $collected = [];
        $frontier = [$managerUserId];

        while ($frontier !== []) {
            $childIds = DB::table('profiles')
                ->join('users', 'users.id', '=', 'profiles.user_id')
                ->where('users.type', 'supplier')
                ->where('profiles.customer_id', $customerId)
                ->whereIn('profiles.employee_id_qltt', $frontier)
                ->pluck('users.id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            $next = [];
            foreach ($childIds as $childId) {
                if ($childId <= 0 || isset($collected[$childId])) {
                    continue;
                }
                $collected[$childId] = true;
                $next[] = $childId;
            }
            $frontier = $next;
        }

        return array_map('intval', array_keys($collected));
    }

    public function supplierTargetHasManagementChain(int $userId, int $customerId): bool
    {
        $userId = (int) $userId;
        $customerId = (int) $customerId;
        if ($userId <= 0 || $customerId <= 0) {
            return false;
        }

        $row = DB::table('profiles')
            ->join('users', 'users.id', '=', 'profiles.user_id')
            ->where('users.id', $userId)
            ->where('users.type', 'supplier')
            ->where('profiles.customer_id', $customerId)
            ->first(['profiles.employee_id_qltt', 'profiles.employee_id_qlgt']);

        if ($row === null) {
            return false;
        }

        return (int) ($row->employee_id_qltt ?? 0) > 0
            || (int) ($row->employee_id_qlgt ?? 0) > 0;
    }

    public function supplierActorManagesTarget(int $actorUserId, int $targetUserId, int $customerId): bool
    {
        $actorUserId = (int) $actorUserId;
        $targetUserId = (int) $targetUserId;
        $customerId = (int) $customerId;
        if ($actorUserId <= 0 || $targetUserId <= 0 || $customerId <= 0) {
            return false;
        }

        $currentId = $targetUserId;
        $visited = [];

        while ($currentId > 0 && ! isset($visited[$currentId])) {
            $visited[$currentId] = true;

            $row = DB::table('profiles')
                ->join('users', 'users.id', '=', 'profiles.user_id')
                ->where('users.id', $currentId)
                ->where('users.type', 'supplier')
                ->where('profiles.customer_id', $customerId)
                ->first(['profiles.employee_id_qltt', 'profiles.employee_id_qlgt']);

            if ($row === null) {
                return false;
            }

            $directManagerId = (int) ($row->employee_id_qltt ?? 0);
            $indirectManagerId = (int) ($row->employee_id_qlgt ?? 0);

            if ($directManagerId === $actorUserId || $indirectManagerId === $actorUserId) {
                return true;
            }

            if ($directManagerId <= 0) {
                break;
            }

            $currentId = $directManagerId;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function paginateBravoInternalUsers(
        int $page,
        int $perPage,
        array $filters = [],
        string $search = '',
        string $sort = '',
        string $order = 'asc',
    ): array {
        $colSql = [
            'username' => 'ul.UserName',
            'full_name' => 'ul.FullName',
            'tel' => 'emp.Tel',
            'email' => 'emp.Email',
            'dept_name' => 'dept.Name',
        ];
        $allowedSortKeys = array_keys($colSql);

        $query = $this->bravoInternalListQuery()
            ->selectRaw('
                ul.UserName AS username,
                ul.FullName AS full_name,
                emp.Tel AS tel,
                emp.Email AS email,
                dept.Name AS dept_name
            ');

        $search = trim($search);
        if ($search !== '') {
            $kw = '%'.$search.'%';
            $query->where(function ($q) use ($kw): void {
                $q->whereRaw('(ul.UserName) LIKE ?', [$kw])
                    ->orWhereRaw('(ul.FullName) LIKE ?', [$kw])
                    ->orWhereRaw('(emp.Tel) LIKE ?', [$kw])
                    ->orWhereRaw('(emp.Email) LIKE ?', [$kw])
                    ->orWhereRaw('(dept.Name) LIKE ?', [$kw]);
            });
        }

        $applyOne = static function ($q, string $sqlCol, array $model, string $boolean): void {
            $type = strtolower((string) ($model['type'] ?? ''));
            $value = $model['filter'] ?? null;
            $raw = $boolean === 'orWhere' ? 'orWhereRaw' : 'whereRaw';

            if ($type === 'blank') {
                $q->{$raw}('('.$sqlCol.') IS NULL OR ('.$sqlCol.') = ?', ['']);

                return;
            }
            if ($type === 'notblank') {
                $q->{$raw}('('.$sqlCol.') IS NOT NULL AND ('.$sqlCol.') <> ?', ['']);

                return;
            }
            if ($value === null || $value === '') {
                return;
            }

            match ($type) {
                'equals' => $q->{$raw}('('.$sqlCol.') = ?', [$value]),
                'notequal' => $q->{$raw}('('.$sqlCol.') <> ?', [$value]),
                'startswith' => $q->{$raw}('('.$sqlCol.') LIKE ?', [$value.'%']),
                'endswith' => $q->{$raw}('('.$sqlCol.') LIKE ?', ['%'.$value]),
                'notcontains' => $q->{$raw}('('.$sqlCol.') NOT LIKE ?', ['%'.$value.'%']),
                default => $q->{$raw}('('.$sqlCol.') LIKE ?', ['%'.$value.'%']),
            };
        };

        foreach ($filters as $col => $model) {
            if (
                ! is_string($col)
                || ! preg_match('/^[A-Za-z0-9_]+$/', $col)
                || ! isset($colSql[$col])
                || ! is_array($model)
            ) {
                continue;
            }
            $sqlCol = $colSql[$col];

            if (
                isset($model['operator'], $model['conditions'])
                && is_string($model['operator'])
                && is_array($model['conditions'])
                && $model['conditions'] !== []
            ) {
                $joinMethod = strtoupper($model['operator']) === 'OR' ? 'orWhere' : 'where';
                $conditions = array_values(array_filter($model['conditions'], 'is_array'));
                $query->where(function ($q) use ($sqlCol, $conditions, $joinMethod, $applyOne): void {
                    foreach ($conditions as $index => $condition) {
                        $boolean = $index === 0 ? 'where' : $joinMethod;
                        $applyOne($q, $sqlCol, $condition, $boolean);
                    }
                });

                continue;
            }

            $applyOne($query, $sqlCol, $model, 'where');
        }

        $total = (int) (clone $query)->count();

        $validOrder = in_array(strtolower($order), ['asc', 'desc'], true) ? strtolower($order) : 'asc';
        if ($sort !== '' && preg_match('/^[A-Za-z0-9_]+$/', $sort) && in_array($sort, $allowedSortKeys, true)) {
            $query->orderByRaw($colSql[$sort].' '.$validOrder);
        } else {
            $query->orderByRaw('ul.UserName ASC');
        }

        $offset = max(0, ($page - 1) * $perPage);
        $rows = $query->offset($offset)->limit($perPage)->get();

        return [
            'items' => $rows->map(static fn ($row): array => [
                'username' => (string) ($row->username ?? ''),
                'full_name' => $row->full_name !== null ? (string) $row->full_name : null,
                'tel' => $row->tel !== null ? (string) $row->tel : null,
                'email' => $row->email !== null ? (string) $row->email : null,
                'dept_name' => $row->dept_name !== null ? (string) $row->dept_name : null,
            ])->all(),
            'total' => $total,
        ];
    }

    /**
     * Bước 1 — Tìm user nội bộ trong bảng users (+ role) theo id.
     *
     * @return array{
     *     id: int,
     *     username: string,
     *     language: string,
     *     type: string,
     *     role: array{id: int, code: string, name: string}|null
     * }|null
     */
    public function findInternalUserLocalById(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = $this->queryInternalUserLocal()
            ->where('users.id', $userId)
            ->first();

        return $row === null ? null : $this->mapInternalLocalRow($row);
    }

    /**
     * Bước 1 — Tìm user nội bộ trong bảng users (+ role) theo username.
     *
     * @return array{
     *     id: int,
     *     username: string,
     *     language: string,
     *     type: string,
     *     role: array{id: int, code: string, name: string}|null
     * }|null
     */
    public function findInternalUserLocalByUsername(string $username): ?array
    {
        $username = trim($username);
        if ($username === '') {
            return null;
        }

        $row = $this->queryInternalUserLocal()
            ->where('users.username', $username)
            ->first();

        return $row === null ? null : $this->mapInternalLocalRow($row);
    }

    /**
     * Chi tiết user nội bộ: tìm users trước, sau đó join Bravo lấy thông tin cá nhân.
     *
     * @return array{
     *     user: array{
     *         id: int,
     *         username: string,
     *         language: string,
     *         type: string,
     *         role: array{id: int, code: string, name: string}|null
     *     },
     *     personal: array<string, mixed>|null
     * }|null
     */
    public function findInternalUserWithPersonalProfile(int $userId): ?array
    {
        $row = app(\App\Services\AuthIdentityClient::class)->call('findInternalUserWithPersonalProfile', ['id' => $userId]);

        return is_array($row) ? $row : null;
        $user = $this->findInternalUserLocalById($userId);
        if ($user === null) {
            return null;
        }

        return [
            'user' => $user,
            'personal' => $this->joinBravoPersonalProfile($user['username']),
        ];
    }

    /**
     * @return array{
     *     user: array{
     *         id: int,
     *         username: string,
     *         language: string,
     *         type: string,
     *         role: array{id: int, code: string, name: string}|null
     *     },
     *     personal: array<string, mixed>|null
     * }|null
     */
    public function findInternalUserWithPersonalProfileByUsername(string $username): ?array
    {
        $user = $this->findInternalUserLocalByUsername($username);
        if ($user === null) {
            return null;
        }

        return [
            'user' => $user,
            'personal' => $this->joinBravoPersonalProfile($user['username']),
        ];
    }

    public function findInternalJoinedByUserId(int $userId): ?array
    {
        $result = $this->findInternalUserWithPersonalProfile($userId);
        if ($result === null) {
            return null;
        }

        return [
            'local' => $result['user'],
            'bravo' => $result['personal'],
        ];
    }

    public function findInternalJoinedByUsername(string $username): ?array
    {
        $result = $this->findInternalUserWithPersonalProfileByUsername($username);
        if ($result === null) {
            return null;
        }

        return [
            'local' => $result['user'],
            'bravo' => $result['personal'],
        ];
    }

    public function findInternalLocalWithRoleByUsername(string $username): ?array
    {
        return $this->findInternalUserLocalByUsername($username);
    }

    /**
     * @return array{
     *     id: int,
     *     username: string,
     *     language: string,
     *     type: string,
     *     role: array{id: int, code: string, name: string}|null
     * }
     */
    private function mapInternalLocalRow(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'username' => (string) $row->username,
            'language' => (string) $row->language,
            'type' => (string) $row->type,
        ];
    }

    private function queryInternalUserLocal(): Builder
    {
        return DB::table('users')
            ->where('users.type', 'internal')
            ->select([
                'users.id',
                'users.username',
                'users.language',
                'users.type',
            ]);
    }

    private function bravoInternalListQuery(): Builder
    {
        return DB::connection('bravo')
            ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
            ->leftJoin(DB::raw('B20Employee AS emp WITH (NOLOCK)'), 'ul.EmployeeId', '=', 'emp.Id')
            ->leftJoin(DB::raw('B20Dept AS dept WITH (NOLOCK)'), 'emp.DeptId', '=', 'dept.Id')
            ->where('ul.IsGroup', 0)
            ->where('ul.IsActive', 1);
    }

    public function paginateWithProfile(
        int $perPage,
        string $search = '',
        string $sort = '',
        string $order = 'desc',
        array $filters = [],
        ?callable $scopeApplier = null,
    ): LengthAwarePaginator {
        $requestedType = $this->resolveUserTypeFilter($filters);
        $page = max(1, (int) request()->query('page', 1));
        $offset = ($page - 1) * $perPage;

        $baseQuery = $this->buildListBaseQuery($requestedType, $search, $filters, $sort, $order);

        if ($scopeApplier !== null) {
            $scopeApplier($baseQuery);
        }

        $total = (clone $baseQuery)->count();

        $idQuery = clone $baseQuery;
        $idRows = $idQuery->select('users.id')->offset($offset)->limit($perPage)->get()->map(fn ($r) => (array) $r)->all();
        $ids = array_column($idRows, 'id');

        if ($ids === []) {
            $items = collect();
        } else {
            $orderColumn = in_array($sort, ['id', 'username', 'created_at', 'updated_at'], true) ? $sort : 'id';
            $orderDirection = strtolower($order) === 'asc' ? 'asc' : 'desc';

            $rows = DB::table('users')
                ->leftJoin('profiles', 'profiles.user_id', '=', 'users.id')
                ->whereIn('users.id', $ids)
                ->orderBy('users.'.$orderColumn, $orderDirection)
                ->get([
                    'users.*',
                    'profiles.id as profile_id',
                    'profiles.user_id as profile_user_id',
                    'profiles.customer_id',
                    'profiles.email as profile_email',
                    'profiles.name as profile_name',
                    'profiles.tel as profile_tel',
                    'profiles.dept_id as profile_dept_id',
                    'profiles.birth_date as profile_birth_date',
                    'profiles.gender as profile_gender',
                    'profiles.address as profile_address',
                    'profiles.image as profile_image',
                    'profiles.is_active as profile_is_active',
                    'profiles.employee_id_qltt as profile_employee_id_qltt',
                ]);

            $items = $rows->map(fn ($row) => $this->hydrateUserWithRelations($row, $requestedType));
        }

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    private function buildListBaseQuery(
        ?string $requestedType,
        string $search,
        array $filters,
        string $sort,
        string $order
    ): Builder {
        $query = DB::table('users')->orderByDesc('users.id');

        match ($requestedType) {
            'internal' => $query->where('users.type', 'internal'),
            'supplier' => $query->where('users.type', 'supplier'),
            'other' => $query->where('users.type', 'other'),
            default => null,
        };

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('users.username', 'like', '%'.$search.'%')
                    ->orWhereExists(function ($sub) use ($search): void {
                        $sub->selectRaw('1')
                            ->from('profiles')
                            ->whereColumn('profiles.user_id', 'users.id')
                            ->where(function ($profileQuery) use ($search): void {
                                $profileQuery->where('profiles.email', 'like', '%'.$search.'%')
                                    ->orWhere('profiles.name', 'like', '%'.$search.'%')
                                    ->orWhere('profiles.tel', 'like', '%'.$search.'%');
                            });
                    });
            });
        }

        foreach ($filters as $key => $model) {
            $text = $this->extractAgTextFilterValue($model);
            if ($text === null || $text === '') {
                continue;
            }
            if ($key === 'username') {
                $query->where('users.username', 'like', '%'.$text.'%');
            } elseif (in_array($key, ['name', 'profile.name'], true)) {
                $this->applyProfileTextFilter($query, 'profiles.name', $text, $model);
            } elseif (in_array($key, ['tel', 'profile.tel'], true)) {
                $this->applyProfileTextFilter($query, 'profiles.tel', $text, $model);
            } elseif (in_array($key, ['email', 'profile.email'], true)) {
                $this->applyProfileTextFilter($query, 'profiles.email', $text, $model);
            } elseif ($key === 'profile.customer_id') {
                $customerId = (int) $text;
                if ($customerId <= 0) {
                    continue;
                }
                $query->whereExists(function ($sub) use ($customerId): void {
                    $sub->selectRaw('1')
                        ->from('profiles')
                        ->whereColumn('profiles.user_id', 'users.id')
                        ->where('profiles.customer_id', $customerId);
                });
            }
        }

        $allowedSorts = ['id', 'username', 'created_at', 'updated_at'];
        if (in_array($sort, $allowedSorts, true)) {
            $query->reorder()->orderBy('users.'.$sort, strtolower($order) === 'asc' ? 'asc' : 'desc');
        }

        return $query;
    }

    public function createUser(array $attributes): User
    {
        $now = now();
        $id = DB::table('users')->insertGetId(array_merge(
            $this->hashPasswordAttribute($attributes),
            [
                'created_at' => $now,
                'updated_at' => $now,
            ]
        ));

        return $this->findById($id) ?? throw new \RuntimeException("User #{$id} not found after insert.");
    }

    public function updateUser(User $user, array $attributes): User
    {
        DB::table('users')->where('id', $user->id)->update(array_merge(
            $this->hashPasswordAttribute($attributes),
            ['updated_at' => now()]
        ));

        return $this->findById((int) $user->id) ?? $user;
    }

    /**
     * Query Builder bỏ qua cast hashed của User — hash thủ công giống Eloquent.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function hashPasswordAttribute(array $attributes): array
    {
        if (! array_key_exists('password', $attributes)) {
            return $attributes;
        }

        $password = $attributes['password'];
        if (! is_string($password) || $password === '') {
            return $attributes;
        }

        if (! Hash::isHashed($password)) {
            $attributes['password'] = Hash::make($password);
        }

        return $attributes;
    }

    public function upsertProfile(User $user, array $payload): void
    {
        if ((string) $user->type !== 'supplier' && (string) $user->type !== 'other') {
            return;
        }

        $existing = DB::table('profiles')->where('user_id', $user->id)->first();

        if ($existing === null) {
            DB::table('profiles')->insert(array_merge(
                $this->prepareProfileInsertRow($user, $payload),
                [
                    'user_id' => $user->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            ));

            return;
        }

        DB::table('profiles')->where('user_id', $user->id)->update(array_merge(
            $this->normalizeProfileUpdatePayload($payload),
            ['updated_at' => now()]
        ));
    }

    /**
     * SQL Server: tel, email, gender are NOT NULL on profiles.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function prepareProfileInsertRow(User $user, array $payload): array
    {
        $customerId = isset($payload['customer_id']) ? (int) $payload['customer_id'] : 0;

        $tel = trim((string) ($payload['tel'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $gender = $payload['gender'] ?? 0;
        if ($gender === null || $gender === '') {
            $gender = 0;
        }

        $row = array_merge($payload, [
            'customer_id' => $customerId > 0 ? $customerId : null,
            'tel' => $tel,
            'email' => $email,
            'gender' => (int) $gender,
            'is_active' => $this->normalizeProfileStatusBoolean($payload['is_active'] ?? $payload['status'] ?? true),
        ]);
        unset($row['status'], $row['birthday']);

        return $row;
    }

    private function normalizeProfileStatusBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1 || $value === '1') {
            return true;
        }

        if ($value === 0 || $value === '0') {
            return false;
        }

        return strtolower((string) $value) === 'active';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeProfileUpdatePayload(array $payload): array
    {
        if (array_key_exists('status', $payload)) {
            $payload['is_active'] = $this->normalizeProfileStatusBoolean($payload['status']);
            unset($payload['status']);
        }

        if (array_key_exists('is_active', $payload)) {
            $payload['is_active'] = $this->normalizeProfileStatusBoolean($payload['is_active']);
        }

        if (array_key_exists('birthday', $payload)) {
            $payload['birth_date'] = $payload['birthday'];
            unset($payload['birthday']);
        }

        foreach (['tel', 'email'] as $key) {
            if (array_key_exists($key, $payload) && $payload[$key] === null) {
                $payload[$key] = '';
            }
        }

        return $payload;
    }

    public function deleteById(int $id): void
    {
        DB::table('users')->where('id', $id)->delete();
    }

    public function deleteInternalUser(int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            DB::table('users')->where('id', $userId)->delete();
        });
        DB::connection('procurement')->table('user_function_access')->where('user_id', $userId)->delete();
    }

    public function updateSupplierProfileImage(int $userId, string $binary): void
    {
        if (DB::connection()->getDriverName() === 'sqlsrv') {
            $imageSql = 'CONVERT(VARBINARY(MAX), 0x'.bin2hex($binary).', 1)';
            DB::update(
                "UPDATE profiles SET image = {$imageSql}, updated_at = ? WHERE user_id = ?",
                [now(), $userId]
            );

            return;
        }

        DB::table('profiles')->where('user_id', $userId)->update([
            'image' => $binary,
            'updated_at' => now(),
        ]);
    }

    public function deleteSupplierUser(int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            DB::table('profiles')->where('user_id', $userId)->delete();
            DB::table('users')->where('id', $userId)->delete();
        });
        DB::connection('procurement')->table('user_function_access')->where('user_id', $userId)->delete();
    }

    public function deleteProfileByUserId(int $userId): void
    {
        DB::table('profiles')->where('user_id', $userId)->delete();
    }

    public function refreshWithRelations(User $user): User
    {
        $row = DB::table('users')
            ->leftJoin('profiles', 'profiles.user_id', '=', 'users.id')
            ->where('users.id', $user->id)
            ->first([
                'users.*',
                'profiles.id as profile_id',
                'profiles.user_id as profile_user_id',
                'profiles.customer_id',
                'profiles.email as profile_email',
            ]);

        return $row === null ? $user : $this->hydrateUserWithRelations($row, (string) $user->type);
    }

    public function findById(int $id): ?User
    {
        $row = app(\App\Services\AuthIdentityClient::class)->call('findById', ['id' => $id]);
        if (! is_array($row)) {
            return null;
        }

        return app(\App\Services\AuthIdentityClient::class)->userFromRow($row);
        return $this->hydrateUser(
            DB::table('users')->where('id', $id)->first()
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getProfilePayloadForUser(int $userId): ?array
    {
        return $this->getSupplierProfilePayloadForUser($userId);
    }

    /** @return array<string, mixed>|null */
    public function getSupplierProfilePayloadForUser(int $userId): ?array
    {
        $row = DB::table('profiles')
            ->join('users', 'users.id', '=', 'profiles.user_id')
            ->where('profiles.user_id', $userId)
            ->where('users.type', 'supplier')
            ->select([
                'profiles.email',
                'profiles.customer_id',
                'profiles.name',
                'profiles.tel',
                'profiles.image',
                'profiles.is_active',
                'profiles.employee_id_qltt',
                'profiles.employee_id_qlgt',
            ])
            ->first();

        if (! $row) {
            return null;
        }

        $employeeIdQltt = $row->employee_id_qltt !== null ? (int) $row->employee_id_qltt : null;
        $employeeIdQlgt = $row->employee_id_qlgt !== null ? (int) $row->employee_id_qlgt : null;

        return [
            'email' => $row->email,
            'customer_id' => $row->customer_id !== null ? (int) $row->customer_id : null,
            'name' => $row->name,
            'tel' => $row->tel,
            'image' => $row->image,
            'status' => $row->is_active,
            'employee_id_qltt' => $employeeIdQltt,
            'employee_id_qlgt' => $employeeIdQlgt,
            'employee_id_qltt_name' => $this->resolveDisplayNameById($employeeIdQltt),
            'employee_id_qlgt_name' => $this->resolveDisplayNameById($employeeIdQlgt),
        ];
    }

    /**
     * SQL expression: profile name with username fallback (supplier / local profile).
     */
    public static function displayNameSql(string $userAlias, string $profileAlias): string
    {
        return "COALESCE(NULLIF(LTRIM(RTRIM({$profileAlias}.name)), ''), {$userAlias}.username)";
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, string>
     */
    public function resolveDisplayNamesByUserIds(array $userIds): array
    {
        $client = app(\App\Services\AuthIdentityClient::class);

        return $client->intKeyMap($client->call('resolveDisplayNamesByUserIds', ['user_ids' => $userIds]));
        $userIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $userIds),
            static fn (int $id) => $id > 0
        )));
        if ($userIds === []) {
            return [];
        }

        $rows = DB::table('users')
            ->leftJoin('profiles', 'profiles.user_id', '=', 'users.id')
            ->whereIn('users.id', $userIds)
            ->get(['users.id', 'users.username', 'users.type', 'profiles.name as profile_name']);

        $result = [];
        $internalUsernames = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;
            $profileName = trim((string) ($row->profile_name ?? ''));
            if ($profileName !== '') {
                $result[$id] = $profileName;

                continue;
            }

            if ((string) $row->type === 'internal') {
                $internalUsernames[$id] = (string) $row->username;

                continue;
            }

            $username = trim((string) ($row->username ?? ''));
            if ($username !== '') {
                $result[$id] = $username;
            }
        }

        if ($internalUsernames !== []) {
            $bravoNames = $this->bravoResolveFullNamesByUsernames(array_values($internalUsernames));
            foreach ($internalUsernames as $id => $username) {
                $key = mb_strtolower(trim($username));
                $name = trim((string) ($bravoNames[$key] ?? ''));
                $result[$id] = $name !== '' ? $name : $username;
            }
        }

        return $result;
    }

    public function resolveDisplayNameById(?int $userId): ?string
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }

        $names = $this->resolveDisplayNamesByUserIds([$userId]);

        return $names[$userId] ?? null;
    }

    /**
     * @param  list<string>  $usernames
     * @return array<string, string> lowercase username => full name
     */
    public function bravoResolveFullNamesByUsernames(array $usernames): array
    {
        $usernames = array_values(array_unique(array_filter(array_map(
            static fn ($username) => trim((string) $username),
            $usernames
        ), static fn (string $username) => $username !== '')));
        if ($usernames === []) {
            return [];
        }

        $rows = DB::connection('bravo')
            ->table(DB::raw('B00UserList AS ul WITH (NOLOCK)'))
            ->where('ul.IsGroup', 0)
            ->whereIn('ul.UserName', $usernames)
            ->get(['ul.UserName', 'ul.FullName']);

        $map = [];
        foreach ($rows as $row) {
            $key = mb_strtolower(trim((string) $row->UserName));
            $fullName = trim((string) ($row->FullName ?? ''));
            if ($key !== '' && $fullName !== '') {
                $map[$key] = $fullName;
            }
        }

        return $map;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $displayFieldToUserIdField
     * @return list<array<string, mixed>>
     */
    public function hydrateRowsWithUserDisplayNames(array $rows, array $displayFieldToUserIdField): array
    {
        if ($rows === [] || $displayFieldToUserIdField === []) {
            return $rows;
        }

        $userIds = [];
        foreach ($rows as $row) {
            foreach ($displayFieldToUserIdField as $userIdField) {
                $userId = (int) ($row[$userIdField] ?? 0);
                if ($userId > 0) {
                    $userIds[] = $userId;
                }
            }
        }

        $names = $this->resolveDisplayNamesByUserIds($userIds);
        if ($names === []) {
            return $rows;
        }

        return array_map(function (array $row) use ($displayFieldToUserIdField, $names): array {
            foreach ($displayFieldToUserIdField as $displayField => $userIdField) {
                $userId = (int) ($row[$userIdField] ?? 0);
                if ($userId > 0 && isset($names[$userId])) {
                    $row[$displayField] = $names[$userId];
                }
            }

            return $row;
        }, $rows);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function hydrateRowWithUserDisplayName(array $row, string $displayField, string $userIdField): array
    {
        $userId = (int) ($row[$userIdField] ?? 0);
        if ($userId > 0) {
            $name = $this->resolveDisplayNameById($userId);
            if ($name !== null) {
                $row[$displayField] = $name;
            }
        }

        return $row;
    }

    public static function formatUserLookupLabel(string $username, ?string $name = null): string
    {
        $username = trim($username);
        $name = trim((string) ($name ?? ''));
        if ($username !== '' && $name !== '') {
            return "{$username} · {$name}";
        }

        return $username !== '' ? $username : $name;
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, string>
     */
    public function resolveUserLookupLabelsByUserIds(array $userIds): array
    {
        $client = app(\App\Services\AuthIdentityClient::class);

        return $client->intKeyMap($client->call('resolveUserLookupLabelsByUserIds', ['user_ids' => $userIds]));
        $userIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => (int) $id, $userIds),
            static fn (int $id) => $id > 0
        )));
        if ($userIds === []) {
            return [];
        }

        $usernames = DB::table('users')
            ->whereIn('id', $userIds)
            ->pluck('username', 'id');
        $names = $this->resolveDisplayNamesByUserIds($userIds);

        $result = [];
        foreach ($userIds as $userId) {
            $username = trim((string) ($usernames[$userId] ?? ''));
            $name = trim((string) ($names[$userId] ?? $username));
            $result[$userId] = self::formatUserLookupLabel($username, $name);
        }

        return $result;
    }

    public function resolveUserLookupLabelById(?int $userId): ?string
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }

        $labels = $this->resolveUserLookupLabelsByUserIds([$userId]);

        return $labels[$userId] ?? null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $displayFieldToUserIdField
     * @return list<array<string, mixed>>
     */
    public function hydrateRowsWithUserLookupLabels(array $rows, array $displayFieldToUserIdField): array
    {
        if ($rows === [] || $displayFieldToUserIdField === []) {
            return $rows;
        }

        $userIds = [];
        foreach ($rows as $row) {
            foreach ($displayFieldToUserIdField as $userIdField) {
                $userId = (int) ($row[$userIdField] ?? 0);
                if ($userId > 0) {
                    $userIds[] = $userId;
                }
            }
        }

        $labels = $this->resolveUserLookupLabelsByUserIds($userIds);
        if ($labels === []) {
            return $rows;
        }

        return array_map(function (array $row) use ($displayFieldToUserIdField, $labels): array {
            foreach ($displayFieldToUserIdField as $displayField => $userIdField) {
                $userId = (int) ($row[$userIdField] ?? 0);
                if ($userId > 0 && isset($labels[$userId])) {
                    $row[$displayField] = $labels[$userId];
                }
            }

            return $row;
        }, $rows);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function hydrateRowWithUserLookupLabel(array $row, string $displayField, string $userIdField): array
    {
        $userId = (int) ($row[$userIdField] ?? 0);
        if ($userId > 0) {
            $label = $this->resolveUserLookupLabelById($userId);
            if ($label !== null) {
                $row[$displayField] = $label;
            }
        }

        return $row;
    }

    public function resolveUsernameById(?int $userId): ?string
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }
        $name = app(\App\Services\AuthIdentityClient::class)->call('resolveUsernameById', ['id' => $userId]);

        return is_string($name) && $name !== '' ? $name : null;
        if ($userId === null || $userId <= 0) {
            return null;
        }

        $username = DB::table('users')->where('id', $userId)->value('username');

        return is_string($username) && trim($username) !== '' ? (string) $username : null;
    }

    private function applyProfileTextFilter(
        Builder $query,
        string $column,
        string $text,
        mixed $model,
    ): void {
        $matchType = strtolower((string) (is_array($model) ? ($model['type'] ?? 'contains') : 'contains'));
        $query->whereExists(function ($sub) use ($column, $text, $matchType): void {
            $sub->selectRaw('1')
                ->from('profiles')
                ->whereColumn('profiles.user_id', 'users.id');
            if ($matchType === 'equals') {
                $sub->where($column, '=', $text);
            } else {
                $sub->where($column, 'like', '%'.$text.'%');
            }
        });
    }

    private function extractAgTextFilterValue(mixed $model): ?string
    {
        if (! is_array($model)) {
            return null;
        }

        $candidate = $model['filter'] ?? null;
        if (is_string($candidate) || is_numeric($candidate)) {
            return trim((string) $candidate);
        }

        return null;
    }

    private function resolveUserTypeFilter(array $filters): ?string
    {
        if (! array_key_exists('type', $filters)) {
            return null;
        }

        $typeFilter = strtolower((string) $this->extractAgTextFilterValue($filters['type']));
        if (str_contains($typeFilter, 'internal')) {
            return 'internal';
        }
        if (str_contains($typeFilter, 'supplier')) {
            return 'supplier';
        }
        if (str_contains($typeFilter, 'other')) {
            return 'other';
        }

        return null;
    }

    private function hydrateUser(?object $row): ?User
    {
        if ($row === null) {
            return null;
        }

        $attrs = (array) $row;
        foreach (array_keys($attrs) as $key) {
            if (str_starts_with($key, 'profile_')) {
                unset($attrs[$key]);
            }
        }

        $user = new User;
        $user->exists = true;
        $user->setRawAttributes($attrs);

        return $user;
    }

    private function hydrateUserWithRelations(object $row, ?string $type): User
    {
        $user = $this->hydrateUser($row);
        if ($user === null) {
            throw new \RuntimeException('Failed to hydrate user row.');
        }

        $effectiveType = $type ?? (string) $user->type;
        if (in_array($effectiveType, ['supplier', 'other'], true) && ($row->profile_id ?? null)) {
            $profile = new Profile;
            $profile->exists = true;
            $profile->setRawAttributes([
                'id' => $row->profile_id,
                'user_id' => $row->profile_user_id,
                'customer_id' => $row->customer_id !== null ? (int) $row->customer_id : null,
                'email' => $row->profile_email ?? null,
                'name' => $row->profile_name ?? null,
                'tel' => $row->profile_tel ?? null,
                'dept_id' => isset($row->profile_dept_id) ? (int) $row->profile_dept_id : null,
                'birth_date' => $row->profile_birth_date ?? null,
                'gender' => $row->profile_gender ?? null,
                'address' => $row->profile_address ?? null,
                'image' => $row->profile_image ?? null,
                'is_active' => $this->normalizeProfileStatusBoolean($row->profile_is_active ?? true),
                'employee_id_qltt' => isset($row->profile_employee_id_qltt) ? (int) $row->profile_employee_id_qltt : null,
            ]);
            $user->setRelation('profile', $profile);
        }

        return $user;
    }

    /**
     * @param  list<int>  $customerIds
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function supplierRecipientRows(array $customerIds): \Illuminate\Support\Collection
    {
        $rows = app(\App\Services\AuthIdentityClient::class)->call('supplier_recipients', [
            'customer_ids' => $customerIds,
        ]);

        return collect(is_array($rows) ? $rows : [])->map(static fn ($row) => (object) $row);
    }
}
