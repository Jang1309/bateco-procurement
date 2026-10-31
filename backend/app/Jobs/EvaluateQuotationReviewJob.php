<?php

namespace App\Jobs;

use App\Models\QuotationStatus;
use App\Services\QuoteManagement\QuotationReviewService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class EvaluateQuotationReviewJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const QUEUE = 'qrv';

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public readonly int $reviewId,
    ) {
        $this->onQueue(self::QUEUE);
    }

    public function handle(QuotationReviewService $service): void
    {
        $aiOutput = null;

        try {
            DB::connection('procurement')->transaction(function () use ($service, &$aiOutput): void {
                $review = DB::connection('procurement')->table('quotation_reviews')->where('id', $this->reviewId)->lockForUpdate()->first();
                if ($review === null) {
                    return;
                }

                $statusSlug = QuotationStatus::slugOf((int) $review->status_id);
                if ($statusSlug !== QuotationStatus::SLUG_EVALUATING) {
                    return;
                }

                $payload = $service->buildEvaluationPayload($this->reviewId);
                $context = $payload['context'];
                unset($payload['context']);

                $aiOutput = $service->evaluateWithAi($payload);
                $validated = $service->validateAiOutput($aiOutput, $context);
                $service->persistValidatedEvaluationOutput($validated, $context);
            });
        } catch (Throwable $e) {
            $logContext = [
                'review_id' => $this->reviewId,
                'message' => $e->getMessage(),
            ];

            if ($e instanceof ValidationException) {
                $logContext['validation_errors'] = $e->errors();
            }

            if ($aiOutput !== null) {
                $logContext['ai_output'] = mb_substr(json_encode($aiOutput, JSON_UNESCAPED_UNICODE), 0, 5000);
            }

            Log::error('EvaluateQuotationReviewJob failed', $logContext);

            DB::connection('procurement')->table('quotation_reviews')
                ->where('id', $this->reviewId)
                ->where('status_id', QuotationStatus::idOf(QuotationStatus::SLUG_EVALUATING))
                ->update([
                    'status_id' => QuotationStatus::idOf(QuotationStatus::SLUG_DRAFT),
                    'updated_at' => now(),
                ]);

            throw $e;
        }
    }
}
