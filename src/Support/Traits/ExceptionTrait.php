<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Support\Traits;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Support\Format;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * @phpstan-require-extends Handler
 */
trait ExceptionTrait
{
    /**
     * Custom normal exception response.
     *
     * @param $request
     * @param Throwable $e
     * @return JsonResponse
     */
    protected function prepareJsonResponse($request, Throwable $e): JsonResponse
    {
        $rule = $this->exceptionRule($e);

        if ($rule === false) {
            return parent::prepareJsonResponse($request, $e);
        }

        return match (true) {
            $e instanceof ValidationException => $this->formatValidationException($e, $rule),
            $e instanceof AuthenticationException => $this->formatAuthenticationException($e, $rule),
            default => $this->formatThrowable($e, $rule),
        };
    }

    /**
     * Custom failed validation response for Laravel.
     *
     * @param $request
     * @param ValidationException $exception
     * @return JsonResponse
     */
    protected function invalidJson($request, ValidationException $exception): JsonResponse
    {
        $rule = $this->exceptionRule($exception);

        return $rule === false
            ? parent::invalidJson($request, $exception)
            : $this->formatValidationException($exception, $rule);
    }

    /**
     * Custom failed authentication response for Laravel.
     *
     * @param $request
     * @param AuthenticationException $exception
     * @return RedirectResponse|JsonResponse|Response
     */
    protected function unauthenticated($request, AuthenticationException $exception): Response|JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return parent::unauthenticated($request, $exception);
        }

        $rule = $this->exceptionRule($exception);

        return $rule === false
            ? parent::unauthenticated($request, $exception)
            : $this->formatAuthenticationException($exception, $rule);
    }

    /**
     * Resolve the configured rule for an exception class.
     *
     * Returns false when the exception is explicitly opted out, an array when a
     * rule exists, and an empty array when there is no rule.
     *
     * @return array<string, mixed>|false
     */
    protected function exceptionRule(Throwable $e): array|false
    {
        $rules = config('response.exception', []);
        $class = get_class($e);

        if (! is_array($rules) || ! array_key_exists($class, $rules)) {
            return [];
        }

        $rule = $rules[$class];

        return $rule === false ? false : (is_array($rule) ? $rule : []);
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    protected function formatValidationException(ValidationException $e, array $rule): JsonResponse
    {
        return $this->buildExceptionResponse(
            code: (int) ($rule['code'] ?? 422),
            message: (string) ($rule['message'] ?? $e->validator->errors()->first()),
            error: $rule['error'] ?? $e->errors(),
            header: is_array($rule['header'] ?? null) ? $rule['header'] : [],
            options: $rule['options'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    protected function formatAuthenticationException(AuthenticationException $e, array $rule): JsonResponse
    {
        return $this->buildExceptionResponse(
            code: (int) ($rule['code'] ?? 401),
            message: (string) ($rule['message'] ?? $e->getMessage()),
            error: $rule['error'] ?? null,
            header: is_array($rule['header'] ?? null) ? $rule['header'] : [],
            options: $rule['options'] ?? null,
        );
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    protected function formatThrowable(Throwable $e, array $rule): JsonResponse
    {
        $http = $e instanceof HttpExceptionInterface;

        return $this->buildExceptionResponse(
            code: (int) ($rule['code'] ?? ($http ? $e->getStatusCode() : 500)),
            message: (string) ($rule['message'] ?? ($http ? $e->getMessage() : 'Server Error')),
            error: $rule['error'] ?? $this->convertExceptionToArray($e),
            header: is_array($rule['header'] ?? null)
                ? $rule['header']
                : ($http ? $e->getHeaders() : []),
            options: $rule['options'] ?? null,
        );
    }

    /**
     * Build the JSON response for an exception.
     *
     * @param  array<string, mixed>  $header
     */
    protected function buildExceptionResponse(
        int $code,
        string $message,
        mixed $error,
        array $header = [],
        mixed $options = null,
    ): JsonResponse {
        $error = is_array($error) || is_object($error) ? $error : null;

        /** @var Format $format */
        $format = app(Format::class);

        $response = $format->make(message: $message, code: $code, error: $error)
            ->withHeaders($header);

        return is_int($options) ? $response->setEncodingOptions($options) : $response;
    }
}
