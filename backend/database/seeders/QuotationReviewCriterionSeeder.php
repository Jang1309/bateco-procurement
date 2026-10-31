<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class QuotationReviewCriterionSeeder extends Seeder
{
    /**
     * @return list<array{name: string, prompt: string}>
     */
    private function defaultCriteria(): array
    {
        return [
            [
                'name' => 'Phân tích giá',
                'prompt' => 'Phân tích giá và chi phí tổng thể của báo giá. Không mặc định giá thấp nhất là tốt nhất.',
            ],
            [
                'name' => 'Đánh giá kỹ thuật',
                'prompt' => 'Đánh giá mức độ đáp ứng thông số kỹ thuật và rủi ro kỹ thuật.',
            ],
            [
                'name' => 'Phân tích giao hàng',
                'prompt' => 'Đánh giá lead time và điều kiện giao hàng so với yêu cầu RFQ.',
            ],
            [
                'name' => 'Phân tích bảo hành',
                'prompt' => 'Đánh giá điều kiện bảo hành và rủi ro khi thiếu thông tin.',
            ],
            [
                'name' => 'Rủi ro nhà cung cấp',
                'prompt' => 'Xác định rủi ro, thông tin thiếu và điểm cần lưu ý từ dữ liệu có sẵn.',
            ],
        ];
    }

    public function run(): void
    {
        foreach ($this->defaultCriteria() as $criterion) {
            $name = trim($criterion['name']);
            if ($name === '' || DB::connection('procurement')->table('quotation_review_criteria')->where('name', $name)->exists()) {
                continue;
            }

            DB::connection('procurement')->table('quotation_review_criteria')->insert([
                'name' => $name,
                'prompt' => $criterion['prompt'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
