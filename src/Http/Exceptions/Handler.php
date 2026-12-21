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
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Jiannei\Response\Laravel\Support\Format;
use Symfony\Component\HttpFoundation\HeaderBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends LaravelHandler
{
    private const BODY_HEADERS = ['Content-Type', 'Content-Length', 'Content-Encoding', 'Transfer-Encoding', 'ETag'];

    #[\Override]
    protected function prepareJsonResponse(mixed $request, Throwable $e): JsonResponse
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
            $response->withHeaders($headers);
        }

        return $response;
    }

    #[\Override]
    protected function invalidJson(mixed $request, ValidationException $exception): JsonResponse
    {
        return $this->renderJson($exception, $exception->status) ?? parent::invalidJson($request, $exception);
    }

    #[\Override]
    protected function unauthenticated(mixed $request, AuthenticationException $exception): Response
    {
        if ($this->shouldReturnJson($request, $exception)) {
            return $this->renderJson($exception, Response::HTTP_UNAUTHORIZED)
                ?? response()->json(['message' => $exception->getMessage()], Response::HTTP_UNAUTHORIZED);
        }

        $redirect = $exception->redirectTo($request);

        return $redirect ? redirect()->guest($redirect) : response()->noContent(Response::HTTP_UNAUTHORIZED);
    }

    private function renderJson(Throwable $exception, int $status): ?JsonResponse
    {
        $rules = Config::get('response.exceptions');
        $rules = is_array($rules) ? $rules : [];
        $rule = $this->exceptionCode($rules[$exception::class] ?? null);
        if ($status < 100 || $status >= 600) {
            $status = Response::HTTP_INTERNAL_SERVER_ERROR;
        } elseif ($rule === null && $status >= 400) {
            $rule = $this->exceptionCode($rules[$status] ?? null);
        }

        if ($rule === false) {
            return null;
        }

        if ($rule === null && $status < 400) {
            return match ($status) {
                Response::HTTP_NO_CONTENT, Response::HTTP_RESET_CONTENT => (new JsonResponse(status: $status))->setContent(''),
                default => null,
            };
        }

        $formatter = $this->container->make(Format::class);
        $code = $rule ?? $status;
        $debug = Config::get('app.debug');
        if (! $debug && $this->shouldHideDetails($status, $code)) {
            return $formatter->make(null, '', $code, null);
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

        return $formatter->make(null, $message, $code, $error);
    }

    private function exceptionCode(mixed $rule): int|BackedEnum|false|null
    {
        if (is_int($rule)) {
            return $rule >= 400 && $rule < 600 ? $rule : null;
        }

        if (! $rule instanceof BackedEnum) {
            return $rule === false ? false : null;
        }

        try {
            return Format::resolveCode($rule)[2] === 'success' ? null : $rule;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function shouldHideDetails(int $status, int|BackedEnum $code): bool
    {
        $mappedStatus = is_int($code) ? $code : Format::resolveCode($code)[1];

        return $status >= 500 || $mappedStatus >= 500;
    }
}
