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
use Jiannei\Response\Laravel\Enums\HttpStatus;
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
            return $this->exceptionResponse($exception)
                ?? response()->json(['message' => $exception->getMessage()], HttpStatus::HTTP_UNAUTHORIZED->value);
        }

        $redirect = $exception->redirectTo($request);

        return $redirect ? redirect()->guest($redirect) : response()->noContent(HttpStatus::HTTP_UNAUTHORIZED->value);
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
        $code = match (true) {
            $e instanceof ValidationException => $e->status,
            $e instanceof AuthenticationException => HttpStatus::HTTP_UNAUTHORIZED->value,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value,
        };

        // Check both statuses before reading any exception messages or validation errors.
        if (! Config::get('app.debug') && $this->shouldHideException($e, $code, $rule)) {
            return [$code, '', null];
        }

        $fields = ResponseFields::aliases();
        $useMessage = $rule === null && isset($fields['message']);
        $showError = isset($fields['error']);

        if ($e instanceof ValidationException) {
            return [
                $code,
                $useMessage ? (string) $e->validator->errors()->first() : '',
                $showError ? $e->errors() : null,
            ];
        }

        if ($e instanceof AuthenticationException) {
            return [$code, $useMessage ? $e->getMessage() : '', null];
        }

        $message = $useMessage && $e instanceof HttpExceptionInterface && $code !== HttpStatus::HTTP_NOT_FOUND->value
            ? $e->getMessage()
            : '';

        return [$code, $message, $showError ? $this->convertExceptionToArray($e) : null];
    }

    private function shouldHideException(Throwable $e, int $code, ?BackedEnum $rule): bool
    {
        if (ResponseCode::isServerError($code)) {
            return true;
        }

        $mappedCode = null;
        if ($rule !== null) {
            [, $mappedCode, $status] = ResponseCode::resolve($rule);
            if ($status === 'fail') {
                return true;
            }
        }

        return $e instanceof HttpExceptionInterface
            && in_array(HttpStatus::HTTP_NOT_FOUND->value, [$code, $mappedCode], true);
    }
}
