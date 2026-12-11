<?php

return [
    'scanner' => (string) env('UPLOAD_SCANNER_PATH', 'clamscan'),
    'scan_timeout' => max(1, (int) env('UPLOAD_SCAN_TIMEOUT', 120)),
];
