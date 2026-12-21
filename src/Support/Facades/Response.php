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

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Facade as IlluminateFacade;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * @method static JsonResponse accepted(mixed $data = null, string $message = '', string $location = '')
 * @method static JsonResponse created(mixed $data = null, string $message = '', string $location = '')
 * @method static JsonResponse noContent()
 * @method static JsonResponse localize(int|\BackedEnum $code = HttpResponse::HTTP_OK)
 * @method static JsonResponse ok(string $message = '', int|\BackedEnum $code = HttpResponse::HTTP_OK)
 * @method static JsonResponse success(mixed $data = null, string $message = '', int|\BackedEnum $code = HttpResponse::HTTP_OK)
 * @method static JsonResponse errorBadRequest(string $message = '')
 * @method static JsonResponse errorUnauthorized(string $message = '')
 * @method static JsonResponse errorForbidden(string $message = '')
 * @method static JsonResponse errorNotFound(string $message = '')
 * @method static JsonResponse errorMethodNotAllowed(string $message = '')
 * @method static JsonResponse errorInternal(string $message = '')
 * @method static JsonResponse fail(string $message = '', int|\BackedEnum $code = HttpResponse::HTTP_INTERNAL_SERVER_ERROR, array<string, mixed>|object|null $errors = null)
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
