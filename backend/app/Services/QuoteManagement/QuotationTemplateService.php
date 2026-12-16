<?php

namespace App\Services\QuoteManagement;

use App\Models\User;
use App\Rules\QuoteManagementRule;
use App\Services\LookupService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Excel template for a supplier's quotation: we fill the lines, the supplier fills the prices and uploads it back.
 * The upload only fills the reply form; the supplier still submits it, so the usual validation applies.
 */
class QuotationTemplateService
{
    public const MIME_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** Column A holds the quotation_items.id (hidden); A1 holds the quotation id so another RFQ's file is rejected. */
    private const LEGACY_COLUMNS = [
        'B' => 'no', 'C' => 'item_name', 'D' => 'requirement', 'E' => 'unit', 'F' => 'request_quantity',
        'G' => 'moq', 'H' => 'unit_price_before_tax', 'I' => 'vat_rate', 'J' => 'lead_time_days', 'K' => 'origin',
        'L' => 'manufacturer', 'M' => 'specification', 'N' => 'remark', 'O' => 'no_quote_reason',
    ];

    private const VAT_NAME_COLUMNS = [
        'B' => 'no', 'C' => 'item_name', 'D' => 'requirement', 'E' => 'unit', 'F' => 'request_quantity',
        'G' => 'moq', 'H' => 'unit_price_before_tax', 'I' => 'tax_name', 'J' => 'vat_rate', 'K' => 'lead_time_days',
        'L' => 'origin', 'M' => 'manufacturer', 'N' => 'specification', 'O' => 'remark', 'P' => 'no_quote_reason',
    ];

    private const RESPONSE_COLUMNS = [
        'B' => 'no', 'C' => 'item_name', 'D' => 'requirement', 'E' => 'unit', 'F' => 'request_quantity',
        'G' => 'response_type', 'H' => 'moq', 'I' => 'unit_price_before_tax', 'J' => 'tax_name', 'K' => 'vat_rate',
        'L' => 'lead_time_days', 'M' => 'origin', 'N' => 'manufacturer', 'O' => 'specification', 'P' => 'remark',
        'Q' => 'no_quote_reason',
    ];

    private const FULL_RESPONSE_COLUMNS = [
        'B' => 'no', 'C' => 'item_name', 'D' => 'requirement', 'E' => 'unit', 'F' => 'request_quantity',
        'G' => 'request_remark', 'H' => 'response_type', 'I' => 'moq', 'J' => 'unit_price_before_tax',
        'K' => 'subtotal', 'L' => 'subtotal_vnd', 'M' => 'tax_name', 'N' => 'vat_rate', 'O' => 'tax_amount',
        'P' => 'tax_amount_vnd', 'Q' => 'lead_time_days', 'R' => 'origin', 'S' => 'manufacturer',
        'T' => 'specification', 'U' => 'remark', 'V' => 'status', 'W' => 'no_quote_reason',
        'X' => 'return_reason', 'Y' => 'total_after_tax', 'Z' => 'total_after_tax_vnd',
        'AA' => 'currency', 'AB' => 'exchange_rate',
    ];

    private const FULL_DECLINE_COLUMNS = [
        'B' => 'no', 'C' => 'item_name', 'D' => 'requirement', 'E' => 'unit', 'F' => 'request_quantity',
        'G' => 'request_remark', 'H' => 'decline', 'I' => 'no_quote_reason', 'J' => 'moq',
        'K' => 'unit_price_before_tax', 'L' => 'subtotal', 'M' => 'subtotal_vnd', 'N' => 'tax_name',
        'O' => 'vat_rate', 'P' => 'tax_amount', 'Q' => 'tax_amount_vnd', 'R' => 'lead_time_days',
        'S' => 'origin', 'T' => 'manufacturer', 'U' => 'specification', 'V' => 'remark', 'W' => 'status',
        'X' => 'return_reason', 'Y' => 'total_after_tax', 'Z' => 'total_after_tax_vnd',
        'AA' => 'currency', 'AB' => 'exchange_rate',
    ];

    private const DOMESTIC_COLUMNS = [
        'B' => 'item_name', 'C' => 'requirement', 'D' => 'unit', 'E' => 'request_quantity', 'F' => 'request_remark',
        'G' => 'decline', 'H' => 'no_quote_reason', 'I' => 'moq', 'J' => 'unit_price_before_tax', 'K' => 'subtotal',
        'L' => 'tax_name', 'M' => 'vat_rate', 'N' => 'tax_amount', 'O' => 'specification', 'P' => 'manufacturer',
        'Q' => 'origin', 'R' => 'lead_time_days', 'S' => 'remark',
    ];

