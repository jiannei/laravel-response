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
use Illuminate\Http\JsonResponse as LaravelJsonResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Jiannei\Response\Laravel\Http\JsonResponse;
use Jiannei\Response\Laravel\Support\Format;
use ReflectionClass;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends LaravelHandler
{
    private const BODY_HEADERS = ['Content-Type', 'Content-Length', 'Content-Encoding', 'Transfer-Encoding'];

    #[\Override]
    protected function prepareJsonResponse(mixed $request, Throwable $e): LaravelJsonResponse
    {
        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;
        $response = $this->renderJson($e, $status);
        if ($response === null) {
            return parent::prepareJsonResponse($request, $e);
        }

        if ($e instanceof HttpExceptionInterface) {
            $headers = new HeaderBag($e->getHeaders());
            foreach (self::BODY_HEADERS as $name) {
                $headers->remove($name);
            }
            if ($status !== Response::HTTP_NOT_MODIFIED) {
                $headers->remove('ETag');
            }
            $response->withHeaders($headers);
        }

        return $response;
    }

    #[\Override]
    protected function invalidJson(mixed $request, ValidationException $exception): LaravelJsonResponse
    {
        return $this->renderJson($exception, $exception->status) ?? parent::invalidJson($request, $exception);
    }

    #[\Override]
    protected function unauthenticated(mixed $request, AuthenticationException $exception): Response
    {
        if ($this->shouldReturnJson($request, $exception)) {
            return $this->renderJson($exception, Response::HTTP_UNAUTHORIZED);
        }

        // Mirror Laravel's web branch without running the application's JSON callback twice.
        $redirectTo = $exception->redirectTo($request);

        return $redirectTo ? redirect()->guest($redirectTo) : response()->noContent(Response::HTTP_UNAUTHORIZED);
    }

    public static function validateConfig(): void
    {
        foreach (Config::array('response.exceptions', []) as $key => $rule) {
            if (is_int($key)) {
                if ($key < 400 || $key >= 600) {
                    throw new InvalidArgumentException("response.exceptions.{$key} must use a 4xx or 5xx HTTP status.");
                }
            } else {
                $class = class_exists($key) ? new ReflectionClass($key) : null;
                if (! $class?->isSubclassOf(Throwable::class) || $class->isAbstract() || $class->getName() !== $key) {
                    throw new InvalidArgumentException("response.exceptions.{$key} must use the exact name of a concrete exception class.");
                }
            }

            if (self::rule($rule) === null) {
                throw new InvalidArgumentException("response.exceptions.{$key} must specify http_status (400–599), code (an integer-backed enum), or both.");
            }
        }
    }

    /**
     * Ignore invalid runtime overrides rather than throwing while rendering another exception.
     *
     * @return array{http_status?: int, code?: BackedEnum}|null
     */
    private static function rule(mixed $rule): ?array
    {
        if (! is_array($rule) || $rule === [] || array_diff_key($rule, ['http_status' => true, 'code' => true])) {
            return null;
        }

        $status = $rule['http_status'] ?? null;
        if (array_key_exists('http_status', $rule) && (! is_int($status) || $status < 400 || $status >= 600)) {
            return null;
        }
        if (array_key_exists('code', $rule) && (! $rule['code'] instanceof BackedEnum || ! is_int($rule['code']->value))) {
            return null;
        }

        return $rule;
    }

    /** @return ($status is int<400, 599> ? JsonResponse : JsonResponse|null) */
    private function renderJson(Throwable $exception, int $status): ?JsonResponse
    {
        if ($status < 100 || $status >= 600) {
            // A synthetic 500 must not match rules for real server errors.
            return $this->container->make(Format::class)->format(Response::HTTP_INTERNAL_SERVER_ERROR);
        }
        if (in_array($status, Format::BODYLESS_STATUSES, true)) {
            return (new JsonResponse(status: $status))->setContent('');
        }
        if ($status === Response::HTTP_NOT_MODIFIED) {
            return (new JsonResponse(status: $status))->setNotModified();
        }

        $rules = Config::get('response.exceptions');
        $rules = is_array($rules) ? $rules : [];
        $rule = self::rule($rules[$exception::class] ?? null)
            ?? ($status >= 400 ? self::rule($rules[$status] ?? null) : null);
        $target = $rule['http_status'] ?? $status;
        if ($target < 400) {
            return null;
        }

        $code = $rule['code'] ?? null;
        $formatter = $this->container->make(Format::class);
        $debug = Config::get('app.debug');
        $private = $status >= 500 || $target >= 500
            || ($exception instanceof HttpExceptionInterface && ($status === 404 || $target === 404));
        if (! $debug && $private) {
            return $formatter->format($target, $code);
        }

        $useMessage = $rule === null && Config::get('response.format.message.show') !== false;
        $showError = Config::get('response.format.error.show') !== false;

        if ($exception instanceof ValidationException) {
            $message = $useMessage ? (string) $exception->validator->errors()->first() : '';
            $error = $showError ? (object) $exception->errors() : null;
        } elseif ($exception instanceof AuthenticationException) {
            $message = $useMessage ? $exception->getMessage() : '';
            $error = null;
        } else {
            $message = $useMessage && $exception instanceof HttpExceptionInterface && $status !== Response::HTTP_NOT_FOUND
                ? $exception->getMessage()
                : '';
            $error = $debug && $showError ? $this->convertExceptionToArray($exception) : null;
        }

        return $formatter->format($target, $code, null, $message, $error);
    }
}
