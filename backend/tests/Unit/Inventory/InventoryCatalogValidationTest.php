<?php

namespace Tests\Unit\Inventory;

use App\Http\Requests\Inventory\StoreInventoryLookupValueRequest;
use App\Http\Requests\Inventory\StoreInventoryWarehouseRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Lỗi validate danh mục kiểm kê phải nêu đúng tên trường, không phải tên cột kỹ thuật (code, name_vi…). */
class InventoryCatalogValidationTest extends TestCase
{
    /** @return array<string, string> */
    private function errors(object $request, array $input, string $locale): array
    {
        app()->setLocale($locale);
        $validator = Validator::make($input, $request->rules(), method_exists($request, 'messages') ? $request->messages() : [], $request->attributes());

        return collect($validator->errors()->messages())->map(fn (array $messages) => $messages[0])->all();
    }

    public function test_missing_warehouse_fields_name_the_field_in_vietnamese_and_english(): void
    {
        $vi = $this->errors(new StoreInventoryWarehouseRequest, [], 'vi');
        $this->assertSame('Trường mã kho là bắt buộc.', $vi['code']);
        $this->assertSame('Trường tên kho là bắt buộc.', $vi['name']);

        $en = $this->errors(new StoreInventoryWarehouseRequest, [], 'en');
        $this->assertStringContainsString('warehouse code', $en['code']);
        $this->assertStringContainsString('warehouse name', $en['name']);
    }

    public function test_lookup_value_errors_name_the_field_and_explain_the_code_format(): void
    {
        $vi = $this->errors(new StoreInventoryLookupValueRequest, ['code' => 'Có Dấu', 'sort_order' => -1], 'vi');
        $this->assertSame('Trường nhóm danh mục là bắt buộc.', $vi['lookup_type_code']);
        $this->assertSame('Trường tên tiếng Việt là bắt buộc.', $vi['name_vi']);
        $this->assertStringContainsString('chữ thường không dấu', $vi['code']);
        $this->assertStringContainsString('thứ tự', $vi['sort_order']);
    }
}
