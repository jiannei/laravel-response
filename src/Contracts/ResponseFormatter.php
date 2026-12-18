<?php

namespace Jiannei\Response\Laravel\Contracts;

use BackedEnum;
use Illuminate\Http\JsonResponse;
use Jiannei\Response\Laravel\Enums\HttpStatus;

interface ResponseFormatter
{
    /** @param array<string, mixed>|object|null $error */
    public function make(
        mixed $data = null,
        string $message = '',
        int|BackedEnum $code = HttpStatus::HTTP_OK,
        array|object|null $error = null,
    ): JsonResponse;
}
