<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Support\Facades;

use Illuminate\Support\Facades\Facade as IlluminateFacade;
use Jiannei\Response\Laravel\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * @method static JsonResponse success(mixed $data = null, string $message = '', ?\BackedEnum $code = null, int $httpStatus = HttpResponse::HTTP_OK)
 * @method static JsonResponse fail(string $message = '', ?\BackedEnum $code = null, array<string, mixed>|object|null $errors = null, int $httpStatus = HttpResponse::HTTP_INTERNAL_SERVER_ERROR)
 * @method static JsonResponse ok(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse created(mixed $data = null, string $message = '', string $location = '', ?\BackedEnum $code = null)
 * @method static JsonResponse accepted(mixed $data = null, string $message = '', string $location = '', ?\BackedEnum $code = null)
 * @method static JsonResponse noContent()
 * @method static JsonResponse errorBadRequest(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse errorUnauthorized(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse errorForbidden(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse errorNotFound(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse errorMethodNotAllowed(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse errorConflict(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse errorUnprocessableEntity(string $message = '', ?\BackedEnum $code = null, array<string, mixed>|object|null $errors = null)
 * @method static JsonResponse errorTooManyRequests(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse errorInternal(string $message = '', ?\BackedEnum $code = null)
 * @method static JsonResponse errorServiceUnavailable(string $message = '', ?\BackedEnum $code = null)
 *
 * @see \Jiannei\Response\Laravel\Response
 */
class Response extends IlluminateFacade
{
    protected static $cached = false;

    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return \Jiannei\Response\Laravel\Response::class;
    }
}
