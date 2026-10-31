<?php

namespace App\Console\Commands;

use App\Models\QuotationStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Report legacy pending_approval reviews that cannot auto L2 (missing L1 round / snapshot).
 * Does NOT backfill — ops/business must resolve with evidence.
 */
class ReportLegacyQuoteReviewQcApprovals extends Command
{
    protected $signature = 'quote-management:report-legacy-qc-approvals {--limit=200}';

    protected $description = 'List pending_approval reviews missing valid L1 applied event / snapshot for current generation';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $pendingId = QuotationStatus::idOf(QuotationStatus::SLUG_PENDING_APPROVAL);

        $rows = DB::connection('procurement')->table('quotation_reviews as qr')
            ->where('qr.status_id', $pendingId)
            ->whereNotNull('qr.biz_doc_id_qc')
            ->orderBy('qr.id')
            ->limit($limit)
            ->get(['qr.id', 'qr.code', 'qr.biz_doc_id_qc', 'qr.submission_generation', 'qr.qc_content_snapshot']);

        $legacy = [];
        foreach ($rows as $row) {
            $gen = (int) ($row->submission_generation ?? 0);
            $reasons = [];
            if ($gen < 1) {
                $reasons[] = 'missing_submission_generation';
            }
            $snapshot = trim((string) ($row->qc_content_snapshot ?? ''));
            if ($snapshot === '' || $snapshot === 'null') {
                $reasons[] = 'missing_snapshot';
            }
            $hasL1 = false;
            if ($gen >= 1) {
                $hasL1 = DB::connection('procurement')->table('quotation_review_approval_events')
                    ->where('quotation_review_id', (int) $row->id)
                    ->where('submission_generation', $gen)
                    ->where('level', 1)
                    ->where('action', 'approve')
                    ->where('intent_status', 'applied')
                    ->exists();
            }
            if (! $hasL1) {
                $reasons[] = 'missing_l1_applied';
            }
            if ($reasons !== []) {
                $legacy[] = [
                    'id' => (int) $row->id,
                    'code' => (string) ($row->code ?? ''),
                    'biz_doc_id_qc' => (string) $row->biz_doc_id_qc,
                    'submission_generation' => $gen,
                    'reasons' => implode(',', $reasons),
                ];
            }
        }

        if ($legacy === []) {
            $this->info('No legacy pending_approval QC rows found in scanned set.');

            return self::SUCCESS;
        }

        $this->table(['id', 'code', 'biz_doc_id_qc', 'submission_generation', 'reasons'], $legacy);
        $this->warn(count($legacy).' legacy row(s). L2 remains fail-closed (val_l1_round_missing). Do not auto-backfill.');

        return self::SUCCESS;
    }
}
