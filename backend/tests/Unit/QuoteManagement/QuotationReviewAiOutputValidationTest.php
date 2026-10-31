<?php

namespace Tests\Unit\QuoteManagement;

use App\Repositories\QuoteManagement\QuotationReviewRepository;
use App\Repositories\UserRepository;
use App\Services\InternalAuthorizationService;
use App\Services\MailService;
use App\Services\QuoteManagement\InternalQuoteAccessService;
use App\Services\QuoteManagement\QuotationRequestService;
use App\Services\QuoteManagement\QuotationReviewService;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class QuotationReviewAiOutputValidationTest extends TestCase
{
    private const FIVE_SKILLS = [
        'Đánh giá kỹ thuật',
        'Phân tích giá',
        'Phân tích giao hàng',
        'Phân tích bảo hành',
        'Rủi ro nhà cung cấp',
    ];

    private QuotationReviewService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new QuotationReviewService(
            Mockery::mock(QuotationReviewRepository::class),
            Mockery::mock(QuotationRequestService::class),
            Mockery::mock(UserRepository::class),
            Mockery::mock(InternalQuoteAccessService::class),
            Mockery::mock(InternalAuthorizationService::class),
            Mockery::mock(MailService::class),
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_case_1_valid_five_skill_breakdown_passes(): void
    {
        $validated = $this->service->validateAiOutput(
            $this->fiveSkillOutput(),
            $this->context(self::FIVE_SKILLS),
        );

        $findings = $validated['items'][0]['candidates'][0]['analysis']['skill_findings'];
        $this->assertCount(5, $findings);
        $this->assertEquals(88.5, $validated['items'][0]['candidates'][0]['score']);
        $this->assertEquals(30, $findings[0]['score_contribution']);
        $this->assertEquals(25.5, $findings[1]['score_contribution']);
        $this->assertNotSame('', trim((string) $findings[0]['score_reason']));
    }

    public function test_recommendation_reason_strips_quotation_item_id_mention(): void
    {
        $output = $this->fiveSkillOutput();
        $output['items'][0]['recommendation_reason'] = 'Alpha Resources (quotation_item_id 3) cung cấp thông số kỹ thuật vượt trội.';

        $validated = $this->service->validateAiOutput($output, $this->context(self::FIVE_SKILLS));

        $this->assertSame(
            'Alpha Resources cung cấp thông số kỹ thuật vượt trội.',
            $validated['items'][0]['recommendation_reason']
        );
    }

    public function test_case_2_breakdown_total_mismatch_fails(): void
    {
        $output = $this->fiveSkillOutput();
        $output['items'][0]['candidates'][0]['analysis']['skill_findings'][4]['score_contribution'] = 7;

        $this->assertAiValidationFails('val_ai_score_breakdown_mismatch', $output, self::FIVE_SKILLS);
    }

    public function test_case_3_negative_score_contribution_fails(): void
    {
        $output = $this->fiveSkillOutput();
        $output['items'][0]['candidates'][0]['analysis']['skill_findings'][4]['score_contribution'] = -5;
        $output['items'][0]['candidates'][0]['score'] = 83.5;
        $output['items'][0]['comparisons'][0]['comparison_details']['recommended_score'] = 83.5;
        $output['items'][0]['comparisons'][0]['comparison_details']['score_difference'] = 19.5;

        $this->assertAiValidationFails('val_ai_score_contribution_negative', $output, self::FIVE_SKILLS);
    }

    public function test_case_4_missing_skill_fails(): void
    {
        $output = $this->fiveSkillOutput();
        array_pop($output['items'][0]['candidates'][0]['analysis']['skill_findings']);
        $output['items'][0]['candidates'][0]['score'] = 80.5;
        $output['items'][0]['comparisons'][0]['comparison_details']['recommended_score'] = 80.5;
        $output['items'][0]['comparisons'][0]['comparison_details']['score_difference'] = 16.5;

        $this->assertAiValidationFails('val_ai_criterion_finding_count', $output, self::FIVE_SKILLS);
    }

    public function test_case_5_duplicate_skill_fails(): void
    {
        $output = $this->fiveSkillOutput();
        $output['items'][0]['candidates'][0]['analysis']['skill_findings'][4]['skill_name'] = self::FIVE_SKILLS[0];

        $this->assertAiValidationFails('val_ai_criterion_finding_duplicate', $output, self::FIVE_SKILLS);
    }

    public function test_case_6_unknown_skill_fails(): void
    {
        $output = $this->fiveSkillOutput();
        $output['items'][0]['candidates'][0]['analysis']['skill_findings'][4]['skill_name'] = 'Skill ngoài snapshot';

        $this->assertAiValidationFails('val_ai_criterion_name', $output, self::FIVE_SKILLS);
    }

    public function test_case_7_single_skill_passes(): void
    {
        $skills = ['Đánh giá kỹ thuật'];
        $validated = $this->service->validateAiOutput(
            $this->singleSkillOutput(),
            $this->context($skills),
        );

        $findings = $validated['items'][0]['candidates'][0]['analysis']['skill_findings'];
        $this->assertCount(1, $findings);
        $this->assertEquals(82, $validated['items'][0]['candidates'][0]['score']);
        $this->assertEquals(82, $findings[0]['score_contribution']);
    }

    public function test_case_8_missing_data_zero_contribution_passes(): void
    {
        $output = $this->fiveSkillOutput();
        $output['items'][0]['candidates'][0]['analysis']['skill_findings'][3] = $this->finding(
            'Phân tích bảo hành',
            0,
            'Không có thông tin bảo hành trong dữ liệu báo giá được cung cấp.',
            'Không có dữ liệu đủ để ghi nhận đóng góp tích cực từ yếu tố bảo hành nên Skill này đóng góp 0 điểm.',
        );
        $output['items'][0]['candidates'][0]['analysis']['missing_information'] = ['Thiếu thông tin bảo hành'];
        $output['items'][0]['candidates'][0]['score'] = 78.5;
        $output['items'][0]['comparisons'][0]['comparison_details']['recommended_score'] = 78.5;
        $output['items'][0]['comparisons'][0]['comparison_details']['score_difference'] = 14.5;

        $validated = $this->service->validateAiOutput($output, $this->context(self::FIVE_SKILLS));
        $findings = $validated['items'][0]['candidates'][0]['analysis']['skill_findings'];
        $this->assertEquals(0, $findings[3]['score_contribution']);
        $this->assertEquals(78.5, $validated['items'][0]['candidates'][0]['score']);
    }

    public function test_case_9_decimal_tolerance_passes(): void
    {
        $output = $this->fiveSkillOutput();
        $output['items'][0]['candidates'][0]['analysis']['skill_findings'] = [
            $this->finding('Đánh giá kỹ thuật', 20.15),
            $this->finding('Phân tích giá', 18.20),
            $this->finding('Phân tích giao hàng', 15.15),
            $this->finding('Phân tích bảo hành', 17.00),
            $this->finding('Rủi ro nhà cung cấp', 18.00),
        ];
        $output['items'][0]['candidates'][0]['score'] = 88.50;
        $output['items'][0]['comparisons'][0]['comparison_details']['recommended_score'] = 88.50;
        $output['items'][0]['comparisons'][0]['comparison_details']['score_difference'] = 24.50;

        $validated = $this->service->validateAiOutput($output, $this->context(self::FIVE_SKILLS));
        $this->assertEquals(88.5, $validated['items'][0]['candidates'][0]['score']);
    }

    public function test_case_10_validated_output_keeps_breakdown_fields_for_persist(): void
    {
        $validated = $this->service->validateAiOutput(
            $this->fiveSkillOutput(),
            $this->context(self::FIVE_SKILLS),
        );

        $analysis = $validated['items'][0]['candidates'][0]['analysis'];
        $this->assertArrayHasKey('strengths', $analysis);
        $this->assertArrayHasKey('weaknesses', $analysis);
        $this->assertArrayHasKey('risks', $analysis);
        $this->assertArrayHasKey('missing_information', $analysis);
        $this->assertArrayHasKey('skill_findings', $analysis);
        foreach ($analysis['skill_findings'] as $finding) {
            $this->assertArrayHasKey('skill_name', $finding);
            $this->assertArrayHasKey('score_contribution', $finding);
            $this->assertArrayHasKey('finding', $finding);
            $this->assertArrayHasKey('score_reason', $finding);
        }
    }

    /**
     * @param  list<string>  $skillNames
     */
    private function assertAiValidationFails(string $langKey, array $output, array $skillNames): void
    {
        try {
            $this->service->validateAiOutput($output, $this->context($skillNames));
            $this->fail('Expected ValidationException for '.$langKey);
        } catch (ValidationException $e) {
            $this->assertContains(
                __('api.quotation_review.'.$langKey),
                $e->errors()['ai'] ?? [],
            );
        }
    }

    /**
     * @param  list<string>  $skillNames
     * @return array<string, mixed>
     */
    private function context(array $skillNames): array
    {
        return [
            'review_id' => 12,
            'request_id' => 1,
            'skill_names' => $skillNames,
            'items' => [[
                'review_item_id' => 100,
                'quotation_request_item_id' => 101,
                'candidate_quotation_item_ids' => [501, 502],
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fiveSkillOutput(): array
    {
        return $this->makeOutput([
            $this->candidate(501, 88.5, 1, [
                $this->finding('Đánh giá kỹ thuật', 30),
                $this->finding('Phân tích giá', 25.5),
                $this->finding('Phân tích giao hàng', 15),
                $this->finding('Phân tích bảo hành', 10),
                $this->finding('Rủi ro nhà cung cấp', 8),
            ]),
            $this->candidate(502, 64, 2, [
                $this->finding('Đánh giá kỹ thuật', 55),
                $this->finding('Phân tích giá', 3),
                $this->finding('Phân tích giao hàng', 4),
                $this->finding('Phân tích bảo hành', 1),
                $this->finding('Rủi ro nhà cung cấp', 1),
            ]),
        ], 501, 88.5, 64, 24.5);
    }

    /**
     * @return array<string, mixed>
     */
    private function singleSkillOutput(): array
    {
        return $this->makeOutput([
            $this->candidate(501, 82, 1, [
                $this->finding('Đánh giá kỹ thuật', 82),
            ]),
            $this->candidate(502, 60, 2, [
                $this->finding('Đánh giá kỹ thuật', 60),
            ]),
        ], 501, 82, 60, 22);
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     * @return array<string, mixed>
     */
    private function makeOutput(array $candidates, int $recommendedId, float $recommendedScore, float $comparedScore, float $diff): array
    {
        return [
            'quotation_review_id' => 12,
            'summary' => 'Đánh giá tổng hợp các báo giá.',
            'items' => [[
                'quotation_request_item_id' => 101,
                'recommended_quotation_item_id' => $recommendedId,
                'recommendation_reason' => 'Candidate đề xuất cân bằng kỹ thuật và giá.',
                'candidates' => $candidates,
                'comparisons' => [[
                    'compared_quotation_item_id' => 502,
                    'comparison_details' => [
                        'recommended_score' => $recommendedScore,
                        'compared_score' => $comparedScore,
                        'score_difference' => $diff,
                        'advantages' => [],
                        'disadvantages' => [],
                        'final_reason' => 'Giữ đề xuất vì tổng điểm cao hơn.',
                    ],
                ]],
            ]],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $findings
     * @return array<string, mixed>
     */
    private function candidate(int $quotationItemId, float $score, int $rank, array $findings): array
    {
        return [
            'quotation_item_id' => $quotationItemId,
            'score' => $score,
            'rank' => $rank,
            'evaluation_reason' => 'Đánh giá tổng thể candidate '.$quotationItemId.'.',
            'analysis' => [
                'strengths' => ['Có dữ liệu đủ để chấm'],
                'weaknesses' => [],
                'risks' => [],
                'missing_information' => [],
                'skill_findings' => $findings,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function finding(string $name, float $contribution, string $finding = '', string $reason = ''): array
    {
        return [
            'skill_name' => $name,
            'score_contribution' => $contribution,
            'finding' => $finding !== '' ? $finding : 'Nhận định '.$name.'.',
            'score_reason' => $reason !== '' ? $reason : $name.' đóng góp '.$contribution.' điểm dựa trên dữ liệu đang có.',
        ];
    }
}
