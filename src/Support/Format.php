<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Support;

use BackedEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\JsonApi\AnonymousResourceCollection as JsonApiCollection;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Lang;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Enums\HttpStatus;
use Jiannei\Response\Laravel\Support\Traits\TransformsResponseData;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class Format implements ResponseFormatter
{
    use TransformsResponseData;

    private const JSON_OPTIONS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    /** @param array<string, mixed>|object|null $error */
    #[\Override]
    public function make(
        mixed $data = null,
        string $message = '',
        int|BackedEnum $code = HttpStatus::HTTP_OK,
        array|object|null $error = null,
    ): JsonResponse {
        [$value, $httpCode, $status] = ResponseCode::resolve($code);
        if (in_array($httpCode, ResponseCode::BODYLESS_STATUSES, true)) {
            return (new JsonResponse(status: $httpCode))->setContent('');
        }

        $aliases = ResponseFields::aliases();
        $resource = $data instanceof JsonResource && isset($aliases['data']) ? $data : null;

        if ($resource instanceof JsonApiResource || $resource instanceof JsonApiCollection) {
            return $resource->toResponse(request());
        }

        $payload = $this->envelope([
            'status' => $status,
            'code' => $value,
            'message' => $message !== ''
                ? $message
                : fn () => (is_int($code) || $code instanceof HttpStatus
                    ? $this->localizedMessage($value)
                    : $this->enumMessage($code))
                    ?? HttpResponse::$statusTexts[$httpCode]
                    ?? '',
            'data' => is_object($data) ? fn () => $this->transformObject($data) : ($data ?? (object) []),
            'error' => fn () => $this->serializeValue($error ?: (object) []),
        ], $aliases);

        $override = Config::get('response.error_code');
        if ($status !== 'success' && in_array($override, ResponseCode::ERROR_STATUS_OVERRIDES, true)) {
            $httpCode = $override;
        }

        $response = new JsonResponse(
            $payload,
            $httpCode,
            options: self::JSON_OPTIONS | (($resource?->jsonOptions() ?? 0) & JSON_PRESERVE_ZERO_FRACTION),
        );

        $resource?->withResponse(request(), $response);

        return $response;
    }

    protected function localizedMessage(int $code): ?string
    {
        $status = HttpStatus::tryFrom($code);

        return $status === null ? null : $this->enumMessage($status);
    }

    private function enumMessage(BackedEnum $case): ?string
    {
        $group = Config::get('response.locale');
        $group = is_string($group) && $group !== '' ? $group : 'enums';
        $key = $group.'.'.$case::class.'.'.$case->name;
        $translation = Lang::has($key) ? Lang::get($key) : null;

        return is_string($translation) ? $translation : null;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, string>  $aliases
     */
    private function envelope(array $fields, array $aliases, string $group = ''): object
    {
        $visible = [];
        foreach ($aliases as $field => $alias) {
            $visible[$alias] = $fields[$field];
        }

        return (object) $this->formatFields($visible, $group);
    }

    /**
     * Resolve only visible fields, keyed by their output names.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function formatFields(array $fields, string $group = ''): array
    {
        return array_map(value(...), $fields);
    }
}
