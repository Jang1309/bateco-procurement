<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => 'Trường :attribute phải được chấp nhận.',
    'accepted_if' => 'Trường :attribute phải được chấp nhận khi :other là :value.',
    'active_url' => 'Trường :attribute phải là một URL hợp lệ.',
    'after' => 'Trường :attribute phải là ngày sau :date.',
    'after_or_equal' => 'Trường :attribute phải là ngày sau hoặc bằng :date.',
    'alpha' => 'Trường :attribute chỉ được chứa chữ cái.',
    'alpha_dash' => 'Trường :attribute chỉ được chứa chữ cái, số, gạch ngang và gạch dưới.',
    'alpha_num' => 'Trường :attribute chỉ được chứa chữ cái và số.',
    'any_of' => 'Trường :attribute không hợp lệ.',
    'array' => 'Trường :attribute phải là một mảng.',
    'ascii' => 'Trường :attribute chỉ được chứa ký tự và ký hiệu alphanumeric một byte.',
    'before' => 'Trường :attribute phải là ngày trước :date.',
    'before_or_equal' => 'Trường :attribute phải là ngày trước hoặc bằng :date.',
    'between' => [
        'array' => 'Trường :attribute phải có từ :min đến :max phần tử.',
        'file' => 'Trường :attribute phải có dung lượng từ :min đến :max kilobyte.',
        'numeric' => 'Trường :attribute phải nằm giữa :min và :max.',
        'string' => 'Trường :attribute phải có từ :min đến :max ký tự.',
    ],
    'boolean' => 'Trường :attribute phải là true hoặc false.',
    'can' => 'Trường :attribute chứa giá trị không được phép.',
    'confirmed' => 'Xác nhận :attribute không khớp.',
    'contains' => 'Trường :attribute thiếu giá trị bắt buộc.',
    'current_password' => 'Mật khẩu không đúng.',
    'date' => 'Trường :attribute không phải ngày hợp lệ.',
    'date_equals' => 'Trường :attribute phải là ngày bằng :date.',
    'date_format' => 'Trường :attribute phải khớp định dạng :format.',
    'decimal' => 'Trường :attribute phải có :decimal chữ số thập phân.',
    'declined' => 'Trường :attribute phải bị từ chối.',
    'declined_if' => 'Trường :attribute phải bị từ chối khi :other là :value.',
    'different' => 'Trường :attribute và :other phải khác nhau.',
    'digits' => 'Trường :attribute phải gồm :digits chữ số.',
    'digits_between' => 'Trường :attribute phải có từ :min đến :max chữ số.',
    'dimensions' => 'Trường :attribute có kích thước ảnh không hợp lệ.',
    'distinct' => 'Trường :attribute có giá trị trùng lặp.',
    'doesnt_contain' => 'Trường :attribute không được chứa bất kỳ giá trị nào sau: :values.',
    'doesnt_end_with' => 'Trường :attribute không được kết thúc bằng một trong các giá trị sau: :values.',
    'doesnt_start_with' => 'Trường :attribute không được bắt đầu bằng một trong các giá trị sau: :values.',
    'email' => 'Trường :attribute phải là địa chỉ email hợp lệ.',
    'encoding' => 'Trường :attribute phải được mã hóa theo :encoding.',
    'ends_with' => 'Trường :attribute phải kết thúc bằng một trong các giá trị sau: :values.',
    'enum' => 'Giá trị :attribute đã chọn không hợp lệ.',
    'exists' => 'Giá trị :attribute đã chọn không hợp lệ.',
    'extensions' => 'Trường :attribute phải có một trong các phần mở rộng: :values.',
    'file' => 'Trường :attribute phải là tệp tin.',
    'filled' => 'Trường :attribute phải có giá trị.',
    'gt' => [
        'array' => 'Trường :attribute phải có nhiều hơn :value phần tử.',
        'file' => 'Trường :attribute phải lớn hơn :value kilobyte.',
        'numeric' => 'Trường :attribute phải lớn hơn :value.',
        'string' => 'Trường :attribute phải dài hơn :value ký tự.',
    ],
    'gte' => [
        'array' => 'Trường :attribute phải có ít nhất :value phần tử.',
        'file' => 'Trường :attribute phải lớn hơn hoặc bằng :value kilobyte.',
        'numeric' => 'Trường :attribute phải lớn hơn hoặc bằng :value.',
        'string' => 'Trường :attribute phải có ít nhất :value ký tự.',
    ],
    'hex_color' => 'Trường :attribute phải là màu hex hợp lệ.',
    'image' => 'Trường :attribute phải là ảnh.',
    'in' => 'Giá trị :attribute đã chọn không hợp lệ.',
    'in_array' => 'Trường :attribute phải tồn tại trong :other.',
    'in_array_keys' => 'Trường :attribute phải chứa ít nhất một trong các khóa sau: :values.',
    'integer' => 'Trường :attribute phải là số nguyên.',
    'ip' => 'Trường :attribute phải là địa chỉ IP hợp lệ.',
    'ipv4' => 'Trường :attribute phải là địa chỉ IPv4 hợp lệ.',
    'ipv6' => 'Trường :attribute phải là địa chỉ IPv6 hợp lệ.',
    'json' => 'Trường :attribute phải là chuỗi JSON hợp lệ.',
    'list' => 'Trường :attribute phải là danh sách.',
    'lowercase' => 'Trường :attribute phải là chữ thường.',
    'lt' => [
        'array' => 'Trường :attribute phải có ít hơn :value phần tử.',
        'file' => 'Trường :attribute phải nhỏ hơn :value kilobyte.',
        'numeric' => 'Trường :attribute phải nhỏ hơn :value.',
        'string' => 'Trường :attribute phải ngắn hơn :value ký tự.',
    ],
    'lte' => [
        'array' => 'Trường :attribute không được có quá :value phần tử.',
        'file' => 'Trường :attribute phải nhỏ hơn hoặc bằng :value kilobyte.',
        'numeric' => 'Trường :attribute phải nhỏ hơn hoặc bằng :value.',
        'string' => 'Trường :attribute phải có tối đa :value ký tự.',
    ],
    'mac_address' => 'Trường :attribute phải là địa chỉ MAC hợp lệ.',
    'max' => [
        'array' => 'Trường :attribute không được có quá :max phần tử.',
        'file' => 'Trường :attribute không được lớn hơn :max kilobyte.',
        'numeric' => 'Trường :attribute không được lớn hơn :max.',
        'string' => 'Trường :attribute không được dài hơn :max ký tự.',
    ],
    'max_digits' => 'Trường :attribute không được có quá :max chữ số.',
    'mimes' => 'Trường :attribute phải là tệp loại: :values.',
    'mimetypes' => 'Trường :attribute phải là tệp loại: :values.',
    'min' => [
        'array' => 'Trường :attribute phải có ít nhất :min phần tử.',
        'file' => 'Trường :attribute phải có ít nhất :min kilobyte.',
        'numeric' => 'Trường :attribute phải ít nhất là :min.',
        'string' => 'Trường :attribute phải có ít nhất :min ký tự.',
    ],
    'min_digits' => 'Trường :attribute phải có ít nhất :min chữ số.',
    'missing' => 'Trường :attribute phải không được có.',
    'missing_if' => 'Trường :attribute phải không được có khi :other là :value.',
    'missing_unless' => 'Trường :attribute phải không được có trừ khi :other là :value.',
    'missing_with' => 'Trường :attribute phải không được có khi :values có mặt.',
    'missing_with_all' => 'Trường :attribute phải không được có khi :values có mặt.',
    'multiple_of' => 'Trường :attribute phải là bội số của :value.',
    'not_in' => 'Giá trị :attribute đã chọn không hợp lệ.',
    'not_regex' => 'Định dạng trường :attribute không hợp lệ.',
    'numeric' => 'Trường :attribute phải là số.',
    'password' => [
        'letters' => 'Trường :attribute phải chứa ít nhất một chữ cái.',
        'mixed' => 'Trường :attribute phải chứa ít nhất một chữ hoa và một chữ thường.',
        'numbers' => 'Trường :attribute phải chứa ít nhất một chữ số.',
        'symbols' => 'Trường :attribute phải chứa ít nhất một ký hiệu.',
        'uncompromised' => ':attribute đã xuất hiện trong rò rỉ dữ liệu. Vui lòng chọn :attribute khác.',
    ],
    'present' => 'Trường :attribute phải có mặt.',
    'present_if' => 'Trường :attribute phải có mặt khi :other là :value.',
    'present_unless' => 'Trường :attribute phải có mặt trừ khi :other là :value.',
    'present_with' => 'Trường :attribute phải có mặt khi :values có mặt.',
    'present_with_all' => 'Trường :attribute phải có mặt khi :values có mặt.',
    'prohibited' => 'Trường :attribute bị cấm.',
    'prohibited_if' => 'Trường :attribute bị cấm khi :other là :value.',
    'prohibited_if_accepted' => 'Trường :attribute bị cấm khi :other được chấp nhận.',
    'prohibited_if_declined' => 'Trường :attribute bị cấm khi :other bị từ chối.',
    'prohibited_unless' => 'Trường :attribute bị cấm trừ khi :other thuộc :values.',
    'prohibits' => 'Trường :attribute cấm :other có mặt.',
    'regex' => 'Định dạng trường :attribute không hợp lệ.',
    'required' => 'Trường :attribute là bắt buộc.',
    'required_array_keys' => 'Trường :attribute phải chứa các mục: :values.',
    'required_if' => 'Trường :attribute là bắt buộc khi :other là :value.',
    'required_if_accepted' => 'Trường :attribute là bắt buộc khi :other được chấp nhận.',
    'required_if_declined' => 'Trường :attribute là bắt buộc khi :other bị từ chối.',
    'required_unless' => 'Trường :attribute là bắt buộc trừ khi :other thuộc :values.',
    'required_with' => 'Trường :attribute là bắt buộc khi :values có mặt.',
    'required_with_all' => 'Trường :attribute là bắt buộc khi :values có mặt.',
    'required_without' => 'Trường :attribute là bắt buộc khi :values không có mặt.',
    'required_without_all' => 'Trường :attribute là bắt buộc khi không có :values nào.',
    'same' => 'Trường :attribute phải khớp với :other.',
    'size' => [
        'array' => 'Trường :attribute phải chứa :size phần tử.',
        'file' => 'Trường :attribute phải có kích thước :size kilobyte.',
        'numeric' => 'Trường :attribute phải bằng :size.',
        'string' => 'Trường :attribute phải có :size ký tự.',
    ],
    'starts_with' => 'Trường :attribute phải bắt đầu bằng một trong các giá trị sau: :values.',
    'string' => 'Trường :attribute phải là chuỗi.',
    'timezone' => 'Trường :attribute phải là múi giờ hợp lệ.',
    'unique' => 'Giá trị :attribute đã được sử dụng.',
    'uploaded' => 'Tải lên :attribute thất bại.',
    'uppercase' => 'Trường :attribute phải là chữ hoa.',
    'url' => 'Trường :attribute phải là URL hợp lệ.',
    'ulid' => 'Trường :attribute phải là ULID hợp lệ.',
    'uuid' => 'Trường :attribute phải là UUID hợp lệ.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'internal_bravo_username' => 'Tên đăng nhập :username chưa được tạo trên phần mềm Bravo.',
    'username_format' => ':attribute phải từ 3–100 ký tự, bắt đầu bằng chữ hoặc số, chỉ gồm chữ, số, dấu chấm, gạch ngang và gạch dưới.',
    'username_internal_format' => ':attribute phải từ 3–100 ký tự và không chứa khoảng trắng.',
    'phone_format' => ':attribute không hợp lệ (VN: 10–11 chữ số bắt đầu bằng 0; quốc tế: dấu + và 7–15 chữ số).',

    /*
    |--------------------------------------------------------------------------
    | Attribute labels — chỉ field tên duy nhất (không trùng domain).
    | Field trùng tên (name, id, …): map trong FormRequest::attributes()
    | qua validation.attr.<domain>.* bên dưới.
    |--------------------------------------------------------------------------
    */
    'attributes' => [
        'username' => 'tên đăng nhập',
        'password' => 'mật khẩu',
        'current_password' => 'mật khẩu hiện tại',
        'new_password' => 'mật khẩu mới',
        'new_password_confirmation' => 'xác nhận mật khẩu mới',
        'email' => 'email',
        'type' => 'loại tài khoản',
        'language' => 'ngôn ngữ',
        'tel' => 'điện thoại',
        'gender' => 'giới tính',
        'birthday' => 'ngày sinh',
        'address' => 'địa chỉ',
        'customer_id' => 'mã nhà cung cấp',
        'totp_code' => 'mã xác thực',
        'device_label' => 'thiết bị',
        'remember_me' => 'ghi nhớ đăng nhập',
        'refresh_token' => 'refresh token',
        'token' => 'token',
        'start_date' => 'ngày bắt đầu',
        'end_date' => 'ngày kết thúc',
        'per_page' => 'số bản ghi mỗi trang',
        'item_group_codes' => 'nhóm sản phẩm',
        'manufacturer_codes' => 'hãng sản xuất',
        'expired_date' => 'hiệu lực đến',
        'person_in_charge_user_id' => 'người phụ trách',
        'currency_code' => 'loại tiền',
        'currency_rate' => 'tỷ giá',
        'cancel_reason' => 'lý do hủy',
        'file' => 'file Excel',
    ],

    /*
    |--------------------------------------------------------------------------
    | Attribute labels theo domain (dùng trong FormRequest::attributes())
    |--------------------------------------------------------------------------
    */
    'attr' => [
        'inventory' => [
            'warehouse_code' => 'mã kho',
            'warehouse_name' => 'tên kho',
            'address' => 'địa chỉ',
            'lookup_type_code' => 'nhóm danh mục',
            'lookup_code' => 'mã giá trị',
            'name_vi' => 'tên tiếng Việt',
            'name_en' => 'tên tiếng Anh',
            'sort_order' => 'thứ tự',
            'is_active' => 'trạng thái sử dụng',
            'lookup_code_format' => 'Mã giá trị chỉ gồm chữ thường không dấu, số và dấu gạch dưới (vd. con_han).',
        ],
        'profile' => [
            'name' => 'họ tên',
            'image' => 'ảnh đại diện',
        ],
        'currency' => [
            'name' => 'tên loại tiền',
            'name_english' => 'tên loại tiền (tiếng Anh)',
            'subunit' => 'tên phần thập phân',
            'subunit_english' => 'tên phần thập phân (tiếng Anh)',
            'code' => 'mã loại tiền',
        ],
        'purchase_order' => [
            'doc_no' => 'số',
            'doc_date' => 'ngày',
            'currency_code' => 'tiền tệ',
            'exchange_rate' => 'tỷ giá',
            'order_type_id' => 'hình thức đặt hàng',
            'customer_id' => 'nhà cung cấp',
            'address' => 'địa chỉ',
            'description' => 'nội dung',
            'delivery_location' => 'địa điểm giao hàng',
            'link_file' => 'link file đính kèm',
            'purchase_type' => 'loại mua hàng',
            'internal_unit_id' => 'đơn vị nội bộ',
            'handover_date' => 'ngày giao hàng/nghiệm thu',
            'items' => 'chi tiết đơn hàng',
            'items.*.item_id' => 'mã hàng',
            'items.*.item_name' => 'tên vật tư, hàng hóa',
            'items.*.unit' => 'đvt',
            'items.*.specifications' => 'yêu cầu hàng',
            'items.*.estimated_time_delivery' => 'dự kiến giao hàng',
            'items.*.quantity' => 'số lượng',
            'items.*.unit_cost' => 'đơn giá',
            'items.*.product_id' => 'dự án',
            'items.*.remark' => 'ghi chú',
            'payments.*.description' => 'diễn giải thanh toán',
            'payments.*.payment_percent' => 'tỷ lệ thanh toán',
            'payments.*.estimated_payment_date' => 'ngày dự kiến thanh toán',
        ],
        'request_inquiry' => [
            'customer_id' => 'khách hàng',
            'description' => 'nội dung',
            'dept_id' => 'bộ phận',
            'pur_employee_id' => 'phụ trách mua hàng',
            'employee_id' => 'người tạo yêu cầu',
            'address' => 'địa chỉ',
            'port_of_loading' => 'địa điểm giao hàng',
            'doc_no' => 'số chứng từ',
            'doc_date' => 'ngày chứng từ',
            'doc_status' => 'trạng thái',
            'items' => 'danh sách sản phẩm',
            'item_id' => 'mã hàng',
            'quantity9' => 'số lượng',
        ],
        'quotation_request' => [
            'id' => 'mã yêu cầu báo giá',
            'expired_date' => 'ngày hiệu lực',
            'cancel_reason' => 'lý do hủy',
            'item_ids' => 'danh sách dòng sản phẩm',
            'item_id' => 'dòng sản phẩm',
        ],
        'supplier_portal' => [
            'currency_rate' => 'tỷ giá',
            'payment_terms_note' => 'điều khoản thanh toán',
            'no_quote_reason' => 'lý do không báo giá',
        ],
        'purchase_goods_price' => [
            'file' => 'file Excel',
            'doc_date' => 'ngày chứng từ',
            'doc_no' => 'số chứng từ',
            'item_code' => 'mã hàng',
            'item_name' => 'tên hàng',
        ],
        'quotation_review' => [
            'cancel_reason' => 'lý do hủy phiếu',
            'reject_reason' => 'lý do từ chối',
            'selection_reason' => 'lý do chọn NCC',
            'criteria_ids' => 'tiêu chí',
            'criterion_name' => 'tên tiêu chí',
            'criterion_prompt' => 'prompt tiêu chí',
        ],
        'access_control' => [
            'department_id' => 'phòng ban',
            'job_position_id' => 'chức vụ',
            'user_id' => 'người dùng',
            'module_ids' => 'module',
            'function_ids' => 'chức năng',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Message validate theo field (chuyển từ api.php val_* field-level)
    |--------------------------------------------------------------------------
    */
    'fields' => [
        'supplier_portal' => [
            'currency_rate_required' => 'Vui lòng nhập tỷ giá.',
            'currency_rate_invalid' => 'Tỷ giá không hợp lệ.',
            'currency_rate_min' => 'Tỷ giá phải lớn hơn 0.',
            'payment_terms_note_too_long' => 'Mô tả và điều khoản thanh toán dài quá :over ký tự. Vui lòng viết ngắn lại.',
            'no_quote_reason_required' => 'Vui lòng nhập lý do không báo giá.',
            'quote_line_required' => 'Dòng báo giá cần số lượng và đơn giá (hoặc thành tiền).',
        ],
        'purchase_goods_price' => [
            'file_required' => 'Vui lòng chọn file Excel.',
            'file_invalid' => 'File upload không hợp lệ.',
            'file_max' => 'File không được vượt quá 50MB.',
            'file_mimes' => 'File phải có định dạng .xls hoặc .xlsx.',
            'doc_date_required' => 'Ngày chứng từ không được để trống.',
            'doc_date_invalid' => 'Ngày chứng từ không đúng định dạng.',
            'doc_no_required' => 'Số chứng từ không được để trống.',
            'item_code_required' => 'Mã hàng không được để trống.',
            'item_name_required' => 'Tên hàng không được để trống.',
        ],
        'quotation_request' => [
            'expired_required' => 'Vui lòng chọn ngày hiệu lực.',
            'expired_before_request' => 'Ngày hiệu lực không được nhỏ hơn ngày yêu cầu.',
            'expired_after_rfq' => 'Ngày hiệu lực báo giá không được lớn hơn ngày hiệu lực của yêu cầu báo giá.',
            'expired_in_past' => 'Ngày hiệu lực không được là ngày trong quá khứ.',
            'cancel_reason_required' => 'Vui lòng nhập lý do hủy yêu cầu báo giá.',
            'item_code_required' => 'Vui lòng chọn mã hàng.',
            'estimated_quotation_date_required' => 'Vui lòng chọn ngày cần báo giá.',
            'estimated_quotation_date_out_of_range' => 'Ngày cần báo giá phải nằm trong khoảng :min đến :max.',
            'quotation_item_update_fields_required' => 'Vui lòng cung cấp mã hàng hoặc ngày cần báo giá để cập nhật.',
        ],
        'quotation_review' => [
            'cancel_reason_required' => 'Vui lòng nhập lý do hủy phiếu.',
            'reject_reason_required' => 'Vui lòng nhập lý do từ chối dòng hàng.',
            'selection_reason_required' => 'Vui lòng nhập lý do chọn NCC khác đề xuất của hệ thống.',
        ],
        'profile' => [
            'image_invalid' => 'Ảnh phải là JPEG, PNG, GIF hoặc WebP.',
        ],
    ],

];
