<?php

namespace Database\Seeders;

use App\Models\InventoryLookupType;
use App\Models\InventoryLookupValue;
use Illuminate\Database\Seeder;

/**
 * Idempotent official lookup groups. Existing rows are left unchanged.
 */
class InventoryLookupSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->groups() as $typeCode => $group) {
            $type = InventoryLookupType::query()->firstOrCreate(
                ['code' => $typeCode],
                ['name' => $group['name']]
            );

            foreach ($group['values'] as $index => $value) {
                InventoryLookupValue::query()->firstOrCreate(
                    [
                        'lookup_type_id' => $type->id,
                        'code' => $value['code'],
                    ],
                    [
                        'name_vi' => $value['name_vi'],
                        'name_en' => $value['name_en'],
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ]
                );
            }
        }
    }

    /**
     * @return array<string, array{name: string, values: list<array{code: string, name_vi: string, name_en: string}>}>
     */
    private function groups(): array
    {
        return [
            'UNIT' => [
                'name' => 'Đơn vị tính',
                'values' => $this->rows([
                    ['can', 'CAN', 'Can'],
                    ['phuy', 'PHUY', 'Drum'],
                    ['bao', 'BAO', 'Bag'],
                    ['ibc', 'IBC', 'IBC'],
                    ['kg', 'KG', 'Kilogram'],
                    ['lit', 'LÍT', 'Liter'],
                    ['cai', 'Cái', 'Piece'],
                    ['chiec', 'Chiếc', 'Unit'],
                    ['bo', 'Bộ', 'Set'],
                    ['met', 'Mét', 'Meter'],
                    ['hop', 'Hộp', 'Box'],
                    ['khac', 'Khác', 'Other'],
                ]),
            ],
            'EQUIPMENT_CATEGORY' => [
                'name' => 'Phân loại thiết bị',
                'values' => $this->rows([
                    ['thiet_bi', 'Thiết bị', 'Equipment'],
                    ['vat_tu', 'Vật tư', 'Materials'],
                    ['phu_tung_thay_the', 'Phụ tùng thay thế', 'Spare parts'],
                    ['vat_tu_du_an', 'Vật tư dự án', 'Project materials'],
                    ['vat_tu_tieu_hao', 'Vật tư tiêu hao', 'Consumables'],
                    ['khac', 'Khác', 'Other'],
                ]),
            ],
            'PACKAGING_STATUS' => [
                'name' => 'Tình trạng bao bì',
                'values' => $this->rows([
                    ['nguyen_ven', 'Nguyên vẹn', 'Intact'],
                    ['da_mo', 'Đã mở', 'Opened'],
                    ['hu_hong', 'Hư hỏng', 'Damaged'],
                    ['ro_ri', 'Rò rỉ', 'Leaking'],
                    ['khong_co_bao_bi', 'Không có bao bì', 'No packaging'],
                    ['khong_ap_dung', 'Không áp dụng', 'Not applicable'],
                ]),
            ],
            'LABEL_STATUS' => [
                'name' => 'Tình trạng tem nhãn',
                'values' => $this->rows([
                    ['day_du_ro_rang', 'Đầy đủ, rõ ràng', 'Complete and legible'],
                    ['khong_day_du_kho_doc', 'Không đầy đủ/khó đọc', 'Incomplete or hard to read'],
                    ['mat_tem_nhan', 'Mất tem nhãn', 'Label missing'],
                ]),
            ],
            'CHEMICAL_APPEARANCE' => [
                'name' => 'Ngoại quan hóa chất',
                'values' => $this->rows([
                    ['khong_ghi_nhan', 'Không ghi nhận bất thường', 'No abnormality recorded'],
                    ['co_dau_hieu', 'Có dấu hiệu bất thường', 'Abnormality observed'],
                    ['chua_du_co_so', 'Chưa đủ cơ sở đánh giá', 'Insufficient basis to assess'],
                ]),
            ],
            'EQUIPMENT_APPEARANCE' => [
                'name' => 'Ngoại quan thiết bị',
                'values' => $this->rows([
                    ['khong_ghi_nhan', 'Không ghi nhận bất thường', 'No abnormality recorded'],
                    ['gi_set_oxy_hoa', 'Gỉ sét/Ôxy hóa', 'Rust or oxidation'],
                    ['tray_xuoc_bien_dang', 'Trầy xước/Biến dạng', 'Scratch or deformation'],
                    ['hu_hong', 'Hư hỏng', 'Damaged'],
                    ['chua_du_co_so', 'Chưa đủ cơ sở đánh giá', 'Insufficient basis to assess'],
                ]),
            ],
            'USAGE_STATUS' => [
                'name' => 'Tình trạng sử dụng',
                'values' => $this->rows([
                    ['chua_qua_su_dung', 'Chưa qua sử dụng', 'Unused'],
                    ['da_qua_su_dung', 'Đã qua sử dụng', 'Used'],
                    ['khong_xac_dinh', 'Không xác định được', 'Unknown'],
                ]),
            ],
            'COMPLETENESS_STATUS' => [
                'name' => 'Tình trạng đầy đủ',
                'values' => $this->rows([
                    ['day_du', 'Đầy đủ', 'Complete'],
                    ['thieu_chi_tiet', 'Thiếu chi tiết/phụ kiện', 'Missing parts or accessories'],
                    ['chua_xac_minh', 'Chưa xác minh được', 'Not yet verified'],
                    ['khong_ap_dung', 'Không áp dụng', 'Not applicable'],
                ]),
            ],
            'PROPOSED_ACTION' => [
                'name' => 'Đề xuất xử lý',
                'values' => $this->rows([
                    ['tiep_tuc_luu_kho', 'Tiếp tục lưu kho', 'Keep in storage'],
                    ['uu_tien_tieu_thu', 'Ưu tiên tiêu thụ', 'Prioritize consumption'],
                    ['cach_ly_cho_danh_gia', 'Cách ly, chờ đánh giá', 'Isolate, pending assessment'],
                    ['cach_ly_cho_danh_gia_khong_phay', 'Cách ly chờ đánh giá', 'Isolate pending assessment'],
                    ['kiem_dinh_chat_luong', 'Kiểm định chất lượng', 'Quality inspection'],
                    ['de_nghi_gia_han_hsd', 'Đề nghị gia hạn HSD', 'Request expiry extension'],
                    ['de_nghi_doi_tra', 'Đề nghị đổi trả', 'Request return or exchange'],
                    ['kiem_tra_ky_thuat', 'Kiểm tra kỹ thuật', 'Technical inspection'],
                    ['sua_chua_phuc_hoi', 'Sửa chữa/Phục hồi', 'Repair or restore'],
                    ['dieu_chuyen', 'Điều chuyển', 'Transfer'],
                    ['de_nghi_thanh_ly', 'Đề nghị thanh lý', 'Request disposal'],
                    ['de_nghi_tieu_huy', 'Đề nghị tiêu hủy', 'Request destruction'],
                ]),
            ],
        ];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $rows
     * @return list<array{code: string, name_vi: string, name_en: string}>
     */
    private function rows(array $rows): array
    {
        return array_map(
            static fn (array $row) => [
                'code' => $row[0],
                'name_vi' => $row[1],
                'name_en' => $row[2],
            ],
            $rows
        );
    }
}
