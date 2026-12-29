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

    'accepted' => 'The :attribute field must be accepted.',
    'accepted_if' => 'The :attribute field must be accepted when :other is :value.',
    'active_url' => 'The :attribute field must be a valid URL.',
    'after' => 'The :attribute field must be a date after :date.',
    'after_or_equal' => 'The :attribute field must be a date after or equal to :date.',
    'alpha' => 'The :attribute field must only contain letters.',
    'alpha_dash' => 'The :attribute field must only contain letters, numbers, dashes, and underscores.',
    'alpha_num' => 'The :attribute field must only contain letters and numbers.',
    'any_of' => 'The :attribute field is invalid.',
    'array' => 'The :attribute field must be an array.',
    'ascii' => 'The :attribute field must only contain single-byte alphanumeric characters and symbols.',
    'before' => 'The :attribute field must be a date before :date.',
    'before_or_equal' => 'The :attribute field must be a date before or equal to :date.',
    'between' => [
        'array' => 'The :attribute field must have between :min and :max items.',
        'file' => 'The :attribute field must be between :min and :max kilobytes.',
        'numeric' => 'The :attribute field must be between :min and :max.',
        'string' => 'The :attribute field must be between :min and :max characters.',
    ],
    'boolean' => 'The :attribute field must be true or false.',
    'can' => 'The :attribute field contains an unauthorized value.',
    'confirmed' => 'The :attribute field confirmation does not match.',
    'contains' => 'The :attribute field is missing a required value.',
    'current_password' => 'The password is incorrect.',
    'date' => 'The :attribute field must be a valid date.',
    'date_equals' => 'The :attribute field must be a date equal to :date.',
    'date_format' => 'The :attribute field must match the format :format.',
    'decimal' => 'The :attribute field must have :decimal decimal places.',
    'declined' => 'The :attribute field must be declined.',
    'declined_if' => 'The :attribute field must be declined when :other is :value.',
    'different' => 'The :attribute field and :other must be different.',
    'digits' => 'The :attribute field must be :digits digits.',
    'digits_between' => 'The :attribute field must be between :min and :max digits.',
    'dimensions' => 'The :attribute field has invalid image dimensions.',
    'distinct' => 'The :attribute field has a duplicate value.',
    'doesnt_contain' => 'The :attribute field must not contain any of the following: :values.',
    'doesnt_end_with' => 'The :attribute field must not end with one of the following: :values.',
    'doesnt_start_with' => 'The :attribute field must not start with one of the following: :values.',
    'email' => 'The :attribute field must be a valid email address.',
    'encoding' => 'The :attribute field must be encoded in :encoding.',
    'ends_with' => 'The :attribute field must end with one of the following: :values.',
    'enum' => 'The selected :attribute is invalid.',
    'exists' => 'The selected :attribute is invalid.',
    'extensions' => 'The :attribute field must have one of the following extensions: :values.',
    'file' => 'The :attribute field must be a file.',
    'filled' => 'The :attribute field must have a value.',
    'gt' => [
        'array' => 'The :attribute field must have more than :value items.',
        'file' => 'The :attribute field must be greater than :value kilobytes.',
        'numeric' => 'The :attribute field must be greater than :value.',
        'string' => 'The :attribute field must be greater than :value characters.',
    ],
    'gte' => [
        'array' => 'The :attribute field must have :value items or more.',
        'file' => 'The :attribute field must be greater than or equal to :value kilobytes.',
        'numeric' => 'The :attribute field must be greater than or equal to :value.',
        'string' => 'The :attribute field must be greater than or equal to :value characters.',
    ],
    'hex_color' => 'The :attribute field must be a valid hexadecimal color.',
    'image' => 'The :attribute field must be an image.',
    'in' => 'The selected :attribute is invalid.',
    'in_array' => 'The :attribute field must exist in :other.',
    'in_array_keys' => 'The :attribute field must contain at least one of the following keys: :values.',
    'integer' => 'The :attribute field must be an integer.',
    'ip' => 'The :attribute field must be a valid IP address.',
    'ipv4' => 'The :attribute field must be a valid IPv4 address.',
    'ipv6' => 'The :attribute field must be a valid IPv6 address.',
    'json' => 'The :attribute field must be a valid JSON string.',
    'list' => 'The :attribute field must be a list.',
    'lowercase' => 'The :attribute field must be lowercase.',
    'lt' => [
        'array' => 'The :attribute field must have less than :value items.',
        'file' => 'The :attribute field must be less than :value kilobytes.',
        'numeric' => 'The :attribute field must be less than :value.',
        'string' => 'The :attribute field must be less than :value characters.',
    ],
    'lte' => [
        'array' => 'The :attribute field must not have more than :value items.',
        'file' => 'The :attribute field must be less than or equal to :value kilobytes.',
        'numeric' => 'The :attribute field must be less than or equal to :value.',
        'string' => 'The :attribute field must be less than or equal to :value characters.',
    ],
    'mac_address' => 'The :attribute field must be a valid MAC address.',
    'max' => [
        'array' => 'The :attribute field must not have more than :max items.',
        'file' => 'The :attribute field must not be greater than :max kilobytes.',
        'numeric' => 'The :attribute field must not be greater than :max.',
        'string' => 'The :attribute field must not be greater than :max characters.',
    ],
    'max_digits' => 'The :attribute field must not have more than :max digits.',
    'mimes' => 'The :attribute field must be a file of type: :values.',
    'mimetypes' => 'The :attribute field must be a file of type: :values.',
    'min' => [
        'array' => 'The :attribute field must have at least :min items.',
        'file' => 'The :attribute field must be at least :min kilobytes.',
        'numeric' => 'The :attribute field must be at least :min.',
        'string' => 'The :attribute field must be at least :min characters.',
    ],
    'min_digits' => 'The :attribute field must have at least :min digits.',
    'missing' => 'The :attribute field must be missing.',
    'missing_if' => 'The :attribute field must be missing when :other is :value.',
    'missing_unless' => 'The :attribute field must be missing unless :other is :value.',
    'missing_with' => 'The :attribute field must be missing when :values is present.',
    'missing_with_all' => 'The :attribute field must be missing when :values are present.',
    'multiple_of' => 'The :attribute field must be a multiple of :value.',
    'not_in' => 'The selected :attribute is invalid.',
    'not_regex' => 'The :attribute field format is invalid.',
    'numeric' => 'The :attribute field must be a number.',
    'password' => [
        'letters' => 'The :attribute field must contain at least one letter.',
        'mixed' => 'The :attribute field must contain at least one uppercase and one lowercase letter.',
        'numbers' => 'The :attribute field must contain at least one number.',
        'symbols' => 'The :attribute field must contain at least one symbol.',
        'uncompromised' => 'The given :attribute has appeared in a data leak. Please choose a different :attribute.',
    ],
    'present' => 'The :attribute field must be present.',
    'present_if' => 'The :attribute field must be present when :other is :value.',
    'present_unless' => 'The :attribute field must be present unless :other is :value.',
    'present_with' => 'The :attribute field must be present when :values is present.',
    'present_with_all' => 'The :attribute field must be present when :values are present.',
    'prohibited' => 'The :attribute field is prohibited.',
    'prohibited_if' => 'The :attribute field is prohibited when :other is :value.',
    'prohibited_if_accepted' => 'The :attribute field is prohibited when :other is accepted.',
    'prohibited_if_declined' => 'The :attribute field is prohibited when :other is declined.',
    'prohibited_unless' => 'The :attribute field is prohibited unless :other is in :values.',
    'prohibits' => 'The :attribute field prohibits :other from being present.',
    'regex' => 'The :attribute field format is invalid.',
    'required' => 'The :attribute field is required.',
    'required_array_keys' => 'The :attribute field must contain entries for: :values.',
    'required_if' => 'The :attribute field is required when :other is :value.',
    'required_if_accepted' => 'The :attribute field is required when :other is accepted.',
    'required_if_declined' => 'The :attribute field is required when :other is declined.',
    'required_unless' => 'The :attribute field is required unless :other is in :values.',
    'required_with' => 'The :attribute field is required when :values is present.',
    'required_with_all' => 'The :attribute field is required when :values are present.',
    'required_without' => 'The :attribute field is required when :values is not present.',
    'required_without_all' => 'The :attribute field is required when none of :values are present.',
    'same' => 'The :attribute field must match :other.',
    'size' => [
        'array' => 'The :attribute field must contain :size items.',
        'file' => 'The :attribute field must be :size kilobytes.',
        'numeric' => 'The :attribute field must be :size.',
        'string' => 'The :attribute field must be :size characters.',
    ],
    'starts_with' => 'The :attribute field must start with one of the following: :values.',
    'string' => 'The :attribute field must be a string.',
    'timezone' => 'The :attribute field must be a valid timezone.',
    'unique' => 'The :attribute has already been taken.',
    'uploaded' => 'The :attribute failed to upload.',
    'uppercase' => 'The :attribute field must be uppercase.',
    'url' => 'The :attribute field must be a valid URL.',
    'ulid' => 'The :attribute field must be a valid ULID.',
    'uuid' => 'The :attribute field must be a valid UUID.',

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

    'internal_bravo_username' => 'This login name (:username) has not been created in Bravo yet.',
    'username_format' => 'The :attribute must be 3–100 characters, start with a letter or number, and may only contain letters, numbers, dots, hyphens, and underscores.',
    'username_internal_format' => 'The :attribute must be 3–100 characters with no spaces.',
    'phone_format' => 'The :attribute must be a valid phone number (VN: 10–11 digits starting with 0; international: + followed by 7–15 digits).',

    /*
    |--------------------------------------------------------------------------
    | Attribute labels — unique field keys only.
    | Shared keys (name, id, …): map in FormRequest::attributes() via
    | validation.attr.<domain>.* below.
    |--------------------------------------------------------------------------
    */
    'attributes' => [
        'username' => 'username',
        'password' => 'password',
        'current_password' => 'current password',
        'new_password' => 'new password',
        'new_password_confirmation' => 'new password confirmation',
        'email' => 'email',
        'type' => 'account type',
        'language' => 'language',
        'tel' => 'phone number',
        'gender' => 'gender',
        'birthday' => 'birthday',
        'address' => 'address',
        'customer_id' => 'supplier id',
        'totp_code' => 'authenticator code',
        'device_label' => 'device',
        'remember_me' => 'remember me',
        'refresh_token' => 'refresh token',
        'token' => 'token',
        'start_date' => 'start date',
        'end_date' => 'end date',
        'per_page' => 'per page',
        'item_group_codes' => 'item groups',
        'manufacturer_codes' => 'manufacturers',
        'expired_date' => 'expiry date',
        'person_in_charge_user_id' => 'person in charge',
        'currency_code' => 'currency',
        'currency_rate' => 'exchange rate',
        'cancel_reason' => 'cancel reason',
        'file' => 'Excel file',
    ],

    'attr' => [
        'inventory' => [
            'warehouse_code' => 'warehouse code',
            'warehouse_name' => 'warehouse name',
            'address' => 'address',
            'lookup_type_code' => 'lookup group',
            'lookup_code' => 'value code',
            'name_vi' => 'Vietnamese name',
            'name_en' => 'English name',
            'sort_order' => 'sort order',
            'is_active' => 'active status',
            'lookup_code_format' => 'The value code may only contain lowercase letters without accents, digits and underscores (e.g. in_date).',
        ],
        'profile' => [
            'name' => 'full name',
            'image' => 'profile image',
        ],
        'currency' => [
            'name' => 'currency name',
            'name_english' => 'currency name (English)',
            'subunit' => 'subunit name',
            'subunit_english' => 'subunit name (English)',
            'code' => 'currency code',
        ],
        'purchase_order' => [
            'doc_no' => 'number',
            'doc_date' => 'date',
            'currency_code' => 'currency',
            'exchange_rate' => 'exchange rate',
            'order_type_id' => 'order type',
            'customer_id' => 'supplier',
            'address' => 'address',
            'description' => 'content',
            'delivery_location' => 'delivery location',
            'link_file' => 'attachment link',
            'purchase_type' => 'purchase type',
            'internal_unit_id' => 'internal unit',
            'handover_date' => 'delivery/acceptance date',
            'items' => 'order lines',
            'items.*.item_id' => 'item code',
            'items.*.item_name' => 'item name',
            'items.*.unit' => 'unit',
            'items.*.specifications' => 'specifications',
            'items.*.estimated_time_delivery' => 'estimated delivery',
            'items.*.quantity' => 'quantity',
            'items.*.unit_cost' => 'unit price',
            'items.*.product_id' => 'project',
            'items.*.remark' => 'remark',
            'payments.*.description' => 'payment description',
            'payments.*.payment_percent' => 'payment percent',
            'payments.*.estimated_payment_date' => 'estimated payment date',
        ],
        'request_inquiry' => [
            'customer_id' => 'customer',
            'description' => 'description',
            'dept_id' => 'department',
            'pur_employee_id' => 'purchase officer',
            'employee_id' => 'request creator',
            'address' => 'address',
            'port_of_loading' => 'delivery location',
            'doc_no' => 'document number',
            'doc_date' => 'document date',
            'doc_status' => 'status',
            'items' => 'product lines',
            'item_id' => 'item',
            'quantity9' => 'quantity',
        ],
        'quotation_request' => [
            'id' => 'quotation request id',
            'expired_date' => 'valid-until date',
            'cancel_reason' => 'cancel reason',
            'item_ids' => 'product line ids',
            'item_id' => 'product line',
        ],
        'supplier_portal' => [
            'currency_rate' => 'exchange rate',
            'payment_terms_note' => 'payment terms',
            'no_quote_reason' => 'no-quote reason',
        ],
        'purchase_goods_price' => [
            'file' => 'Excel file',
            'doc_date' => 'document date',
            'doc_no' => 'document number',
            'item_code' => 'item code',
            'item_name' => 'item name',
        ],
        'quotation_review' => [
            'cancel_reason' => 'cancel reason',
            'reject_reason' => 'reject reason',
            'selection_reason' => 'supplier selection reason',
            'criteria_ids' => 'criteria',
            'criterion_name' => 'criterion name',
            'criterion_prompt' => 'criterion prompt',
        ],
        'access_control' => [
            'department_id' => 'department',
            'job_position_id' => 'job position',
            'user_id' => 'user',
            'module_ids' => 'modules',
            'function_ids' => 'functions',
        ],
    ],

    'fields' => [
        'supplier_portal' => [
            'currency_rate_required' => 'Please enter an exchange rate.',
            'currency_rate_invalid' => 'The exchange rate is invalid.',
            'currency_rate_min' => 'The exchange rate must be greater than 0.',
            'payment_terms_note_too_long' => 'The description and payment terms are :over characters too long. Please shorten them.',
            'no_quote_reason_required' => 'Please provide a reason for not quoting.',
            'quote_line_required' => 'Each quoted line must have quantity and unit price (or line amount).',
        ],
        'purchase_goods_price' => [
            'file_required' => 'Please select an Excel file.',
            'file_invalid' => 'The uploaded file is invalid.',
            'file_max' => 'The file must not exceed 50MB.',
            'file_mimes' => 'The file must be .xls or .xlsx.',
            'doc_date_required' => 'Document date is required.',
            'doc_date_invalid' => 'Document date format is invalid.',
            'doc_no_required' => 'Document number is required.',
            'item_code_required' => 'Item code is required.',
            'item_name_required' => 'Item name is required.',
        ],
        'quotation_request' => [
            'expired_required' => 'Please select a valid-until date.',
            'expired_before_request' => 'The valid-until date cannot be earlier than the request date.',
            'expired_after_rfq' => 'The quotation valid-until date cannot be later than the RFQ valid-until date.',
            'expired_in_past' => 'The valid-until date cannot be in the past.',
            'cancel_reason_required' => 'Please enter a reason for cancelling the quotation request.',
            'item_code_required' => 'Please select an item code.',
            'estimated_quotation_date_required' => 'Please select an estimated quotation date.',
            'estimated_quotation_date_out_of_range' => 'The estimated quotation date must be between :min and :max.',
            'quotation_item_update_fields_required' => 'Please provide an item code or an estimated quotation date to update.',
        ],
        'quotation_review' => [
            'cancel_reason_required' => 'Please enter a cancel reason.',
            'reject_reason_required' => 'Please enter a reject reason for the line.',
            'selection_reason_required' => 'Please enter a reason when selecting a supplier other than the system suggestion.',
        ],
        'profile' => [
            'image_invalid' => 'The image must be JPEG, PNG, GIF, or WebP.',
        ],
    ],

];
