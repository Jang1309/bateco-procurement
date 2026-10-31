<?php

namespace Database\Seeders;

use App\Models\QuotationStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class QuotationStatusSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        foreach ([
            ['vi' => 'Nháp', 'en' => 'Draft'],
            ['vi' => 'Chờ phản hồi', 'en' => 'Pending response'],
            ['vi' => 'Chờ đánh giá', 'en' => 'Pending evaluation'],
            ['vi' => 'Đang đánh giá', 'en' => 'Evaluating'],
            ['vi' => 'Đã báo giá', 'en' => 'Quoted'],
            ['vi' => 'Không báo giá', 'en' => 'No quote'],
            ['vi' => 'Trả lại NCC', 'en' => 'Returned to supplier'],
            ['vi' => 'Hoàn thành', 'en' => 'Completed'],
            ['vi' => 'Đã hủy', 'en' => 'Cancelled'],
            ['vi' => 'Chờ phê duyệt', 'en' => 'Pending approval'],
            ['vi' => 'Đã phê duyệt', 'en' => 'Approved'],
            ['vi' => 'Từ chối', 'en' => 'Rejected'],
        ] as $row) {
            DB::connection('procurement')->table('quotation_statuses')->updateOrInsert(
                ['name_vi' => $row['vi']],
                [
                    'name_en' => $row['en'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }

        QuotationStatus::flushCache();
    }
}
