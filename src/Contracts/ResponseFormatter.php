<?php

namespace Jiannei\Response\Laravel\Contracts;

use BackedEnum;
use Illuminate\Http\JsonResponse;

interface ResponseFormatter
{
    /** @param array<string, mixed>|object|null $error */
    public function make(
        mixed $data = null,
        string $message = '',
        int|BackedEnum $code = 200,
        array|object|null $error = null,
    ): JsonResponse;
}
