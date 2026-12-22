<?php

return [
    // Keep the original HTTP status, or send 200 or 500 for all failures without changing the JSON body.
    'error_http_status' => false,

    // Set to false to keep the application's exception handler.
    'exception_handler' => true,

    // Match the exact exception class first, then the original 4xx or 5xx status.
    // Each rule sets http_status, an integer-backed enum code, or both.
    'exceptions' => [
        // \DomainException::class => ['http_status' => 409, 'code' => \App\Enums\ResponseEnum::CONFLICT],
        // 422 => ['code' => \App\Enums\ResponseEnum::VALIDATION_FAILED],
    ],

    // All fields are visible by default. Only configure fields you want to change.
    'format' => [
        // 'status' => ['show' => false],
        // 'message' => ['alias' => 'msg'],
        // 'data' => ['fields' => ['data' => ['alias' => 'items']]],
    ],
];
