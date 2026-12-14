<?php

namespace App\Services\QuoteManagement;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Suggests suppliers for RFQ lines from past Bravo quotation requests (QR).
 * Most PR lines have no item code, so the line description is matched too.
 */
class SupplierSuggestionService
{
    private const HISTORY_MONTHS = 24;

    private const CACHE_SECONDS = 3600;

    private const LIMIT = 5;

    /** Below this similarity two descriptions are treated as different goods. */
    private const MIN_SIMILARITY = 0.3;

    public function __construct(
        private readonly InternalQuoteAccessService $accessService,
        private readonly QuotationRequestService $quotationRequestService,
    ) {}

    /**
     * @param  list<int>  $itemIds
     * @return list<array{id: int, name: string, match: string, count: int, lines: int, total: int, last_date: string}>
     */
    public function suggest(User $user, int $requestId, array $itemIds): array
    {
        $this->accessService->assertCanAccessRfqId($user, $requestId);

        $rows = DB::connection('procurement')->table('quotation_request_items')
            ->where('quotation_request_id', $requestId)
            ->whereIn('id', $itemIds)
            ->get(['id', 'arr_row_id_pr'])
            ->map(static fn ($row): array => (array) $row)
            ->all();

        $lines = array_map(static fn (array $row): array => [
            'code' => trim((string) ($row['item_code'] ?? '')),
            'text' => trim(($row['item_name'] ?? '').' '.($row['specifications'] ?? '')) ?: (string) ($row['request_description'] ?? ''),
        ], $this->quotationRequestService->mergeHydratedFieldsIntoRequestItemRows($rows));

        // The RFQ's own quotations are not history.
        $ownDocs = DB::connection('procurement')->table('quotations')
            ->where('quotation_request_id', $requestId)
            ->pluck('biz_doc_id_qr')
            ->map(static fn ($id): string => trim((string) $id))
            ->flip()
            ->all();
        $history = array_values(array_filter(
            $this->history(),
            static fn (array $past): bool => ! isset($ownDocs[$past['doc']])
        ));

        $ranked = self::rank($lines, $history);
        if ($ranked === []) {
            return [];
        }

        $names = DB::connection('bravo')->table(DB::raw('B20Customer WITH (NOLOCK)'))
            ->whereIn('Id', array_slice(array_keys($ranked), 0, 50))
            ->where('IsGroup', 0)
            ->where('IsActive', 1)
            ->pluck('Name', 'Id');

        $result = [];
        foreach ($ranked as $supplierId => $info) {
            if (isset($names[$supplierId])) {
                $result[] = ['id' => $supplierId, 'name' => (string) $names[$supplierId], 'total' => count($lines)] + $info;
            }
            if (count($result) === self::LIMIT) {
                break;
            }
        }

        return $result;
    }

    /**
     * @param  list<array{code: string, text: string}>  $lines
     * @param  list<array{supplier: int, doc: string, date: string, code: string, text: string}>  $history
     * @return array<int, array{match: string, count: int, lines: int, last_date: string}> best supplier first
     */
    public static function rank(array $lines, array $history): array
    {
        $tokens = [];
        $index = [];
        foreach ($history as $i => $past) {
            $tokens[$i] = self::tokens($past['text']);
            foreach ($tokens[$i] as $token) {
                $index[$token][] = $i;
            }
        }
        $total = count($history);
        // Rare words (a model number) weigh more than common ones ("loại", "thùng").
        $weight = static fn (string $token): float => log(1 + $total / (1 + count($index[$token] ?? [])));
        $weightOf = static fn (array $words): float => array_sum(array_map($weight, $words));

        $pastWeights = array_map($weightOf, $tokens);

        $score = [];
        $found = [];
        foreach ($lines as $line) {
            $words = self::tokens($line['text']);
            $lineWeight = $weightOf($words);
            $shared = [];
            foreach ($words as $word) {
                foreach ($index[$word] ?? [] as $i) {
                    $shared[$i] = ($shared[$i] ?? 0) + $weight($word);
                }
            }

            $best = [];
            foreach ($history as $i => $past) {
                $exact = $line['code'] !== '' && $past['code'] === $line['code'];
                $similarity = isset($shared[$i]) ? 2 * $shared[$i] / ($lineWeight + $pastWeights[$i]) : 0;
                if (! $exact && $similarity < self::MIN_SIMILARITY) {
                    continue;
                }
                $supplier = $past['supplier'];
                $best[$supplier] = max($best[$supplier] ?? 0, $exact ? 1.5 : $similarity);
                $found[$supplier]['docs'][$past['doc']] = $past['date'];
                $found[$supplier]['exact'] = ($found[$supplier]['exact'] ?? false) || $exact;
            }
            foreach ($best as $supplier => $value) {
                $score[$supplier] = ($score[$supplier] ?? 0) + $value;
                $found[$supplier]['lines'] = ($found[$supplier]['lines'] ?? 0) + 1;
            }
        }

        foreach ($score as $supplier => $value) {
            $score[$supplier] = $value + 0.05 * min(5, count($found[$supplier]['docs']));
        }
        arsort($score);

        return array_map(static fn (array $info): array => [
            'match' => $info['exact'] ? 'code' : 'similar',
            'count' => count($info['docs']),
            'lines' => $info['lines'],
            'last_date' => max($info['docs']),
        ], array_replace($score, array_intersect_key($found, $score)));
    }

    /** @return list<string> */
    private static function tokens(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', mb_strtolower($text), $matches);

        return array_values(array_unique($matches[0]));
    }

    /** @return list<array{supplier: int, doc: string, date: string, code: string, text: string}> */
    private function history(): array
    {
        return Cache::remember('supplier_suggestions:history', self::CACHE_SECONDS, static fn (): array => DB::connection('bravo')
            ->table(DB::raw('B30BizDocDetail AS d WITH (NOLOCK)'))
            ->join(DB::raw('B30BizDoc AS h WITH (NOLOCK)'), 'h.BizDocId', '=', 'd.BizDocId')
            ->leftJoin(DB::raw('B20Item AS i WITH (NOLOCK)'), 'i.Id', '=', 'd.ItemId')
            ->where('h.DocCode', 'QR')
            ->where('h.IsActive', 1)
            ->where('d.IsActive', 1)
            ->where('h.CustomerId', '>', 0)
            ->where('h.DocStatus', '<>', 0)
            ->where('h.DocDate', '>=', now()->subMonths(self::HISTORY_MONTHS)->toDateString())
            ->get(['h.BizDocId', 'h.CustomerId', 'h.DocDate', 'i.Code', 'i.Name', 'd.Specifications'])
            ->map(static fn ($row): array => [
                'supplier' => (int) $row->CustomerId,
                'doc' => trim((string) $row->BizDocId),
                'date' => substr((string) $row->DocDate, 0, 10),
                'code' => trim((string) $row->Code),
                'text' => trim($row->Name.' '.$row->Specifications),
            ])
            ->filter(static fn (array $row): bool => $row['code'] !== '' || $row['text'] !== '')
            ->values()
            ->all());
    }
}
