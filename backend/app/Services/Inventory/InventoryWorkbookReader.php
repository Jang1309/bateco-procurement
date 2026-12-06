<?php

namespace App\Services\Inventory;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class InventoryWorkbookReader
{
    /**
     * Sheet rows are 1-based and item data starts at row 6, so this ceiling
     * covers 10,000 item rows. A sheet that continues past it is rejected.
     */
    private const MAX_SHEET_ROW = 10005;

    /**
     * @param  callable(string, string, string): ?int  $lookup
     * @return array{rows: list<array<string, mixed>>, book_column_present: bool}
     */
    public function readItems(string $path, string $warehouseCode, string $warehouseName, bool $includeCount, callable $lookup, ?callable $tick = null): array
    {
        $book = IOFactory::load($path);
        $rows = [];
        $bookColumn = false;
        foreach ([
            ['title' => 'Nhóm Hóa chất', 'kind' => 'chemical', 'index' => 0],
            ['title' => 'Nhóm thiết bị', 'kind' => 'equipment', 'index' => 1],
        ] as $sheet) {
            $worksheet = $book->getSheetByName($sheet['title']);
            if ($worksheet === null) {
                continue;
            }
            $highest = $this->highestRow($worksheet);
            $this->beat($tick, 0);
            for ($number = 6; $number <= $highest; $number++) {
                $this->beat($tick, $number);
                $parsed = $this->parseItemRow($worksheet, $number, $sheet['kind'], $sheet['index'], $warehouseCode, $warehouseName, $includeCount, $lookup);
                if ($parsed === null) {
                    continue;
                }
                $bookColumn = $bookColumn || $parsed['book_column_present'];
                unset($parsed['book_column_present']);
                $rows[] = $parsed;
            }
        }
        $book->disconnectWorksheets();

        return ['rows' => $rows, 'book_column_present' => $bookColumn];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function readBookSheet(string $path, ?callable $tick = null): array
    {
        $book = IOFactory::load($path);
        $sheet = $book->getSheet(0);
        $rows = [];
        $highest = $this->highestRow($sheet);
        $this->beat($tick, 0);
        for ($number = 2; $number <= $highest; $number++) {
            $this->beat($tick, $number);
            $values = [];
            foreach (range('A', 'H') as $index => $letter) {
                $values[$index] = $this->text($sheet->getCell($letter.$number));
            }
            if (implode('', $values) === '') {
                continue;
            }
            $rows[] = [
                'row_number' => $number,
                'line_id' => $values[0] === '' ? null : $values[0],
                'item_type' => strtolower($values[1]),
                'bravo_item_code' => $values[2] === '' ? null : $values[2],
                'item_name' => $values[3] === '' ? null : $values[3],
                'identity' => $values[4] === '' ? null : $values[4],
                'unit_name' => $values[5] === '' ? null : $values[5],
                'book_quantity' => $values[6] === '' ? null : $values[6],
                'version' => $values[7] === '' ? null : $values[7],
            ];
        }
        $book->disconnectWorksheets();

        return $rows;
    }

    /**
     * @param  callable(string, string, string): ?int  $lookup
     * @return array<string, mixed>|null
     */
    private function parseItemRow($sheet, int $number, string $kind, int $index, string $warehouseCode, string $warehouseName, bool $includeCount, callable $lookup): ?array
    {
        $fields = [];
        $errors = [];
        $warnings = [];
        $bookPresent = false;
        $hasData = false;
        foreach ($this->columns($kind) as $letter => $column) {
            $cell = $sheet->getCell($letter.$number);
            if ($column['group'] === 'formula' || $column['group'] === 'ignore' || $cell->getDataType() === DataType::TYPE_FORMULA) {
                continue;
            }
            if ($column['group'] === 'book') {
                if ($this->text($cell) !== '') {
                    $bookPresent = true;
                }

                continue;
            }
            $value = $this->text($cell);
            if ($value === '') {
                continue;
            }
            $hasData = true;
            if ($column['group'] === 'image') {
                $warnings[] = $this->issue($letter, 'image', __('api.inventory.import_image_unsupported'));

                continue;
            }
            if ($column['group'] === 'warehouse') {
                if (! $this->sameWarehouse($value, $warehouseCode, $warehouseName)) {
                    $errors[] = $this->issue($letter, 'warehouse', __('api.inventory.import_wrong_warehouse'), $value);
                }

                continue;
            }
            if ($column['group'] === 'count' && ! $includeCount) {
                $warnings[] = $this->issue($letter, (string) $column['field'], __('api.inventory.import_count_ignored'));

                continue;
            }
            $parsed = $this->parseValue($cell, $column, $lookup, $kind);
            if ($parsed['error'] !== null) {
                $errors[] = $this->issue($letter, (string) $column['field'], $parsed['error'], $column['group'] === 'book' ? null : $value);

                continue;
            }
            $fields[(string) $column['field']] = $parsed['value'];
        }
        if (! $hasData && ! $bookPresent) {
            return null;
        }
        if (trim((string) ($fields['item_name'] ?? '')) === '') {
            $errors[] = $this->issue($kind === 'chemical' ? 'C' : 'D', 'item_name', __('api.inventory.required'));
        }
        $this->checkDateOrder($fields, $errors);

        return [
            'sheet_name' => $kind === 'chemical' ? 'Nhóm Hóa chất' : 'Nhóm thiết bị',
            'sheet_index' => $index,
            'row_number' => $number,
            'kind' => $kind,
            'fields' => $fields,
            'errors' => $errors,
            'warnings' => $warnings,
            'book_column_present' => $bookPresent,
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<array<string, mixed>>  $errors
     */
    private function checkDateOrder(array $fields, array &$errors): void
    {
        $made = $fields['manufacturing_date'] ?? null;
        $expiry = $fields['expiry_date'] ?? null;
        if (is_string($made) && is_string($expiry) && $made > $expiry) {
            $errors[] = $this->issue('G', 'expiry_date', __('api.inventory.date_order'));
        }
    }

    /**
     * @param  array{field?: string, group: string, type?: string, lookup?: string}  $column
     * @param  callable(string, string, string): ?int  $lookup
     * @return array{value: mixed, error: ?string}
     */
    private function parseValue(Cell $cell, array $column, callable $lookup, string $kind): array
    {
        $type = $column['type'] ?? 'text';
        if ($type === 'date') {
            return $this->dateValue($cell);
        }
        if ($type === 'decimal') {
            $text = $this->text($cell);
            if ($text !== '' && ! preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,6})?$/', str_replace(',', '.', $text))) {
                return ['value' => null, 'error' => __('api.inventory.decimal')];
            }
            $text = str_replace(',', '.', $text);

            return ['value' => $text === '' ? null : $text, 'error' => null];
        }
        if ($type === 'year') {
            $year = (int) $this->text($cell);
            if ($year < 1900 || $year > 2100) {
                return ['value' => null, 'error' => __('api.inventory.date_invalid')];
            }

            return ['value' => $year, 'error' => null];
        }
        if ($type === 'lookup') {
            $label = $this->text($cell);
            $id = $lookup((string) $column['lookup'], $label, $kind);
            if ($id === null) {
                return ['value' => null, 'error' => __('api.inventory.lookup_invalid')];
            }

            return ['value' => $id, 'error' => null];
        }

        return ['value' => $this->text($cell), 'error' => null];
    }

    /**
     * @return array{value: ?string, error: ?string}
     */
    private function dateValue(Cell $cell): array
    {
        $value = $cell->getValue();
        if ($value === null || $value === '') {
            return ['value' => null, 'error' => null];
        }
        if (is_numeric($value) && (Date::isDateTime($cell) || ((float) $value > 20000 && (float) $value < 80000))) {
            return ['value' => Date::excelToDateTimeObject((float) $value)->format('Y-m-d'), 'error' => null];
        }
        if ($value instanceof \DateTimeInterface) {
            return ['value' => $value->format('Y-m-d'), 'error' => null];
        }
        $text = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $text, $match) && checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return ['value' => sprintf('%04d-%02d-%02d', $match[1], $match[2], $match[3]), 'error' => null];
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $text, $match) && checkdate((int) $match[2], (int) $match[1], (int) $match[3])) {
            return ['value' => sprintf('%04d-%02d-%02d', $match[3], $match[2], $match[1]), 'error' => null];
        }

        return ['value' => null, 'error' => __('api.inventory.date_invalid')];
    }

    private function text(Cell $cell): string
    {
        $value = $cell->getValue();
        if ($value === null) {
            return '';
        }
        if ($cell->getDataType() === DataType::TYPE_STRING || $cell->getDataType() === DataType::TYPE_INLINE) {
            return trim((string) $value);
        }
        if (is_numeric($value)) {
            $text = rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');

            return $text === '' ? '0' : $text;
        }

        return trim((string) $value);
    }

    private function sameWarehouse(string $value, string $code, string $name): bool
    {
        $needle = mb_strtolower(trim($value));

        return $needle === mb_strtolower(trim($code)) || $needle === mb_strtolower(trim($name));
    }

    /**
     * @return array{column: string, field: string, message: string, value: ?string}
     */
    private function issue(string $column, string $field, string $message, ?string $value = null): array
    {
        return [
            'column' => $column,
            'field' => $field,
            'message' => $message,
            'value' => $field === 'book_quantity' ? null : $value,
        ];
    }

    private function beat(?callable $tick, int $number): void
    {
        if ($tick === null || ($number !== 0 && $number % 100 !== 0)) {
            return;
        }
        if ($tick() === false) {
            throw new InventoryLeaseLost;
        }
    }

    private function highestRow(Worksheet $sheet): int
    {
        $highest = (int) $sheet->getHighestDataRow();
        if ($highest > self::MAX_SHEET_ROW) {
            throw new \RuntimeException(__('api.inventory.import_sheet_too_large'));
        }

        return $highest;
    }

    /**
     * @return array<string, array{field?: string, group: string, type?: string, lookup?: string}>
     */
    private function columns(string $kind): array
    {
        if ($kind === 'chemical') {
            return [
                'A' => ['group' => 'formula'],
                'B' => ['group' => 'identity', 'field' => 'bravo_item_code', 'type' => 'text'],
                'C' => ['group' => 'identity', 'field' => 'item_name', 'type' => 'text'],
                'D' => ['group' => 'identity', 'field' => 'manufacturer', 'type' => 'text'],
                'E' => ['group' => 'identity', 'field' => 'batch_no', 'type' => 'text'],
                'F' => ['group' => 'identity', 'field' => 'manufacturing_date', 'type' => 'date'],
                'G' => ['group' => 'identity', 'field' => 'expiry_date', 'type' => 'date'],
                'H' => ['group' => 'identity', 'field' => 'net_weight_per_unit', 'type' => 'decimal'],
                'I' => ['group' => 'identity', 'field' => 'unit_id', 'type' => 'lookup', 'lookup' => 'UNIT'],
                'J' => ['group' => 'warehouse'],
                'K' => ['group' => 'count', 'field' => 'counting_date', 'type' => 'date'],
                'L' => ['group' => 'count', 'field' => 'full_package_quantity', 'type' => 'decimal'],
                'M' => ['group' => 'count', 'field' => 'partial_package_quantity', 'type' => 'decimal'],
                'N' => ['group' => 'count', 'field' => 'partial_net_weight', 'type' => 'decimal'],
                'O' => ['group' => 'formula'],
                'P' => ['group' => 'formula'],
                'Q' => ['group' => 'book', 'field' => 'book_quantity'],
                'R' => ['group' => 'formula'],
                'S' => ['group' => 'formula'],
                'T' => ['group' => 'count', 'field' => 'packaging_status_id', 'type' => 'lookup', 'lookup' => 'PACKAGING_STATUS'],
                'U' => ['group' => 'count', 'field' => 'label_status_id', 'type' => 'lookup', 'lookup' => 'LABEL_STATUS'],
                'V' => ['group' => 'count', 'field' => 'appearance_status_id', 'type' => 'lookup', 'lookup' => 'CHEMICAL_APPEARANCE'],
                'W' => ['group' => 'image'],
                'X' => ['group' => 'management', 'field' => 'branch', 'type' => 'text'],
                'Y' => ['group' => 'management', 'field' => 'sales_person', 'type' => 'text'],
                'Z' => ['group' => 'management', 'field' => 'customer_project', 'type' => 'text'],
                'AA' => ['group' => 'management', 'field' => 'proposed_action_id', 'type' => 'lookup', 'lookup' => 'PROPOSED_ACTION'],
                'AB' => ['group' => 'management', 'field' => 'remark', 'type' => 'text'],
                'AC' => ['group' => 'ignore'],
                'AD' => ['group' => 'ignore'],
            ];
        }

        return [
            'A' => ['group' => 'formula'],
            'B' => ['group' => 'identity', 'field' => 'category_id', 'type' => 'lookup', 'lookup' => 'EQUIPMENT_CATEGORY'],
            'C' => ['group' => 'identity', 'field' => 'bravo_item_code', 'type' => 'text'],
            'D' => ['group' => 'identity', 'field' => 'item_name', 'type' => 'text'],
            'E' => ['group' => 'identity', 'field' => 'model_no', 'type' => 'text'],
            'F' => ['group' => 'identity', 'field' => 'serial_no', 'type' => 'text'],
            'G' => ['group' => 'identity', 'field' => 'manufacturer', 'type' => 'text'],
            'H' => ['group' => 'identity', 'field' => 'country_of_origin', 'type' => 'text'],
            'I' => ['group' => 'identity', 'field' => 'manufacturing_year', 'type' => 'year'],
            'J' => ['group' => 'identity', 'field' => 'unit_id', 'type' => 'lookup', 'lookup' => 'UNIT'],
            'K' => ['group' => 'warehouse'],
            'L' => ['group' => 'book', 'field' => 'book_quantity'],
            'M' => ['group' => 'count', 'field' => 'counting_date', 'type' => 'date'],
            'N' => ['group' => 'count', 'field' => 'actual_quantity', 'type' => 'decimal'],
            'O' => ['group' => 'count', 'field' => 'usage_status_id', 'type' => 'lookup', 'lookup' => 'USAGE_STATUS'],
            'P' => ['group' => 'count', 'field' => 'packaging_status_id', 'type' => 'lookup', 'lookup' => 'PACKAGING_STATUS'],
            'Q' => ['group' => 'count', 'field' => 'appearance_status_id', 'type' => 'lookup', 'lookup' => 'EQUIPMENT_APPEARANCE'],
            'R' => ['group' => 'count', 'field' => 'completeness_status_id', 'type' => 'lookup', 'lookup' => 'COMPLETENESS_STATUS'],
            'S' => ['group' => 'image'],
            'T' => ['group' => 'management', 'field' => 'department_branch', 'type' => 'text'],
            'U' => ['group' => 'management', 'field' => 'sales_person', 'type' => 'text'],
            'V' => ['group' => 'management', 'field' => 'customer_project', 'type' => 'text'],
            'W' => ['group' => 'management', 'field' => 'proposed_action_id', 'type' => 'lookup', 'lookup' => 'PROPOSED_ACTION'],
            'X' => ['group' => 'management', 'field' => 'remark', 'type' => 'text'],
            'Y' => ['group' => 'ignore'],
            'Z' => ['group' => 'ignore'],
        ];
    }
}
