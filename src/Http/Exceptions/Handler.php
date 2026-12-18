<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Http\Exceptions;

use BackedEnum;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as LaravelHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Support\ExceptionRuleResolver;
use Jiannei\Response\Laravel\Support\ResponseCode;
use Jiannei\Response\Laravel\Support\ResponseFields;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use WeakMap;

class Handler extends LaravelHandler
{
    private const BODY_HEADERS = ['Content-Type', 'Content-Length', 'Content-Encoding', 'Transfer-Encoding', 'ETag'];

    /** @var WeakMap<Throwable, Throwable> */
    private WeakMap $originalExceptions;

    /**
     * Track only conversions performed by Laravel. An arbitrary previous
     * exception must never select a different response rule.
     */
    #[\Override]
    protected function prepareException(Throwable $e): Throwable
    {
        $prepared = parent::prepareException($e);

        if ($prepared === $e) {
            return $e;
        }

        if (! isset($this->originalExceptions)) {
            $this->originalExceptions = new WeakMap;
        }

        $this->originalExceptions[$prepared] = $e;

        return $prepared;
    }

    #[\Override]
    protected function prepareJsonResponse($request, Throwable $e): JsonResponse
    {
        return $this->exceptionResponse($e) ?? parent::prepareJsonResponse($request, $e);
    }

    #[\Override]
    protected function invalidJson($request, ValidationException $exception): JsonResponse
    {
        return $this->exceptionResponse($exception) ?? parent::invalidJson($request, $exception);
    }

    #[\Override]
    protected function unauthenticated($request, AuthenticationException $exception): Response|JsonResponse|RedirectResponse
    {
        if ($this->shouldReturnJson($request, $exception)) {
            return $this->exceptionResponse($exception) ?? response()->json(['message' => $exception->getMessage()], 401);
        }

        $redirect = $exception->redirectTo($request);

        return $redirect ? redirect()->guest($redirect) : response()->noContent(401);
    }

    private function exceptionResponse(Throwable $e): ?JsonResponse
    {
        $rules = Config::get('response.exception');
        $rule = ExceptionRuleResolver::resolve($e, is_array($rules) ? $rules : [], $this->originalExceptions[$e] ?? null);

        if ($rule === false || ($rule === null && $e instanceof HttpExceptionInterface && intdiv($e->getStatusCode(), 100) === 3)) {
            return null;
        }

        [$code, $message, $error] = $this->exceptionDefaults($e, $rule);
        $response = app(ResponseFormatter::class)->make(null, $message, $rule ?? $code, $error);

        if ($e instanceof HttpExceptionInterface) {
            $headers = new HeaderBag($e->getHeaders());
            foreach (self::BODY_HEADERS as $name) {
                $headers->remove($name);
            }
            $response->withHeaders($headers);
        }

        return $response;
    }

    /** @return array{int, string, array<string, mixed>|null} */
    private function exceptionDefaults(Throwable $e, ?BackedEnum $rule): array
    {
        $fields = ResponseFields::aliases();
        $useMessage = $rule === null && isset($fields['message']);
        $showError = isset($fields['error']);

        if ($e instanceof ValidationException) {
            return [
                $e->status,
                $useMessage ? (string) $e->validator->errors()->first() : '',
                $showError ? $e->errors() : null,
            ];
        }

        if ($e instanceof AuthenticationException) {
            return [401, $useMessage ? $e->getMessage() : '', null];
        }

        $http = $e instanceof HttpExceptionInterface;
        $code = $http ? $e->getStatusCode() : 500;

        // Laravel can include the original HTTP message in the details even outside debug mode.
        if (! Config::get('app.debug') && (
            intdiv($code, 100) === 5 || ($rule !== null && ResponseCode::resolve($rule)[2] === 'fail')
        )) {
            return [$code, '', null];
        }

        $message = $useMessage && $http && $code !== 404 ? $e->getMessage() : '';

        return [$code, $message, $showError ? $this->convertExceptionToArray($e) : null];
    }
}
