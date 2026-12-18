<?php

return [
    // Keep the HTTP status derived from the business code, or force failures to 200 or 500.
    'error_code' => false,

    // Numeric translation key prefix. Enum cases first use enums.<class>.<case>.
    'locale' => 'response',

    // Set to false to keep the application's exception handler.
    'exception_handler' => true,

    // Map exception classes or interfaces to 4xx/5xx enums, or false for Laravel's handling.
    'exception' => [],

    // Use true to keep a field, false to hide it, or a non-numeric name without dots.
    // Configure status, code, message, data and error here, and list fields separately.
    'format' => [
        'error' => (bool) env('APP_DEBUG', false),
        // 'list' => ['data' => 'items', 'meta' => 'info'],
    ],
];