    private const FOREIGN_COLUMNS = [
        'B' => 'item_name', 'C' => 'requirement', 'D' => 'unit', 'E' => 'request_quantity', 'F' => 'request_remark',
        'G' => 'decline', 'H' => 'no_quote_reason', 'I' => 'moq', 'J' => 'unit_price_before_tax', 'K' => 'subtotal',
        'L' => 'subtotal_vnd', 'M' => 'tax_name', 'N' => 'vat_rate', 'O' => 'tax_amount', 'P' => 'tax_amount_vnd',
        'Q' => 'specification', 'R' => 'manufacturer', 'S' => 'origin', 'T' => 'lead_time_days', 'U' => 'remark',
    ];

    private const MAX_ROWS = 2000;

    /** Rows above hold the branded header; files issued before it have the table header on row 1. */
    private const HEADER_ROW = 10;

    private const FIRST_ROW = self::HEADER_ROW + 1;

    private const NAVY = '1F3864';

    private const GOLD = 'C8A22C';

    public function __construct(
        private readonly QuotationService $quotationService,
        private readonly QuotationRequestService $requestService,
        private readonly LookupService $lookupService,
    ) {}

    public function downloadForSupplier(int $quotationId, int $customerId): StreamedResponse
    {
        $name = $this->filename($quotationId);
        $book = $this->buildForSupplier($quotationId, $customerId, app()->getLocale());

        return response()->streamDownload(function () use ($book): void {
            try {
                IOFactory::createWriter($book, 'Xlsx')->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $name, ['Content-Type' => self::MIME_TYPE]);
    }

    /** @return array{name: string, data: string} */
    public function attachmentForSupplier(int $quotationId, int $customerId, string $locale): array
    {
        $name = $this->filename($quotationId);
        $book = $this->buildForSupplier($quotationId, $customerId, $locale);
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            $book->disconnectWorksheets();
            throw new RuntimeException('Could not open a stream for the quotation template.');
        }

        try {
            IOFactory::createWriter($book, 'Xlsx')->save($stream);
            rewind($stream);
            $data = stream_get_contents($stream);
            if ($data === false) {
                throw new RuntimeException('Could not read the quotation template.');
            }

            return ['name' => $name, 'data' => $data];
        } finally {
            fclose($stream);
            $book->disconnectWorksheets();
        }
    }

    private function buildForSupplier(int $quotationId, int $customerId, string $locale): Spreadsheet
    {
        $quotation = $this->quotationRows($quotationId, $customerId);
        $items = array_values(array_filter(
            $quotation['items'],
            static fn (array $item): bool => (bool) ($item['can_respond'] ?? false)
        ));

        return $this->build($quotationId, $items, $locale, $quotation['currency'], $this->headerInfo($quotationId, $customerId));
    }

    /** @return array<string, string> */
    private function headerInfo(int $quotationId, int $customerId): array
    {
        $row = $this->quotationService->findForSupplier($quotationId, $customerId) ?? [];
        $date = static fn (mixed $value): string => ($time = strtotime((string) $value)) ? date('d/m/Y', $time) : '';
        try {
            $name = (string) DB::connection('bravo')->table(DB::raw('B20Customer WITH (NOLOCK)'))->where('Id', $customerId)->value('Name');
        } catch (Throwable) {
            // The supplier name only decorates the header; never fail the file for it.
            $name = '';
        }
        $code = trim((string) ($row['company_code'] ?? ''));

        return [
            'request_code' => (string) ($row['quotation_request_code'] ?? ''),
            'quotation_code' => (string) ($row['quotation_code'] ?? ''),
            // Bravo names often already start with the tax code.
            'supplier' => $code === '' || str_contains($name, $code) ? trim($name) : trim($name.' ('.$code.')'),
            'deadline' => $date($row['expired_date'] ?? null),
            'person_in_charge' => (string) ($row['person_in_charge_username'] ?? ''),
        ];
    }

    public function downloadForInternal(User $user, int $quotationId): StreamedResponse
    {
        $this->requestService->assertCanAccessQuotationId($user, $quotationId);

        return $this->downloadForSupplier($quotationId, $this->customerIdOf($quotationId));
    }

    /**
     * @return array{items: list<array<string, mixed>>, errors: list<string>}
     */
    public function read(UploadedFile $file, int $quotationId, int $customerId): array
    {
        $respondable = [];
        foreach ($this->quotationRows($quotationId, $customerId)['items'] as $item) {
            if ($item['can_respond'] ?? false) {
                $respondable[(int) $item['id']] = true;
            }
        }

        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $book = $reader->load((string) $file->getRealPath());
        } catch (Throwable) {
            abort(422, __('api.quote_template.unreadable'));
        }
        $sheet = $book->getSheet(0);
        abort_unless(trim((string) $sheet->getCell('A1')->getValue()) === 'ID:'.$quotationId, 422, __('api.quote_template.wrong_file'));
        // An inserted or deleted column would shift prices into the wrong field, so headers must match exactly.
        $previousDomestic = self::DOMESTIC_COLUMNS + ['T' => 'status', 'U' => 'return_reason'];
        $previousForeign = self::FOREIGN_COLUMNS + ['V' => 'status', 'W' => 'return_reason'];
        $layoutOf = static fn (array $headers): ?array => match (true) {
            self::webHeadersMatch($headers, self::DOMESTIC_COLUMNS, 'T') => self::DOMESTIC_COLUMNS,
            self::webHeadersMatch($headers, self::FOREIGN_COLUMNS, 'V') => self::FOREIGN_COLUMNS,
            self::headersMatch($headers, $previousDomestic, 'V') => $previousDomestic,
            self::headersMatch($headers, $previousForeign, 'X') => $previousForeign,
            self::headersMatch($headers, self::FULL_DECLINE_COLUMNS, 'AC') => self::FULL_DECLINE_COLUMNS,
            self::headersMatch($headers, self::FULL_RESPONSE_COLUMNS, 'AC') => self::FULL_RESPONSE_COLUMNS,
            self::headersMatch($headers, self::RESPONSE_COLUMNS, 'R') => self::RESPONSE_COLUMNS,
            self::headersMatch($headers, self::VAT_NAME_COLUMNS, 'Q') => self::VAT_NAME_COLUMNS,
            self::headersMatch($headers, self::LEGACY_COLUMNS, 'P', 'Q') => self::LEGACY_COLUMNS,
            default => null,
        };
        $columns = null;
        foreach ([self::HEADER_ROW, 1] as $headerRow) {
            $headers = $sheet->rangeToArray('B'.$headerRow.':AC'.$headerRow, null, false, false, true)[$headerRow];
            $columns = $layoutOf(array_map(static fn ($v): string => trim((string) $v), $headers));
            if ($columns !== null) {
                break;
            }
        }
        abort_if($columns === null, 422, __('api.quote_template.wrong_columns'));
        $firstRow = $headerRow + 1;
        $lastRow = min($sheet->getHighestDataRow(), self::MAX_ROWS + $headerRow);
        $rows = $lastRow < $firstRow ? [] : $sheet->rangeToArray('A'.$firstRow.':'.array_key_last($columns).$lastRow, null, true, false, true);
        $book->disconnectWorksheets();

        $taxes = $columns === self::LEGACY_COLUMNS ? null : $this->taxesByCode(app()->getLocale());
        $result = self::parseRows($rows, $respondable, $taxes, $columns);

        return [
            'items' => $result['items'],
            'errors' => array_map(
                static fn (array $error): string => __('api.quote_template.row_error', [
                    'row' => $error['row'],
                    'message' => __('api.quote_template.error_'.$error['code']),
                ]),
                $result['errors']
            ),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows  Excel row number => column letter => value
     * @param  array<int, true>  $respondable  quotation_items.id the supplier may answer
     * @param  array<string, array{code: string, name: string, rate: float}>|null  $taxes  Null for legacy workbooks
     * @param  array<string, string>  $layout  Column letter => field
     * @return array{items: list<array<string, mixed>>, errors: list<array{row: int, code: string}>}
     */
    public static function parseRows(array $rows, array $respondable, ?array $taxes = null, array $layout = self::LEGACY_COLUMNS): array
    {
        $items = [];
        $errors = [];
        $seen = [];
        $columns = array_flip($layout);
        $hasResponseType = isset($columns['response_type']);
        $hasDecline = isset($columns['decline']);
        $inputs = ['moq', 'unit_price_before_tax', 'lead_time_days', 'origin', 'manufacturer', 'specification', 'remark', 'no_quote_reason'];
        $inputs[] = $taxes === null ? 'vat_rate' : 'tax_name';
        $responseTypes = [];
        if ($hasResponseType || $hasDecline) {
            $inputs[] = $hasDecline ? 'decline' : 'response_type';
            $responseTypes = array_flip(self::responseLabels('vi')) + array_flip(self::responseLabels('en'));
        }

        foreach ($rows as $rowNumber => $row) {
            $value = static fn (string $field): mixed => $row[$columns[$field]] ?? null;
            $text = static fn (string $field): string => trim((string) $value($field));
            if (implode('', array_map($text, $inputs)) === '') {
                continue;
            }
            $fail = static function (string $code) use (&$errors, $rowNumber): void {
                $errors[] = ['row' => (int) $rowNumber, 'code' => $code];
            };

            $id = (int) ($row['A'] ?? 0);
            if (! isset($respondable[$id]) || isset($seen[$id])) {
                $fail('unknown_row');

                continue;
            }
            $seen[$id] = true;

            $reason = $text('no_quote_reason');
            $price = self::number($value('unit_price_before_tax'));
            $moq = self::number($value('moq'));
            $decline = $hasDecline ? $text('decline') : '';
            $responseType = match (true) {
                $hasDecline && $decline === '' => 'quote',
                $hasDecline => $responseTypes[$decline] ?? null,
                $hasResponseType => $responseTypes[$text('response_type')] ?? null,
                default => $reason === '' ? 'quote' : 'no_quote',
            };

            if ($hasDecline && (($decline !== '' && $responseType !== 'no_quote') || ($decline === '' && $reason !== ''))) {
                $fail('decline');

                continue;
            }

            if ($responseType === null) {
                $fail('response_type');

                continue;
            }

            if ($responseType === 'no_quote') {
                if ($reason === '') {
                    $fail('no_quote_reason');
                } elseif (($hasResponseType || $hasDecline) && ($price !== null || $moq !== null)) {
                    $fail('no_quote_amounts');
                } elseif ($price !== null) {
                    $fail('both');
                } elseif (mb_strlen($reason) > 2000) {
                    $fail('too_long');
                } else {
                    $items[] = ['row' => (int) $rowNumber, 'id' => $id, 'response_type' => 'no_quote', 'no_quote_reason' => $reason];
                }

                continue;
            }

            $tax = null;
            $taxLabel = '';
            if ($taxes === null) {
                $vat = self::number($value('vat_rate'));
            } else {
                $taxLabel = $text('tax_name');
                if (preg_match('/^(?:.* )?\[(.+)\]$/uD', $taxLabel, $matches) === 1) {
                    $tax = $taxes[$matches[1]] ?? null;
                }
                // VAT (%) is calculated for display in Excel. The tax code governs the imported rate.
                $vat = $tax['rate'] ?? null;
            }
            $lead = self::number($value('lead_time_days'));
            $origin = $text('origin');
            // New templates display a country name alongside the code. Older files contain the code alone.
            if (preg_match('/^([A-Z]{2}) - .+$/iu', $origin, $matches) === 1) {
                $origin = $matches[1];
            }
            $origin = strtoupper($origin);
            $code = match (true) {
                $reason !== '' => 'quote_with_reason',
                ! is_float($price) || $price <= 0 => 'price',
                ! is_float($moq) || $moq <= 0 => 'moq',
                $taxLabel !== '' && $tax === null => 'tax_name',
                $vat === false || (is_float($vat) && ($vat < 0 || $vat > 100)) => 'vat',
                $lead === false || (is_float($lead) && ($lead < 0 || floor($lead) !== $lead)) => 'lead_time',
                $origin !== '' && preg_match('/^[A-Z]{2}$/', $origin) !== 1 => 'origin',
                mb_strlen($text('manufacturer')) > 500 || mb_strlen($text('specification')) > 4000 || mb_strlen($text('remark')) > 2000 => 'too_long',
                default => null,
            };
            if ($code !== null) {
                $fail($code);

                continue;
            }

            $items[] = [
                'row' => (int) $rowNumber,
                'id' => $id,
                'response_type' => 'quote',
                'moq' => $moq,
                'unit_price_before_tax' => $price,
                'vat_rate' => $vat,
                ...($tax === null ? [] : ['tax_code' => $tax['code'], 'tax_name' => $tax['name']]),
                'lead_time_days' => $lead === null ? null : (int) $lead,
                'origin' => $origin !== '' ? $origin : null,
                'manufacturer' => $text('manufacturer') ?: null,
                'specification' => $text('specification') ?: null,
                'remark' => $text('remark') ?: null,
            ];
        }

        return ['items' => $items, 'errors' => $errors];
    }

    /**
     * The file may have been downloaded in the other language, so either language's headers are accepted.
     *
     * @param  array<string, string>  $headers  column letter => header text
     * @param  array<string, string>  $columns  column letter => translation key suffix
     */
    private static function headersMatch(array $headers, array $columns, string ...$unusedColumns): bool
    {
        foreach ($unusedColumns as $column) {
            if (($headers[$column] ?? '') !== '') {
                return false;
            }
        }

        foreach (['vi', 'en'] as $locale) {
            $expected = array_map(static fn (string $key): string => __('api.quote_template.col_'.$key, [], $locale), $columns);
            if (array_intersect_key($headers, $expected) === $expected) {
                return true;
            }
        }

        return false;
    }

    /**
     * The three amount headers include the original quote currency, just as they do on the reply grid.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, string>  $layout
     */
    private static function webHeadersMatch(array $headers, array $layout, string $nextColumn): bool
    {
        if (($headers[$nextColumn] ?? '') !== '') {
            return false;
        }

        foreach (['vi', 'en'] as $locale) {
            $unitPrice = preg_quote(self::webHeader('unit_price_before_tax', 'CURRENCYCODE', $locale), '/');
            $pattern = str_replace('CURRENCYCODE', '(.+)', $unitPrice);
            if (preg_match('/^'.$pattern.'$/D', $headers['J'] ?? '', $matches) !== 1) {
                continue;
            }

            $currency = $matches[1];
            if (($currency === 'VND') !== ($layout === self::DOMESTIC_COLUMNS)) {
                continue;
            }
            $expected = array_map(static fn (string $field): string => self::webHeader($field, $currency, $locale), $layout);
            if (array_intersect_key($headers, $expected) === $expected) {
                return true;
            }
        }

        return false;
    }

    private static function webHeader(string $field, string $currency, string $locale): string
    {
        return __('api.quote_template.web_columns.'.$field, ['currency' => $currency], $locale);
    }

    /**
     * Blank → null, not a number → false. Text cells accept "1.200.000", "1,200,000" and "1,5".
     */
    private static function number(mixed $value): float|null|false
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $text = str_replace([' ', "\u{00A0}"], '', trim((string) $value));
        if ($text === '') {
            return null;
        }
        $text = match (true) {
            preg_match('/^\d{1,3}([.,]\d{3})+$/', $text) === 1 && ! preg_match('/[.].*[,]|[,].*[.]/', $text) => str_replace(['.', ','], '', $text),
            preg_match('/^\d{1,3}(\.\d{3})+,\d+$/', $text) === 1 => str_replace(['.', ','], ['', '.'], $text),
            preg_match('/^\d{1,3}(,\d{3})+\.\d+$/', $text) === 1 => str_replace(',', '', $text),
            default => str_replace(',', '.', $text),
        };

        return is_numeric($text) ? (float) $text : false;
    }

    /** @return array{items: list<array<string, mixed>>, currency: array{code: string, exchange_rate: ?float}} */
    private function quotationRows(int $quotationId, int $customerId): array
    {
        $items = [];
        for ($page = 1; ; $page++) {
            $result = $this->quotationService->listQuotationItemsForReply($quotationId, $customerId, ['page' => $page, 'per_page' => 200]);
            array_push($items, ...$result['items']);
            if ($result['items'] === [] || count($items) >= $result['total'] || count($items) >= self::MAX_ROWS) {
                return ['items' => $items, 'currency' => $result['currency']];
            }
        }
    }

    private function customerIdOf(int $quotationId): int
    {
        $bizDocId = trim((string) DB::connection('procurement')->table('quotations')->where('id', $quotationId)->value('biz_doc_id_qr'));
        abort_if($bizDocId === '', 404, __('api.exceptions.model_not_found'));

        return (int) DB::connection('bravo')->table(DB::raw('B30BizDoc WITH (NOLOCK)'))
            ->where('BizDocId', $bizDocId)
            ->value('CustomerId');
    }

    /** @return array<string, array{code: string, name: string, rate: float}> */
    private function taxesByCode(string $locale): array
    {
        $taxes = [];
        foreach ($this->lookupService->taxes($locale) as $tax) {
            if ($tax['code'] === '') {
                continue;
            }
            // Bravo rates may be fractions. The quotation form uses percentage points.
            $rate = $tax['rate'];
            $tax['rate'] = QuoteManagementRule::clampVatRate($rate <= 1 ? $rate * 100 : $rate);
            $taxes[$tax['code']] = $tax;
        }

        return $taxes;
    }

    /** @return array{quote: string, no_quote: string} */
    private static function responseLabels(string $locale): array
    {
        return [
            'quote' => __('api.quote_template.response_quote', [], $locale),
            'no_quote' => __('api.quote_template.response_no_quote', [], $locale),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array{code: string, exchange_rate: ?float}  $currency
     * @param  array<string, string>  $info
     */
    private function build(int $quotationId, array $items, string $locale, array $currency, array $info): Spreadsheet
    {
        $taxLabels = [];
        $taxRates = [];
        foreach ($this->taxesByCode($locale) as $tax) {
            $label = $tax['name'] !== '' ? $tax['name'].' ['.$tax['code'].']' : '['.$tax['code'].']';
            $taxLabels[$tax['code']] = $label;
            $taxRates[] = $tax['rate'];
        }

        $origins = [];
        foreach ($this->lookupService->origins($locale) as $origin) {
            $origins[$origin['code']] = $origin['code'].' - '.$origin['name'];
        }

        $declineLabel = self::responseLabels($locale)['no_quote'];
        $book = new Spreadsheet;
        $book->getDefaultStyle()->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $book->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $book->getProperties()->setCreator('Bateco Group')->setCompany('Bateco Group')
            ->setTitle(__('api.quote_template.title', [], $locale).' '.($info['request_code'] ?? ''));
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(__('api.quote_template.sheet', [], $locale), 0, 31));
        $sheet->setCellValue('A1', 'ID:'.$quotationId);
        $foreign = $currency['code'] !== 'VND';
        $layout = $foreign ? self::FOREIGN_COLUMNS : self::DOMESTIC_COLUMNS;
        $columns = array_flip($layout);
        foreach ($layout as $column => $field) {
            $sheet->setCellValue($column.self::HEADER_ROW, self::webHeader($field, $currency['code'], $locale));
        }

        $row = self::FIRST_ROW;
        foreach ($items as $item) {
            $reason = trim((string) ($item['no_quote_reason'] ?? ''));
            $sheet->setCellValue('A'.$row, (int) $item['id']);
            $values = [
                'item_name' => $item['item_name'] ?? null,
                'requirement' => $item['request_pakd_specifications'] ?? null,
                'unit' => $item['unit'] ?? null,
                'request_quantity' => $item['request_quantity'] ?? null,
                'request_remark' => $item['request_pakd_remark'] ?? null,
                'decline' => $reason !== '' ? $declineLabel : null,
                'no_quote_reason' => $reason,
                'moq' => $item['moq'] ?? null,
                'unit_price_before_tax' => $item['unit_price_before_tax'] ?? null,
                'tax_name' => $taxLabels[$item['tax_code'] ?? ''] ?? null,
                'specification' => $item['specification'] ?? null,
                'manufacturer' => $item['manufacturer'] ?? null,
                'origin' => $origins[$item['origin'] ?? ''] ?? $item['origin'] ?? null,
                'lead_time_days' => $item['lead_time_days'] ?? null,
                'remark' => $item['remark'] ?? null,
            ];
            foreach ($values as $field => $value) {
                if ($value !== null && $value !== '') {
                    $numeric = in_array($field, ['request_quantity', 'moq', 'unit_price_before_tax', 'lead_time_days'], true) && is_numeric($value);
                    $sheet->setCellValueExplicit($columns[$field].$row, $value, $numeric ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                }
            }
            $row++;
        }
        $first = self::FIRST_ROW;
        $last = max($first, $row - 1);
        $lastColumn = array_key_last($layout);

        $widths = [
            'item_name' => 40, 'requirement' => 50, 'unit' => 10, 'request_quantity' => 12, 'request_remark' => 30,
            'decline' => 24, 'no_quote_reason' => 33, 'moq' => 14, 'unit_price_before_tax' => 18, 'subtotal' => 18,
            'subtotal_vnd' => 18, 'tax_name' => 44, 'vat_rate' => 14, 'tax_amount' => 18, 'tax_amount_vnd' => 18,
            'specification' => 30, 'manufacturer' => 20, 'origin' => 30, 'lead_time_days' => 14, 'remark' => 30,
        ];
        foreach ($layout as $column => $field) {
            $sheet->getColumnDimension($column)->setWidth($widths[$field]);
        }
        $this->writeBanner($sheet, $lastColumn, $locale, $currency['code'], $info);
        $headerRow = self::HEADER_ROW;
        $header = $sheet->getStyle('B'.$headerRow.':'.$lastColumn.$headerRow);
        $header->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $header->getAlignment()->setWrapText(true)->setVertical('center')->setHorizontal('center');
        $header->getFill()->setFillType('solid')->getStartColor()->setRGB(self::NAVY);
        $sheet->getRowDimension($headerRow)->setRowHeight(36);
        $table = $sheet->getStyle('B'.$headerRow.':'.$lastColumn.$last);
        $table->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('BFC7D5');
        $sheet->getStyle('B'.$first.':'.$lastColumn.$last)->getAlignment()->setVertical('top');
        $editableFields = ['decline', 'no_quote_reason', 'moq', 'unit_price_before_tax', 'tax_name', 'specification', 'manufacturer', 'origin', 'lead_time_days', 'remark'];
        foreach ($editableFields as $field) {
            $column = $columns[$field];
            // Gold headers and cream cells mark what the supplier fills in.
            $sheet->getStyle($column.$headerRow)->getFill()->getStartColor()->setRGB(self::GOLD);
            $sheet->getStyle($column.$headerRow)->getFont()->getColor()->setRGB(self::NAVY);
            $cells = $sheet->getStyle($column.$first.':'.$column.$last);
            $cells->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF8E1');
            $cells->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        }
        $sheet->getProtection()
            ->setSheet(true)
            ->setSelectLockedCells(false)
            ->setSelectUnlockedCells(false)
            ->setFormatColumns(true);
        $sheet->getStyle('B'.$first.':C'.$last)->getAlignment()->setWrapText(true)->setVertical('top');
        foreach (['unit_price_before_tax', 'subtotal', 'tax_amount', 'subtotal_vnd', 'tax_amount_vnd'] as $field) {
            if (isset($columns[$field])) {
                $code = str_ends_with($field, '_vnd') ? 'VND' : $currency['code'];
                $format = preg_match('/^[A-Z]{3}$/D', $code) === 1 ? '#,##0.## "'.$code.'"' : '#,##0.##';
                $column = $columns[$field];
                $sheet->getStyle($column.$first.':'.$column.$last)->getNumberFormat()->setFormatCode($format);
            }
        }
        $sheet->freezePane('C'.$first);
        $sheet->setShowGridlines(false);
        $sheet->getPageSetup()->setOrientation('landscape')->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
        $sheet->getPageMargins()->setLeft(0.3)->setRight(0.3)->setTop(0.4)->setBottom(0.5);
        $sheet->getHeaderFooter()->setOddFooter('&L&8Bateco Group&R&8&P / &N');

        // Keep list ranges on the same worksheet for compatibility with spreadsheet clients.
        foreach (['A', 'AD', 'AE', 'AF', 'AG', 'AH'] as $column) {
            $sheet->getColumnDimension($column)->setVisible(false);
        }
        $this->addDropdown($sheet, 'G'.$first.':G'.$last, 'AG', [$declineLabel], __('api.quote_template.error_decline', [], $locale));
        $this->addDropdown($sheet, $columns['tax_name'].$first.':'.$columns['tax_name'].$last, 'AD', array_values($taxLabels), __('api.quote_template.select_vat', [], $locale));
        $this->addDropdown($sheet, $columns['origin'].$first.':'.$columns['origin'].$last, 'AF', array_values($origins), __('api.quote_template.select_origin', [], $locale));

        foreach (['I'.$first.':'.$columns['remark'].$last => '$G'.$first.'=$AG$1', 'H'.$first.':H'.$last => '$G'.$first.'<>$AG$1'] as $range => $formula) {
            $condition = (new Conditional)
                ->setConditionType(Conditional::CONDITION_EXPRESSION)
                ->addCondition($formula);
            $condition->getStyle()->getFill()->setFillType('solid')->getStartColor()->setRGB('E7E6E6');
            $sheet->getStyle($range)->setConditionalStyles([$condition]);
        }

        if ($taxRates !== []) {
            $sheet->fromArray(array_chunk($taxRates, 1), null, 'AE1', true);
        }
        if ($foreign && $currency['exchange_rate'] !== null) {
            $sheet->setCellValue('AH1', $currency['exchange_rate']);
        }
        for ($line = $first; $line < $row; $line++) {
            $this->writeAmounts($sheet, $columns, $line, count($taxRates));
        }

        return $book;
    }

    /**
     * Rows 1..HEADER_ROW-1: logo, title, the request's details and how to fill the file.
     *
     * @param  array<string, string>  $info
     */
    private function writeBanner(Worksheet $sheet, string $lastColumn, string $locale, string $currency, array $info): void
    {
        $logo = public_path('images/email/d-logo.png');
        if (is_file($logo)) {
            $drawing = new Drawing;
            $drawing->setName('Bateco Group')->setPath($logo)->setHeight(46)->setCoordinates('B1')->setOffsetX(4)->setOffsetY(6);
            $drawing->setWorksheet($sheet);
        }
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->getRowDimension(2)->setRowHeight(20);
        $sheet->mergeCells('C1:'.$lastColumn.'1')->setCellValue('C1', __('api.quote_template.title', [], $locale));
        $sheet->getStyle('C1')->getFont()->setBold(true)->setSize(18)->getColor()->setRGB(self::NAVY);
        $sheet->mergeCells('C2:'.$lastColumn.'2')->setCellValue('C2', __('api.quote_template.subtitle', [], $locale));
        $sheet->getStyle('C2')->getFont()->setSize(10)->getColor()->setRGB('6B7280');
        $sheet->getStyle('C1:C2')->getAlignment()->setHorizontal('right')->setVertical('center');
        $sheet->getRowDimension(3)->setRowHeight(8);
        $sheet->getStyle('B3:'.$lastColumn.'3')->getBorders()->getBottom()->setBorderStyle('medium')->getColor()->setRGB(self::GOLD);

        $pairs = [
            5 => ['request_code', $info['request_code'] ?? '', 'quotation_code', $info['quotation_code'] ?? ''],
            6 => ['supplier', $info['supplier'] ?? '', 'deadline', $info['deadline'] ?? ''],
            7 => ['person_in_charge', $info['person_in_charge'] ?? '', 'currency', $currency],
        ];
        foreach ($pairs as $line => [$leftLabel, $leftValue, $rightLabel, $rightValue]) {
            $sheet->setCellValue('B'.$line, __('api.quote_template.info_'.$leftLabel, [], $locale));
            $sheet->setCellValueExplicit('C'.$line, $leftValue, DataType::TYPE_STRING);
            $sheet->mergeCells('C'.$line.':E'.$line);
            $sheet->setCellValue('F'.$line, __('api.quote_template.info_'.$rightLabel, [], $locale));
            $sheet->setCellValueExplicit('G'.$line, $rightValue, DataType::TYPE_STRING);
            $sheet->mergeCells('G'.$line.':H'.$line);
            $sheet->getRowDimension($line)->setRowHeight(20);
        }
        $labels = [$sheet->getStyle('B5:B7'), $sheet->getStyle('F5:F7')];
        foreach ($labels as $style) {
            $style->getFont()->setBold(true)->getColor()->setRGB(self::NAVY);
            $style->getFill()->setFillType('solid')->getStartColor()->setRGB('EEF2F8');
        }
        $block = $sheet->getStyle('B5:H7');
        $block->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('BFC7D5');
        $block->getAlignment()->setVertical('center')->setWrapText(true);
        $sheet->getStyle('C5:C7')->getFont()->setBold(true);
        $sheet->getStyle('G5:G7')->getFont()->setBold(true);

        $sheet->mergeCells('B8:'.$lastColumn.'8')->setCellValue('B8', __('api.quote_template.instruction', [], $locale));
        $sheet->getRowDimension(8)->setRowHeight(32);
        $note = $sheet->getStyle('B8');
        $note->getFont()->setItalic(true)->setSize(9)->getColor()->setRGB('7A5B00');
        $note->getAlignment()->setWrapText(true)->setVertical('center');
        $sheet->getStyle('B8:'.$lastColumn.'8')->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF8E1');
    }

    /** @param array<string, string> $columns */
    private function writeAmounts(Worksheet $sheet, array $columns, int $row, int $taxCount): void
    {
        $vat = $columns['vat_rate'].$row;
        if ($taxCount > 0) {
            $taxLookup = '$AD$1:$AE$'.$taxCount;
            $taxCell = $columns['tax_name'].$row;
            $label = sprintf('SUBSTITUTE(SUBSTITUTE(SUBSTITUTE(%s,"~","~~"),"*","~*"),"?","~?")', $taxCell);
            $sheet->setCellValue($vat, sprintf('=IF(OR(LEN(G%d)>0,%s=""),"",IFERROR(VLOOKUP(%s,%s,2,FALSE),""))', $row, $taxCell, $label, $taxLookup));
        }
        $subtotal = $columns['subtotal'].$row;
        $taxAmount = $columns['tax_amount'].$row;
        $sheet->setCellValue($subtotal, sprintf('=IF(AND(LEN(G%1$d)=0,COUNT(I%1$d:J%1$d)=2,I%1$d>0,J%1$d>0),I%1$d*J%1$d,"")', $row));
        $sheet->setCellValue($taxAmount, sprintf('=IF(ISNUMBER(%1$s),%1$s*N(%2$s)/100,"")', $subtotal, $vat));
        if (isset($columns['subtotal_vnd'])) {
            foreach (['subtotal_vnd' => $subtotal, 'tax_amount_vnd' => $taxAmount] as $target => $source) {
                $sheet->setCellValue($columns[$target].$row, sprintf('=IF(AND(ISNUMBER(%1$s),$AH$1>0),%1$s*$AH$1,"")', $source));
            }
        }
    }

    /** @param list<string> $values */
    private function addDropdown(Worksheet $sheet, string $cells, string $column, array $values, string $error): void
    {
        if ($values === []) {
            return;
        }

        $sheet->fromArray(array_chunk($values, 1), null, $column.'1', true);
        $validation = (new DataValidation)
            ->setType(DataValidation::TYPE_LIST)
            ->setFormula1('$'.$column.'$1:$'.$column.'$'.count($values))
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setShowErrorMessage(true)
            ->setError($error);
        $sheet->setDataValidation($cells, $validation);
    }

    private function filename(int $quotationId): string
    {
        $code = DB::connection('procurement')->table('quotations as q')
            ->join('quotation_requests as qr', 'qr.id', '=', 'q.quotation_request_id')
            ->where('q.id', $quotationId)
            ->value('qr.code');
        $name = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $code) ?: (string) $quotationId;

        return 'Bao_gia_'.$name.'.xlsx';
    }
}
