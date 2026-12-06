<?php

namespace App\Services\Inventory;

use App\Models\InventoryAttachment;
use App\Models\InventoryChemicalItem;
use App\Models\InventoryEquipmentItem;
use App\Models\InventoryLookupValue;
use App\Models\InventorySession;
use App\Models\User;
use App\Services\AuthIdentityClient;
use App\Services\InternalAuthorizationService;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryExportService
{
    public function __construct(
        private readonly InventoryAccessService $access,
        private readonly InternalAuthorizationService $authorization,
        private readonly AuthIdentityClient $identity,
        private readonly InventoryAudit $audit,
    ) {}

    public function download(User $user, int $sessionId, ?string $only): StreamedResponse
    {
        $module = (string) config('auth.authz.MODULE_INVENTORY_SESSION');
        $report = (string) config('auth.authz.MODULE_INVENTORY_REPORT');
        $export = (string) config('auth.authz.FN_EXPORT');
        if (! $this->authorization->can($user, $module, $export) && ! $this->authorization->can($user, $report, $export)) {
            abort(403, __('api.exceptions.forbidden'));
        }
        $session = InventorySession::query()->with('warehouse')->find($sessionId);
        if ($session === null || ! $this->access->isMember($user, (int) $session->id)) {
            abort(404);
        }
        $withBook = $this->access->canViewBookQuantity($user) && $this->access->canExportBookQuantity($user);
        $this->audit->write((int) $session->id, 'session', (int) $session->id, 'inventory_exported', $user, null, [
            'scope' => $only ?? 'all',
        ], null);
        $book = IOFactory::load((string) config('inventory.template'));
        $lookups = InventoryLookupValue::query()->where('is_active', true)->get()->keyBy('id');
        $names = $this->names($session);
        $links = $this->linkCounts($session);
        $frontend = $this->hasImages($links) ? $this->frontendBase() : null;
        $this->lists($book);
        if ($only !== 'equipment') {
            $this->fillChemicals($book->getSheetByName('Nhóm Hóa chất'), $session, $lookups, $names, $links, $frontend, $withBook);
        } else {
            $this->clearSamples($book->getSheetByName('Nhóm Hóa chất'), 'AD');
        }
        if ($only !== 'chemicals') {
            $this->fillEquipment($book->getSheetByName('Nhóm thiết bị'), $session, $lookups, $names, $links, $frontend, $withBook);
        } else {
            $this->clearSamples($book->getSheetByName('Nhóm thiết bị'), 'Z');
        }
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $session->warehouse?->code) ?: 'kho';
        $sessionCode = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $session->code) ?: 'dot';
        $filename = 'Kiem_ke_'.$code.'_'.$sessionCode.'.xlsx';

        return response()->streamDownload(function () use ($book): void {
            $writer = IOFactory::createWriter($book, 'Xlsx');
            $writer->setPreCalculateFormulas(false);
            $writer->save('php://output');
            $book->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  Collection<int, InventoryLookupValue>  $lookups
     * @param  array<int, string>  $names
     * @param  array<string, int>  $links
     */
    private function fillChemicals(Worksheet $sheet, InventorySession $session, $lookups, array $names, array $links, ?string $frontend, bool $withBook): void
    {
        $rows = InventoryChemicalItem::query()->where('inventory_session_id', $session->id)->orderBy('id')->get();
        $last = max(6, 5 + $rows->count());
        $this->prepare($sheet, 'AD', $last, ['A', 'O', 'P', 'R', 'S']);
        $this->applyLists($sheet, [
            'I' => 'UNIT',
            'T' => 'PACKAGING_STATUS',
            'U' => 'LABEL_STATUS',
            'V' => 'CHEMICAL_APPEARANCE',
            'AA' => 'CHEMICAL_PROPOSED',
        ], $last);
        foreach ($rows as $index => $line) {
            $row = 6 + $index;
            $this->text($sheet, 'B'.$row, $line->bravo_item_code);
            $this->text($sheet, 'C'.$row, $line->item_name);
            $this->text($sheet, 'D'.$row, $line->manufacturer);
            $this->text($sheet, 'E'.$row, $line->batch_no);
            $this->date($sheet, 'F'.$row, $line->manufacturing_date);
            $this->date($sheet, 'G'.$row, $line->expiry_date);
            $this->number($sheet, 'H'.$row, $line->net_weight_per_unit);
            $this->text($sheet, 'I'.$row, $lookups->get((int) $line->unit_id)?->name_vi);
            $this->text($sheet, 'J'.$row, $session->warehouse?->name);
            $this->date($sheet, 'K'.$row, $line->counting_date);
            $this->number($sheet, 'L'.$row, $line->full_package_quantity);
            $this->number($sheet, 'M'.$row, $line->partial_package_quantity);
            $this->number($sheet, 'N'.$row, $line->partial_net_weight);
            $this->book($sheet, 'Q'.$row, $withBook ? $line->book_quantity : null);
            $this->text($sheet, 'T'.$row, $lookups->get((int) $line->packaging_status_id)?->name_vi);
            $this->text($sheet, 'U'.$row, $lookups->get((int) $line->label_status_id)?->name_vi);
            $this->text($sheet, 'V'.$row, $lookups->get((int) $line->appearance_status_id)?->name_vi);
            $this->imageLink($sheet, 'W'.$row, $frontend, (int) $session->id, 'chemical', (int) $line->id, $links['chemical:'.$line->id] ?? 0);
            $this->text($sheet, 'X'.$row, $line->branch);
            $this->text($sheet, 'Y'.$row, $line->sales_person);
            $this->text($sheet, 'Z'.$row, $line->customer_project);
            $this->text($sheet, 'AA'.$row, $lookups->get((int) $line->proposed_action_id)?->name_vi);
            $this->text($sheet, 'AB'.$row, $line->remark);
            $this->text($sheet, 'AC'.$row, $names[(int) $line->counted_by_user_id] ?? null);
            $this->text($sheet, 'AD'.$row, $names[(int) $line->supervised_by_user_id] ?? null);
        }
    }

    /**
     * @param  Collection<int, InventoryLookupValue>  $lookups
     * @param  array<int, string>  $names
     * @param  array<string, int>  $links
     */
    private function fillEquipment(Worksheet $sheet, InventorySession $session, $lookups, array $names, array $links, ?string $frontend, bool $withBook): void
    {
        $rows = InventoryEquipmentItem::query()->where('inventory_session_id', $session->id)->orderBy('id')->get();
        $last = max(6, 5 + $rows->count());
        $this->prepare($sheet, 'Z', $last, ['A']);
        $this->applyLists($sheet, [
            'B' => 'EQUIPMENT_CATEGORY',
            'J' => 'UNIT',
            'O' => 'USAGE_STATUS',
            'P' => 'PACKAGING_STATUS',
            'Q' => 'EQUIPMENT_APPEARANCE',
            'R' => 'COMPLETENESS_STATUS',
            'W' => 'EQUIPMENT_PROPOSED',
        ], $last);
        foreach ($rows as $index => $line) {
            $row = 6 + $index;
            $this->text($sheet, 'B'.$row, $lookups->get((int) $line->category_id)?->name_vi);
            $this->text($sheet, 'C'.$row, $line->bravo_item_code);
            $this->text($sheet, 'D'.$row, $line->item_name);
            $this->text($sheet, 'E'.$row, $line->model_no);
            $this->text($sheet, 'F'.$row, $line->serial_no);
            $this->text($sheet, 'G'.$row, $line->manufacturer);
            $this->text($sheet, 'H'.$row, $line->country_of_origin);
            $this->number($sheet, 'I'.$row, $line->manufacturing_year);
            $this->text($sheet, 'J'.$row, $lookups->get((int) $line->unit_id)?->name_vi);
            $this->text($sheet, 'K'.$row, $session->warehouse?->name);
            $this->book($sheet, 'L'.$row, $withBook ? $line->book_quantity : null);
            $this->date($sheet, 'M'.$row, $line->counting_date);
            $this->number($sheet, 'N'.$row, $line->actual_quantity);
            $this->text($sheet, 'O'.$row, $lookups->get((int) $line->usage_status_id)?->name_vi);
            $this->text($sheet, 'P'.$row, $lookups->get((int) $line->packaging_status_id)?->name_vi);
            $this->text($sheet, 'Q'.$row, $lookups->get((int) $line->appearance_status_id)?->name_vi);
            $this->text($sheet, 'R'.$row, $lookups->get((int) $line->completeness_status_id)?->name_vi);
            $this->imageLink($sheet, 'S'.$row, $frontend, (int) $session->id, 'equipment', (int) $line->id, $links['equipment:'.$line->id] ?? 0);
            $this->text($sheet, 'T'.$row, $line->department_branch);
            $this->text($sheet, 'U'.$row, $line->sales_person);
            $this->text($sheet, 'V'.$row, $line->customer_project);
            $this->text($sheet, 'W'.$row, $lookups->get((int) $line->proposed_action_id)?->name_vi);
            $this->text($sheet, 'X'.$row, $line->remark);
            $this->text($sheet, 'Y'.$row, $names[(int) $line->counted_by_user_id] ?? null);
            $this->text($sheet, 'Z'.$row, $names[(int) $line->supervised_by_user_id] ?? null);
        }
    }

    /**
     * @param  list<string>  $formulas
     */
    private function prepare(Worksheet $sheet, string $lastColumn, int $lastRow, array $formulas): void
    {
        $templates = [];
        foreach ($formulas as $column) {
            $templates[$column] = (string) $sheet->getCell($column.'6')->getValue();
        }
        $existing = $sheet->getHighestDataRow();
        $end = max($existing, $lastRow);
        for ($row = 6; $row <= $end; $row++) {
            if ($row > 505) {
                $sheet->duplicateStyle($sheet->getStyle('A6:'.$lastColumn.'6'), 'A'.$row.':'.$lastColumn.$row);
                $sheet->getRowDimension($row)->setRowHeight($sheet->getRowDimension(6)->getRowHeight());
            }
            foreach ($this->letters($lastColumn) as $column) {
                if (isset($templates[$column])) {
                    $formula = $this->shift((string) $templates[$column], 6, $row);
                    $sheet->getCell($column.$row)->setValueExplicit($formula === '' ? null : $formula, $formula === '' ? DataType::TYPE_NULL : DataType::TYPE_FORMULA);

                    continue;
                }
                $sheet->getCell($column.$row)->setValueExplicit(null, DataType::TYPE_NULL);
            }
        }
        if ($lastRow > 505) {
            $area = (string) $sheet->getPageSetup()->getPrintArea();
            if ($area !== '') {
                $sheet->getPageSetup()->setPrintArea((string) preg_replace('/\d+$/', (string) $lastRow, $area));
            }
        }
    }

    private function clearSamples(Worksheet $sheet, string $lastColumn): void
    {
        $this->prepare($sheet, $lastColumn, 6, $lastColumn === 'AD' ? ['A', 'O', 'P', 'R', 'S'] : ['A']);
    }

    private function lists(Spreadsheet $book): void
    {
        $sheet = $book->getSheetByName('_lists') ?? $book->createSheet();
        $sheet->setTitle('_lists');
        $sheet->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
        $column = 1;
        foreach ($this->listDefinitions() as $definition) {
            $values = InventoryLookupValue::query()
                ->whereHas('type', fn ($query) => $query->where('code', $definition['type']))
                ->where('is_active', true)
                ->when($definition['exclude'] !== null, fn ($query) => $query->where('code', '!=', $definition['exclude']))
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('name_vi');
            $row = 1;
            foreach ($values as $name) {
                $sheet->getCell([$column, $row])->setValueExplicit((string) $name, DataType::TYPE_STRING);
                $row++;
            }
            $column++;
        }
    }

    /**
     * @param  array<string, string>  $columns
     */
    private function applyLists(Worksheet $sheet, array $columns, int $lastRow): void
    {
        $definitions = $this->listDefinitions();
        $order = array_column($definitions, 'key');
        $ranges = [];
        foreach ($columns as $letter => $type) {
            $index = array_search($type, $order, true);
            $definition = $definitions[$index];
            $count = InventoryLookupValue::query()
                ->whereHas('type', fn ($query) => $query->where('code', $definition['type']))
                ->where('is_active', true)
                ->when($definition['exclude'] !== null, fn ($query) => $query->where('code', '!=', $definition['exclude']))
                ->count();
            $listColumn = Coordinate::stringFromColumnIndex((int) $index + 1);
            $ranges[$letter] = "'_lists'!$".$listColumn.'$1:$'.$listColumn.'$'.max(1, $count);
        }
        foreach (array_keys($sheet->getDataValidationCollection()) as $coordinate) {
            preg_match('/^([A-Z]+)/', (string) $coordinate, $matched);
            $letter = $matched[1] ?? '';
            if (! isset($ranges[$letter])) {
                continue;
            }
            $validation = $sheet->getDataValidation($coordinate);
            $validation->setType(DataValidation::TYPE_LIST);
            $validation->setFormula1($ranges[$letter]);
            $validation->setAllowBlank(true);
            $validation->setShowDropDown(false);
            $sheet->setDataValidation($coordinate, $validation);
        }
        if ($lastRow > 505) {
            foreach ($ranges as $letter => $formula) {
                $validation = new DataValidation;
                $validation->setType(DataValidation::TYPE_LIST);
                $validation->setFormula1($formula);
                $validation->setAllowBlank(true);
                $validation->setShowDropDown(false);
                $sheet->setDataValidation($letter.'506:'.$letter.$lastRow, $validation);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    private function names(InventorySession $session): array
    {
        $chemicals = InventoryChemicalItem::query()->where('inventory_session_id', $session->id)->get(['counted_by_user_id', 'supervised_by_user_id']);
        $equipment = InventoryEquipmentItem::query()->where('inventory_session_id', $session->id)->get(['counted_by_user_id', 'supervised_by_user_id']);
        $ids = [];
        foreach ([...$chemicals, ...$equipment] as $line) {
            foreach (['counted_by_user_id', 'supervised_by_user_id'] as $field) {
                if ($line->getAttribute($field) !== null) {
                    $ids[] = (int) $line->getAttribute($field);
                }
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return [];
        }
        try {
            $users = $this->identity->users(['ids' => $ids, 'types' => ['internal', 'other']]);
        } catch (\Throwable) {
            return [];
        }
        $names = [];
        foreach ($users as $person) {
            $names[(int) $person->id] = (string) ($person->username !== '' ? $person->username : $person->id);
        }

        return $names;
    }

    /**
     * @return array<string, int>
     */
    private function linkCounts(InventorySession $session): array
    {
        $files = InventoryAttachment::query()
            ->where(function ($query) use ($session): void {
                $query->where(function ($inner) use ($session): void {
                    $inner->where('attachable_type', 'chemical')->whereIn(
                        'attachable_id',
                        InventoryChemicalItem::query()->select('id')->where('inventory_session_id', $session->id)
                    );
                })->orWhere(function ($inner) use ($session): void {
                    $inner->where('attachable_type', 'equipment')->whereIn(
                        'attachable_id',
                        InventoryEquipmentItem::query()->select('id')->where('inventory_session_id', $session->id)
                    );
                });
            })
            ->get(['attachable_type', 'attachable_id']);
        $map = [];
        foreach ($files as $file) {
            $key = $file->attachable_type.':'.$file->attachable_id;
            $map[$key] = ($map[$key] ?? 0) + 1;
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $links
     */
    private function hasImages(array $links): bool
    {
        foreach ($links as $count) {
            if ($count > 0) {
                return true;
            }
        }

        return false;
    }

    private function frontendBase(): string
    {
        $url = rtrim((string) config('inventory.frontend_url'), '/');
        $parts = parse_url($url);
        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        if ($url === '' || $host === '' || ! in_array($scheme, ['http', 'https'], true)) {
            abort(500, __('api.inventory.frontend_url_missing'));
        }
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        return $scheme.'://'.$host.$port.$path;
    }

    private function imageLink(Worksheet $sheet, string $coordinate, ?string $frontend, int $sessionId, string $kind, int $itemId, int $count): void
    {
        if ($count < 1 || $frontend === null) {
            return;
        }
        $cell = $sheet->getCell($coordinate);
        $cell->setValueExplicit('Xem ảnh ('.$count.')', DataType::TYPE_STRING);
        $cell->getHyperlink()->setUrl($frontend.'/pmsx/inventory/sessions/'.$sessionId.'/images/'.$kind.'/'.$itemId);
        $sheet->getStyle($coordinate)->getFont()->setUnderline(true);
        $sheet->getStyle($coordinate)->getFont()->getColor()->setARGB('FF1D4ED8');
    }

    /**
     * @return list<array{key: string, type: string, exclude: ?string}>
     */
    private function listDefinitions(): array
    {
        return [
            ['key' => 'UNIT', 'type' => 'UNIT', 'exclude' => null],
            ['key' => 'PACKAGING_STATUS', 'type' => 'PACKAGING_STATUS', 'exclude' => null],
            ['key' => 'LABEL_STATUS', 'type' => 'LABEL_STATUS', 'exclude' => null],
            ['key' => 'CHEMICAL_APPEARANCE', 'type' => 'CHEMICAL_APPEARANCE', 'exclude' => null],
            ['key' => 'CHEMICAL_PROPOSED', 'type' => 'PROPOSED_ACTION', 'exclude' => 'cach_ly_cho_danh_gia_khong_phay'],
            ['key' => 'EQUIPMENT_PROPOSED', 'type' => 'PROPOSED_ACTION', 'exclude' => 'cach_ly_cho_danh_gia'],
            ['key' => 'EQUIPMENT_CATEGORY', 'type' => 'EQUIPMENT_CATEGORY', 'exclude' => null],
            ['key' => 'USAGE_STATUS', 'type' => 'USAGE_STATUS', 'exclude' => null],
            ['key' => 'EQUIPMENT_APPEARANCE', 'type' => 'EQUIPMENT_APPEARANCE', 'exclude' => null],
            ['key' => 'COMPLETENESS_STATUS', 'type' => 'COMPLETENESS_STATUS', 'exclude' => null],
        ];
    }

    private function text(Worksheet $sheet, string $coordinate, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $sheet->getCell($coordinate)->setValueExplicit((string) $value, DataType::TYPE_STRING);
    }

    private function number(Worksheet $sheet, string $coordinate, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $sheet->getCell($coordinate)->setValueExplicit((float) $value, DataType::TYPE_NUMERIC);
    }

    private function book(Worksheet $sheet, string $coordinate, mixed $value): void
    {
        $cell = $sheet->getCell($coordinate);
        if ($value === null || $value === '') {
            $cell->setValueExplicit(null, DataType::TYPE_NULL);

            return;
        }
        $cell->setValueExplicit((float) $value, DataType::TYPE_NUMERIC);
    }

    private function date(Worksheet $sheet, string $coordinate, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $text = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value;
        $sheet->getCell($coordinate)->setValueExplicit(Date::stringToExcel($text), DataType::TYPE_NUMERIC);
        $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('DD/MM/YYYY');
    }

    private function shift(string $formula, int $from, int $to): string
    {
        if ($formula === '' || $from === $to) {
            return $formula;
        }

        return (string) preg_replace_callback('/(\$?)([A-Z]{1,3})(\$?)(\d+)/', function (array $match) use ($from, $to): string {
            if ((int) $match[4] !== $from) {
                return $match[0];
            }

            return $match[1].$match[2].$match[3].$to;
        }, $formula);
    }

    /**
     * @return list<string>
     */
    private function letters(string $last): array
    {
        $letters = [];
        $current = 'A';
        while (true) {
            $letters[] = $current;
            if ($current === $last) {
                return $letters;
            }
            $current++;
        }
    }
}
