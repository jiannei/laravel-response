<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel;

use BackedEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\JsonApi\AnonymousResourceCollection as JsonApiCollection;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use InvalidArgumentException;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Support\ResponseCode;

class Response
{
    public function __construct(private readonly ResponseFormatter $formatter) {}

    public function success(mixed $data = null, string $message = '', int|BackedEnum $code = 200): JsonResponse
    {
        if (ResponseCode::resolve($code)[2] !== 'success') {
            throw new InvalidArgumentException('success() and ok() require a success business code.');
        }

        return $this->formatter->make($data, $message, $code);
    }

    /** @param array<string, mixed>|object|null $errors */
    public function fail(string $message = '', int|BackedEnum $code = 500, array|object|null $errors = null): JsonResponse
    {
        if (ResponseCode::resolve($code)[2] === 'success') {
            throw new InvalidArgumentException('fail() requires a 4xx or 5xx business code.');
        }

        return $this->formatter->make(null, $message, $code, $errors);
    }

    public function ok(string $message = '', int|BackedEnum $code = 200): JsonResponse
    {
        return $this->success(null, $message, $code);
    }

    public function localize(int|BackedEnum $code = 200): JsonResponse
    {
        return $this->formatter->make(null, '', $code);
    }

    public function created(mixed $data = null, string $message = '', string $location = ''): JsonResponse
    {
        return $this->withLocation($data, $message, 201, $location);
    }

    public function accepted(mixed $data = null, string $message = '', string $location = ''): JsonResponse
    {
        return $this->withLocation($data, $message, 202, $location);
    }

    private function withLocation(mixed $data, string $message, int $status, string $location): JsonResponse
    {
        $response = $this->formatter->make($data, $message, $status);

        // Native JSON:API documents bypass the formatter's business code.
        if ($data instanceof JsonApiResource || $data instanceof JsonApiCollection) {
            $response->setStatusCode($status);
        }

        return $location === '' ? $response : $response->header('Location', $location);
    }

    public function noContent(): JsonResponse
    {
        return (new JsonResponse(status: 204))->setContent('');
    }

    public function errorBadRequest(string $message = ''): JsonResponse
    {
        return $this->fail($message, 400);
    }

    public function errorUnauthorized(string $message = ''): JsonResponse
    {
        return $this->fail($message, 401);
    }

    public function errorForbidden(string $message = ''): JsonResponse
    {
        return $this->fail($message, 403);
    }

    public function errorNotFound(string $message = ''): JsonResponse
    {
        return $this->fail($message, 404);
    }

    public function errorMethodNotAllowed(string $message = ''): JsonResponse
    {
        return $this->fail($message, 405);
    }

    public function errorInternal(string $message = ''): JsonResponse
    {
        return $this->fail($message, 500);
    }
}
