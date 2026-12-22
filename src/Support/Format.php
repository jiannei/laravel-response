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
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Http\Resources\JsonApi\AnonymousResourceCollection as JsonApiCollection;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;
use Jiannei\Response\Laravel\Http\JsonResponse;
use JsonSerializable;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class Format
{
    private const JSON_OPTIONS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    public const BODYLESS_STATUSES = [HttpResponse::HTTP_NO_CONTENT, HttpResponse::HTTP_RESET_CONTENT];

    private const ERROR_STATUS_OVERRIDES = [HttpResponse::HTTP_OK, HttpResponse::HTTP_INTERNAL_SERVER_ERROR];

    private const DATA_FIELDS = 'response.format.data.fields';

    /** @param array<string, mixed>|object|null $error */
    public function format(
        int $httpStatus,
        ?BackedEnum $code = null,
        mixed $data = null,
        string $message = '',
        array|object|null $error = null,
    ): JsonResponse {
        if ($code !== null && ! is_int($code->value)) {
            throw new InvalidArgumentException('The business code must be an integer-backed enum.');
        }

        if ($data instanceof JsonApiResource || $data instanceof JsonApiCollection) {
            throw new InvalidArgumentException('Return JSON:API resources and collections directly from Laravel without wrapping them in Response.');
        }

        if (in_array($httpStatus, self::BODYLESS_STATUSES, true)) {
            return (new JsonResponse(status: $httpStatus, businessCode: $code))->setContent('');
        }

        $status = match (intdiv($httpStatus, 100)) {
            2 => 'success',
            4 => 'error',
            5 => 'fail',
            default => throw new InvalidArgumentException('Expected a 2xx, 4xx or 5xx HTTP status.'),
        };

        $resource = $data instanceof JsonResource && Config::get('response.format.data.show') !== false ? $data : null;

        $payload = $this->envelope([
            'status' => $status,
            'code' => $code->value ?? $httpStatus,
            'message' => $message !== '' ? $message : fn () => $this->resolveMessage($code, $httpStatus),
            'data' => is_object($data) ? fn () => $this->transformObject($data) : ($data ?? (object) []),
            'error' => fn () => $this->serializeValue($error ?: (object) []),
        ]);

        $override = Config::get('response.error_http_status');
        $response = new JsonResponse(
            $payload,
            $status !== 'success' && in_array($override, self::ERROR_STATUS_OVERRIDES, true) ? $override : $httpStatus,
            options: self::JSON_OPTIONS | (($resource?->jsonOptions() ?? 0) & JSON_PRESERVE_ZERO_FRACTION),
            originalStatus: $httpStatus,
            businessCode: $code,
        );

        $resource?->withResponse(request(), $response);

        return $response;
    }

    protected function resolveMessage(?BackedEnum $code, int $httpStatus): string
    {
        $message = $code !== null ? $this->translation('enums.'.$code::class.'.'.$code->name) : null;

        return $message ?? $this->translation('enums.'.HttpResponse::class.'.'.$httpStatus)
            ?? HttpResponse::$statusTexts[$httpStatus] ?? '';
    }

    private function translation(string $key): ?string
    {
        $translation = Lang::has($key) ? Lang::get($key) : null;

        return is_string($translation) ? $translation : null;
    }

    protected function transformObject(object $data): mixed
    {
        if ($data instanceof ResourceCollection) {
            return $this->envelope([
                'data' => fn () => $data->resolve(),
                'meta' => fn () => $this->collectionMeta($data, request()),
            ], 'list');
        }

        if ($data instanceof Paginator || $data instanceof CursorPaginator) {
            return $this->envelope([
                'data' => fn () => array_map($this->serializeValue(...), $data->items()),
                'meta' => fn () => $this->formatMeta($data),
            ], 'list');
        }

        if ($data instanceof JsonResource) {
            return array_replace_recursive(
                $data->resolve(request()),
                $data->with(request()),
                $data->additional,
            );
        }

        return $this->serializeValue($data);
    }

    private function serializeValue(mixed $data): mixed
    {
        return match (true) {
            $data instanceof JsonSerializable => $data,
            $data instanceof Jsonable => json_decode($data->toJson(self::JSON_OPTIONS), flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING),
            $data instanceof Arrayable => $data->toArray(),
            default => $data,
        };
    }

    private function collectionMeta(ResourceCollection $resource, Request $request): object
    {
        $page = $resource->resource;
        $meta = $page instanceof Paginator || $page instanceof CursorPaginator
            ? $this->formatMeta($page)
            : [];

        return (object) array_replace_recursive($meta, $resource->with($request), $resource->additional);
    }

    /**
     * @param  CursorPaginator<int|string, mixed>|Paginator<int|string, mixed>  $paginator
     * @return array<string, mixed>
     */
    protected function formatMeta(CursorPaginator|Paginator $paginator): array
    {
        if ($paginator instanceof CursorPaginator) {
            return ['cursor' => [
                'current' => $paginator->cursor()?->encode(),
                'prev' => $paginator->previousCursor()?->encode(),
                'next' => $paginator->nextCursor()?->encode(),
                'count' => count($paginator->items()),
            ]];
        }

        $pagination = [
            'count' => count($paginator->items()),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
        ];

        if ($paginator instanceof LengthAwarePaginator) {
            $pagination['total'] = $paginator->total();
            $pagination['total_pages'] = $paginator->lastPage();
        }

        $pagination['links'] = array_filter([
            'previous' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ]) ?: (object) [];

        return ['pagination' => $pagination];
    }

    public static function validateConfig(): void
    {
        if (! in_array(Config::get('response.error_http_status', false), [false, ...self::ERROR_STATUS_OVERRIDES], true)) {
            throw new InvalidArgumentException('response.error_http_status must be false, 200 or 500.');
        }

        $levels = [
            'response.format' => ['status', 'code', 'message', 'data', 'error'],
            self::DATA_FIELDS => ['data', 'meta'],
        ];

        foreach ($levels as $path => $fields) {
            $options = Config::array($path, []);
            foreach ($options as $field => $option) {
                $key = "{$path}.{$field}";
                if (! in_array($field, $fields, true)) {
                    throw new InvalidArgumentException("Unknown {$key} field.");
                }

                if (! is_array($option)) {
                    throw new InvalidArgumentException("{$key} must be an array.");
                }

                $allowed = $key === 'response.format.data' ? ['alias', 'show', 'fields'] : ['alias', 'show'];
                if ($unknown = array_diff(array_keys($option), $allowed)) {
                    throw new InvalidArgumentException("Unknown {$key}.".reset($unknown).' option.');
                }

                Config::boolean($key.'.show', true);
            }

            self::aliases($fields, $options, $path);
        }
    }

    /** @param array<string, mixed> $fields */
    private function envelope(array $fields, string $group = ''): object
    {
        $options = Config::get($group === 'list' ? self::DATA_FIELDS : 'response.format');
        $visible = [];
        foreach (self::aliases(array_keys($fields), is_array($options) ? $options : []) as $field => $alias) {
            $visible[$alias] = $fields[$field];
        }

        return (object) $this->formatFields($visible, $group);
    }

    /**
     * Reject invalid aliases at registration and fall back to original names at runtime.
     *
     * @param  list<string>  $fields
     * @param  array<array-key, mixed>  $options
     * @return array<string, string>
     */
    private static function aliases(array $fields, array $options, ?string $path = null): array
    {
        $aliases = array_combine($fields, $fields);
        foreach (array_intersect_key($options, $aliases) as $field => $option) {
            if (! is_array($option)) {
                continue;
            }

            $alias = array_key_exists('alias', $option) ? $option['alias'] : $field;
            if (is_string($alias) && trim($alias) !== '' && ! is_numeric($alias) && ! str_contains($alias, '.')) {
                $aliases[$field] = $alias;
            } elseif ($path !== null) {
                throw new InvalidArgumentException("{$path}.{$field}.alias must be a non-numeric field name without dots.");
            }

            if (($option['show'] ?? true) === false) {
                unset($aliases[$field]);
            }
        }

        if ($duplicates = array_diff_assoc($aliases, array_unique($aliases))) {
            if ($path !== null) {
                throw new InvalidArgumentException("{$path} maps multiple fields to ".reset($duplicates).'.');
            }

            // Reset this level only, without restoring hidden fields.
            $visible = array_keys($aliases);

            return array_combine($visible, $visible);
        }

        return $aliases;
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
