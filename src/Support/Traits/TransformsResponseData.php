<?php

namespace Jiannei\Response\Laravel\Support\Traits;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Jiannei\Response\Laravel\Support\ResponseFields;
use JsonSerializable;

trait TransformsResponseData
{
    protected function transformObject(object $data): mixed
    {
        if ($data instanceof ResourceCollection || $data instanceof Paginator || $data instanceof CursorPaginator) {
            return $this->envelope([
                'data' => fn () => $data instanceof ResourceCollection
                    ? $data->resolve()
                    : array_map($this->serializeValue(...), $data->items()),
                'meta' => fn () => $data instanceof ResourceCollection
                    ? $this->collectionMeta($data, request())
                    : $this->formatMeta($data),
            ], ResponseFields::aliases('list'), 'list');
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
}
