<?php

use App\Models\User;

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    | App-bound PAT abilities on routes with middleware app.bound:*.
    | Token issue/refresh lives on Auth; Procurement only enforces ability names.
    */
    'tokens' => [
        'enforce_app_bound' => true,
    ],

    /*
    | Giây lưu phòng ban, chức vụ và quyền của user giữa các request (InternalAuthorizationService).
    | Đổi quyền trong app xóa cache ngay; đổi phòng ban/chức vụ trên Bravo trễ tối đa bằng giá trị này. 0 = tắt.
    */
    'authz_cache_seconds' => 300,

    /*
    | Internal authorization codes (module / function)
    */
    'authz' => [
        'MODULE_REQUEST_INQUIRY' => 'REQUEST_INQUIRY',
        'MODULE_REQUEST_PURCHASE' => 'REQUEST_PURCHASE',
        'MODULE_REQUEST_PURCHASE_EXCEPTION' => 'REQUEST_PURCHASE_EXCEPTION',
        'MODULE_PURCHASE_ORDER' => 'PURCHASE_ORDER',
        'MODULE_QUOTATION_REQUEST' => 'QUOTATION_REQUEST',
        'MODULE_QUOTATION' => 'QUOTATION',
        'MODULE_QUOTATION_REVIEW' => 'QUOTATION_REVIEW',
        'MODULE_SUPPLIER' => 'SUPPLIER',
        'MODULE_CURRENCY' => 'CURRENCY',
        'MODULE_PURCHASE_GOODS_PRICE' => 'PURCHASE_GOODS_PRICE',
        'MODULE_INTERNAL_USER' => 'INTERNAL_USER',
        'MODULE_OTHER_USER' => 'OTHER_USER',
        'MODULE_ACCESS_CONTROL' => 'ACCESS_CONTROL',
        'MODULE_IMAGE_POSITION' => 'IMAGE_POSITION',
        'MODULE_INVENTORY_DASHBOARD' => 'INVENTORY_DASHBOARD',
        'MODULE_INVENTORY_SESSION' => 'INVENTORY_SESSION',
        'MODULE_INVENTORY_REPORT' => 'INVENTORY_REPORT',
        'MODULE_INVENTORY_CATALOG' => 'INVENTORY_CATALOG',

        'FN_VIEW' => 'VIEW',
        'FN_CREATE' => 'CREATE',
        'FN_UPDATE' => 'UPDATE',
        'FN_DELETE' => 'DELETE',
        'FN_SEND' => 'SEND',
        'FN_COMPLETE' => 'COMPLETE',
        'FN_FORCE_COMPLETE' => 'FORCE_COMPLETE',
        'FN_CANCEL' => 'CANCEL',
        'FN_EXTEND' => 'EXTEND',
        'FN_ADD_LINE' => 'ADD_LINE',
        'FN_DELETE_LINE' => 'DELETE_LINE',
        'FN_CANCEL_LINE' => 'CANCEL_LINE',
        'FN_CANCEL_QUOTATION' => 'CANCEL_QUOTATION',
        'FN_RETURN' => 'RETURN',
        'FN_RUN_EVALUATION' => 'RUN_EVALUATION',
        'FN_SUBMIT' => 'SUBMIT',
        'FN_APPROVE' => 'APPROVE',
        'FN_REJECT' => 'REJECT',
        'FN_MANAGE_SKILL' => 'MANAGE_SKILL',
        'FN_USER_VIEW' => 'USER_VIEW',
        'FN_USER_CREATE' => 'USER_CREATE',
        'FN_USER_UPDATE' => 'USER_UPDATE',
        'FN_USER_DELETE' => 'USER_DELETE',
        'FN_IMPORT' => 'IMPORT',
        'FN_VIEW_IMPORT_STATUS' => 'VIEW_IMPORT_STATUS',
        'FN_VIEW_IMPORT_ERRORS' => 'VIEW_IMPORT_ERRORS',
        'FN_DOWNLOAD_ORIGINAL' => 'DOWNLOAD_ORIGINAL',
        'FN_PROMOTE' => 'PROMOTE',
        'FN_EXPORT' => 'EXPORT',
        'FN_MANAGE_MEMBERS' => 'MANAGE_MEMBERS',
        'FN_START' => 'START',
        'FN_COUNT' => 'COUNT',
        'FN_VIEW_BOOK_QUANTITY' => 'VIEW_BOOK_QUANTITY',
        'FN_UPDATE_BOOK_QUANTITY' => 'UPDATE_BOOK_QUANTITY',
        'FN_IMPORT_BOOK_QUANTITY' => 'IMPORT_BOOK_QUANTITY',
        'FN_EXPORT_BOOK_QUANTITY' => 'EXPORT_BOOK_QUANTITY',
    ],

];
