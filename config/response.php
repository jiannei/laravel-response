<?php

return [
    // Keep the HTTP status derived from the business code, or use 200 or 500 for all failures.
    'error_code' => false,

    // Set to false to keep the application's exception handler.
    'exception_handler' => true,

    // Exact exception classes take priority over 4xx/5xx status codes.
    // Map to an error enum, a 4xx/5xx status, or false for Laravel's default response.
    'exceptions' => [
        // \DomainException::class => 409,
        // 422 => \App\Enums\ResponseEnum::VALIDATION_FAILED,
        // 403 => false,
    ],

    // Set show to false to hide a field without changing its alias.
    // Visible aliases must be unique at each level.
    'format' => [
        'status' => ['alias' => 'status', 'show' => true],
        'code' => ['alias' => 'code', 'show' => true],
        'message' => ['alias' => 'message', 'show' => true],
        'data' => [
            'alias' => 'data',
            'show' => true,
            // Only resource collections and paginators use these fields.
            'fields' => [
                'data' => ['alias' => 'data', 'show' => true],
                'meta' => ['alias' => 'meta', 'show' => true],
            ],
        ],
        'error' => ['alias' => 'error', 'show' => true],
    ],
];
