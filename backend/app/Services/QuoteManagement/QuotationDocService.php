<?php

namespace App\Services\QuoteManagement;

use App\Models\QuotationStatus;
use App\Repositories\QuoteManagement\QuotationDocRepository;
use App\Repositories\QuoteManagement\QuotationRepository;
use App\Repositories\RequestInquiryRepository;
use App\Services\PrDocumentService;
use Illuminate\Support\Facades\DB;

class QuotationDocService
{
    public function __construct(
        private readonly QuotationDocRepository $quotationDocRepository,
        private readonly RequestInquiryRepository $requestInquiryRepository,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listAllQuotations(
        int $page = 1,
        int $perPage = 50,
        array $filters = [],
        ?string $search = null,
        ?string $sort = null,
        string $order = 'desc',
        string $userLanguage = 'vi',
    ): array {
        $result = $this->quotationDocRepository->listAll(
            page: $page,
            perPage: $perPage,
            sort: $sort,
            order: $order,
            search: $search,
            filters: $filters,
            userLanguage: $userLanguage,
        );

        $result['items'] = $this->enrichListItems($result['items']);

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function enrichListItems(array $items): array
    {
        $employeeIds = [];
        $bizDocIds = [];
        foreach ($items as $item) {
            $employeeId = trim((string) ($item['employee_id'] ?? ''));
            if ($employeeId !== '') {
                $employeeIds[] = $employeeId;
            }
            $bizDocId = trim((string) ($item['biz_doc_id_qr'] ?? ''));
            if ($bizDocId !== '') {
                $bizDocIds[] = $bizDocId;
            }
        }

        $lookup = $employeeIds === []
            ? []
            : $this->requestInquiryRepository->usernameAndNameByEmployeeIds(
                array_values(array_unique($employeeIds))
            );

        $quotationByBizDocId = $this->mapQuotationsByBizDocIds(array_values(array_unique($bizDocIds)));

        foreach ($items as &$item) {
            $employeeId = trim((string) ($item['employee_id'] ?? ''));
            if ($employeeId === '') {
                $item['employee_name'] = null;
                $item['employee_plain_name'] = null;
            } else {
                $item['employee_name'] = PrDocumentService::formatEmployeeDisplayLabels([$employeeId], $lookup);
                $plainName = trim((string) (($lookup[$employeeId]['name'] ?? null) ?? ''));
                $item['employee_plain_name'] = $plainName !== '' ? $plainName : null;
            }
            unset($item['employee_id']);

            // Giữ status từ Bravo (B00DocStatus); chỉ gắn id/expired_date local để thao tác.
            $bizDocId = trim((string) ($item['biz_doc_id_qr'] ?? ''));
            $quotation = $bizDocId !== '' ? ($quotationByBizDocId[$bizDocId] ?? null) : null;
            if ($quotation !== null) {
                $item['id'] = (int) $quotation['id'];
                $item['quotation_request_code'] = $quotation['quotation_request_code'];
                $item['payment_terms_note'] = $quotation['payment_terms_note'];
                $item['description'] = QuotationRepository::descriptionWithoutPaymentNote((string) ($item['description'] ?? ''), $quotation['payment_terms_note']);
                if ($quotation['expired_date'] !== null) {
                    $item['expired_date'] = $quotation['expired_date'];
                }
            }

            $description = trim((string) ($item['description'] ?? ''));
            $statusSlug = QuotationStatus::slugForBravoDocStatus(
                isset($item['doc_status']) ? (int) $item['doc_status'] : null
            );
            $item['cancel_reason'] = $statusSlug === QuotationStatus::SLUG_CANCELLED && $description !== ''
                ? $description
                : null;
        }
        unset($item);

        return $items;
    }

    /**
     * @param  list<string>  $bizDocIds
     * @return array<string, array{id: int, expired_date: ?string, payment_terms_note: ?string, quotation_request_code: ?string}>
     */
    private function mapQuotationsByBizDocIds(array $bizDocIds): array
    {
        if ($bizDocIds === []) {
            return [];
        }

        $rows = DB::connection('procurement')->table('quotations')
            ->leftJoin('quotation_requests', 'quotation_requests.id', '=', 'quotations.quotation_request_id')
            ->whereIn('quotations.biz_doc_id_qr', $bizDocIds)
            ->get([
                'quotations.id',
                'quotations.biz_doc_id_qr',
                'quotations.expired_date',
                'quotations.payment_terms_note',
                'quotation_requests.code as quotation_request_code',
            ]);

        $map = [];
        foreach ($rows as $row) {
            $bizDocId = trim((string) ($row->biz_doc_id_qr ?? ''));
            if ($bizDocId === '') {
                continue;
            }

            $map[$bizDocId] = [
                'id' => (int) $row->id,
                'expired_date' => $row->expired_date !== null ? (string) $row->expired_date : null,
                'payment_terms_note' => $row->payment_terms_note,
                'quotation_request_code' => $row->quotation_request_code !== null ? (string) $row->quotation_request_code : null,
            ];
        }

        return $map;
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function listQuotationItems(string $bizDocId, array $params = []): array
    {
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min(200, (int) ($params['per_page'] ?? 50)));
        $sort = isset($params['sort']) ? (string) $params['sort'] : null;
        $order = in_array($params['order'] ?? null, ['asc', 'desc'], true) ? (string) $params['order'] : 'asc';
        $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];

        return $this->quotationDocRepository->listItemsByBizDocId(
            bizDocIdQr: trim($bizDocId),
            page: $page,
            perPage: $perPage,
            sort: $sort,
            order: $order,
            filters: $filters,
        );
    }
}
