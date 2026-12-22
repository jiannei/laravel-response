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
use InvalidArgumentException;
use Jiannei\Response\Laravel\Http\JsonResponse;
use Jiannei\Response\Laravel\Support\Format;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class Response
{
    public function __construct(private readonly Format $formatter) {}

    public function success(
        mixed $data = null,
        string $message = '',
        ?BackedEnum $code = null,
        int $httpStatus = HttpResponse::HTTP_OK,
    ): JsonResponse {
        if ($httpStatus < 200 || $httpStatus >= 300) {
            throw new InvalidArgumentException('success() requires a 2xx HTTP status.');
        }

        return $this->formatter->format($httpStatus, $code, $data, $message);
    }

    /** @param array<string, mixed>|object|null $errors */
    public function fail(
        string $message = '',
        ?BackedEnum $code = null,
        array|object|null $errors = null,
        int $httpStatus = HttpResponse::HTTP_INTERNAL_SERVER_ERROR,
    ): JsonResponse {
        if ($httpStatus < 400 || $httpStatus >= 600) {
            throw new InvalidArgumentException('fail() requires a 4xx or 5xx HTTP status.');
        }

        return $this->formatter->format($httpStatus, $code, null, $message, $errors);
    }

    public function ok(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->success(null, $message, $code);
    }

    public function created(
        mixed $data = null,
        string $message = '',
        string $location = '',
        ?BackedEnum $code = null,
    ): JsonResponse {
        return $this->withLocation($this->success($data, $message, $code, HttpResponse::HTTP_CREATED), $location);
    }

    public function accepted(
        mixed $data = null,
        string $message = '',
        string $location = '',
        ?BackedEnum $code = null,
    ): JsonResponse {
        return $this->withLocation($this->success($data, $message, $code, HttpResponse::HTTP_ACCEPTED), $location);
    }

    private function withLocation(JsonResponse $response, string $location): JsonResponse
    {
        return $location === '' ? $response : $response->header('Location', $location);
    }

    public function noContent(): JsonResponse
    {
        return (new JsonResponse(status: HttpResponse::HTTP_NO_CONTENT))->setContent('');
    }

    public function errorBadRequest(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_BAD_REQUEST);
    }

    public function errorUnauthorized(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_UNAUTHORIZED);
    }

    public function errorForbidden(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_FORBIDDEN);
    }

    public function errorNotFound(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_NOT_FOUND);
    }

    public function errorMethodNotAllowed(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_METHOD_NOT_ALLOWED);
    }

    public function errorConflict(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_CONFLICT);
    }

    /** @param array<string, mixed>|object|null $errors */
    public function errorUnprocessableEntity(
        string $message = '',
        ?BackedEnum $code = null,
        array|object|null $errors = null,
    ): JsonResponse {
        return $this->fail($message, $code, $errors, HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function errorTooManyRequests(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_TOO_MANY_REQUESTS);
    }

    public function errorInternal(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_INTERNAL_SERVER_ERROR);
    }

    public function errorServiceUnavailable(string $message = '', ?BackedEnum $code = null): JsonResponse
    {
        return $this->fail($message, $code, httpStatus: HttpResponse::HTTP_SERVICE_UNAVAILABLE);
    }
}
