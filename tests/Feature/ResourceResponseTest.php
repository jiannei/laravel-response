<?php

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Tests\Models\User;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

test('the items alias preserves empty list, object and pagination types', function () {
    config(['response.format.data.fields.data.alias' => 'items']);
    expect(Response::ok()->getData()->data)->toEqual(new stdClass)
        ->and(Response::success([])->getData()->data)->toBe([]);

    $collection = fn ($page) => Response::success(JsonResource::collection($page))->getData()->data;
    $pagination = ['count' => 0, 'per_page' => 20, 'current_page' => 1, 'links' => new stdClass];
    expect($collection([]))->toEqual((object) ['items' => [], 'meta' => new stdClass])
        ->and($collection(new Paginator([], 20)))->toEqual((object) [
            'items' => [], 'meta' => (object) ['pagination' => (object) $pagination],
        ])
        ->and($collection(new LengthAwarePaginator([], 0, 20)))->toEqual((object) [
            'items' => [], 'meta' => (object) ['pagination' => (object) ($pagination + ['total' => 0, 'total_pages' => 1])],
        ])
        ->and($collection(new CursorPaginator([], 20)))->toEqual((object) [
            'items' => [], 'meta' => (object) ['cursor' => (object) ['current' => null, 'prev' => null, 'next' => null, 'count' => 0]],
        ]);
});

test('custom 204-prefixed codes retain their payload while HTTP 204 stays empty', function () {
    Route::get('/business', fn () => Response::success(['id' => 4], code: 204001));
    Route::get('/empty', fn () => Response::noContent());
    Route::get('/status', fn () => Response::success(code: HttpResponse::HTTP_NO_CONTENT));

    $this->getJson('/business')->assertOk()->assertJsonPath('code', 204001)
        ->assertJsonPath('status', 'success')->assertJsonPath('data.id', 4);
    $this->getJson('/empty')->assertNoContent();
    $this->getJson('/status')->assertNoContent();
});

test('Laravel handles native JSON:API documents including sparse fieldsets', function (bool $collection) {
    $user = new User(['name' => 'Example', 'email' => 'hidden@example.org']);
    $user->id = 1;
    $resource = $collection ? JsonApiResource::collection([$user]) : new JsonApiResource($user);
    Route::get('/native', fn () => $resource);
    Route::get('/wrapped', fn () => Response::success($resource));

    $expected = $this->getJson('/native?fields[users]=name')->assertOk()->json();
    $this->getJson('/wrapped?fields[users]=name')->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.api+json')
        ->assertExactJson($expected)->assertJsonMissingPath('status')
        ->assertDontSee('hidden@example.org');
})->with([false, true]);

test('hidden data never renders a JSON:API resource', function () {
    config(['response.format.data.show' => false]);
    $resource = new JsonApiResource(new User);
    expect(Response::success($resource)->getData(true))->not->toHaveKey('data');
});

test('resources can customize the final response once', function () {
    $resource = new class(['id' => 1]) extends JsonResource
    {
        public int $calls = 0;

        #[Override]
        public function withResponse(Request $request, JsonResponse $response): void
        {
            $this->calls++;
            $response->header('X-Code', (string) $response->getData()->code);
            $response->setStatusCode(HttpResponse::HTTP_ACCEPTED);
        }
    };

    $response = Response::created($resource, location: '/users/1');
    expect($response->headers->get('X-Code'))->toBe((string) HttpResponse::HTTP_CREATED)
        ->and($response->status())->toBe(HttpResponse::HTTP_ACCEPTED)
        ->and($response->headers->get('Location'))->toBe('/users/1')
        ->and($resource->calls)->toBe(1);

    config(['response.format.data.show' => false]);
    expect(Response::success($resource)->headers->has('X-Code'))->toBeFalse()
        ->and($resource->calls)->toBe(1);
});

test('paginator query options apply before wrapping a resource collection', function () {
    $page = new LengthAwarePaginator([['id' => 1]], 2, 1, 1, ['path' => '/users']);
    Route::get('/users', fn () => Response::success(JsonResource::collection((clone $page)->withQueryString())));
    $this->getJson('/users?active=yes&page=1')
        ->assertJsonPath('data.meta.pagination.links.next', '/users?active=yes&page=2');

    $data = Response::success(JsonResource::collection((clone $page)->appends(['team' => 5])))->getData(true)['data'];
    expect($data['meta']['pagination']['links']['next'])->toBe('/users?team=5&page=2')
        ->and($page->nextPageUrl())->toBe('/users?page=2')
        ->and($page->items())->toBe([['id' => 1]]);
});

test('pagination defaults, with and additional merge in order on the same paginator', function () {
    $page = (new LengthAwarePaginator([['id' => 1]], 2, 1, 1, ['path' => '/users']))->appends(['active' => 'yes']);
    $resource = new class($page) extends ResourceCollection
    {
        public $collects = JsonResource::class;

        #[Override]
        public function with(Request $request): array
        {
            return [
                'next' => $this->resource->nextPageUrl(),
                'pagination' => ['source' => 'hook', 'total' => 10],
            ];
        }

        #[Override]
        public function withResponse(Request $request, JsonResponse $response): void
        {
            $response->header('X-Total', (string) $response->getData()->data->meta->pagination->total);
        }
    };
    $response = Response::success($resource->additional(['pagination' => ['source' => 'override']]));
    $data = $response->getData(true)['data'];
    $pagination = $data['meta']['pagination'];

    expect($data['data'])->toBe([['id' => 1]])
        ->and($pagination['links']['next'])->toBe('/users?active=yes&page=2')
        ->and($data['meta']['next'])->toBe($pagination['links']['next'])
        ->and($pagination)->toMatchArray(['total' => 10, 'per_page' => 1, 'source' => 'override'])
        ->and($response->headers->get('X-Total'))->toBe('10');
});

test('resource pagination skips Laravel response hooks and resolves each row once', function () {
    $row = new class(['id' => 1]) extends JsonResource
    {
        public int $calls = 0;

        #[Override]
        public function toArray(Request $request): array
        {
            $this->calls++;

            return $this->resource;
        }
    };
    $page = new LengthAwarePaginator([$row], 1, 1, 1);
    $resource = new class($page) extends ResourceCollection
    {
        public function paginationInformation(Request $request, array $paginated, array $default): array
        {
            throw new LogicException('Unexpected Laravel pagination callback.');
        }
    };

    $data = Response::success($resource)->getData(true)['data'];
    expect($data['data'])->toBe([['id' => 1]])
        ->and($data['meta']['pagination']['count'])->toBe(1)
        ->and($row->calls)->toBe(1);
});

test('hidden collection fields skip item conversion and with independently', function () {
    $page = new LengthAwarePaginator([['id' => 1]], 2, 1, 1);
    $resource = new class($page) extends ResourceCollection
    {
        public $collects = JsonResource::class;

        public int $itemCalls = 0;

        public int $metaCalls = 0;

        #[Override]
        public function toArray(Request $request): array
        {
            $this->itemCalls++;

            return parent::toArray($request);
        }

        #[Override]
        public function with(Request $request): array
        {
            $this->metaCalls++;

            return ['custom' => true];
        }
    };

    config(['response.format.data.fields.data.show' => false]);
    expect(Response::success($resource)->getData(true)['data']['meta']['custom'])->toBeTrue()
        ->and($resource->itemCalls)->toBe(0);

    config(['response.format.data.fields' => ['meta' => ['show' => false]]]);
    expect(Response::success($resource)->getData(true)['data'])->toBe(['data' => [['id' => 1]]])
        ->and($resource->itemCalls)->toBe(1)
        ->and($resource->metaCalls)->toBe(1);
});

test('reading pagination metadata never converts hidden Arrayable rows', function () {
    $row = new class implements Arrayable
    {
        public function toArray(): array
        {
            throw new LogicException('The hidden row must not be converted.');
        }
    };
    $page = new LengthAwarePaginator([$row], 4, 1, 2, ['path' => '/users']);
    $resource = new class($page) extends ResourceCollection
    {
        #[Override]
        public function with(Request $request): array
        {
            return ['from' => $this->resource->firstItem()];
        }
    };
    config(['response.format.data.fields.data.show' => false]);

    $data = Response::success($resource)->getData(true)['data'];
    expect($data)->not->toHaveKey('data')
        ->and($data['meta'])->toMatchArray(['from' => 2])
        ->and($page->items())->toBe([$row]);
});

test('cursor metadata and query parameters reach the with hook when rows are hidden', function () {
    $page = new CursorPaginator([['id' => 1], ['id' => 2]], 1, options: [
        'path' => '/users',
        'parameters' => ['id'],
    ]);
    $resource = new class((clone $page)->appends(['active' => 'yes'])) extends ResourceCollection
    {
        public $collects = JsonResource::class;

        #[Override]
        public function with(Request $request): array
        {
            return ['next' => $this->resource->nextPageUrl()];
        }
    };
    config(['response.format.data.fields' => ['data' => ['show' => false], 'meta' => ['alias' => 'info']]]);
    $data = Response::success($resource)->getData(true)['data'];

    expect($data)->not->toHaveKey('data')
        ->and($data['info']['cursor']['next'])->toBe($page->nextCursor()->encode())
        ->and($data['info']['next'])->toContain('active=yes', 'cursor=');
});

test('resource options preserve zero fractions without changing strings and lists', function () {
    $resource = new class(['cost' => 1.0, 'ids' => ['001']]) extends JsonResource
    {
        #[Override]
        public function jsonOptions(): int
        {
            return JSON_PRESERVE_ZERO_FRACTION | JSON_FORCE_OBJECT | JSON_NUMERIC_CHECK;
        }
    };

    foreach ([$resource, $resource::collection([$resource->resource])] as $data) {
        $response = Response::success($data, '0123');
        expect($response->getContent())->toContain('"cost":1.0', '"ids":["001"]')
            ->and($response->getData()->message)->toBe('0123');
    }
});

test('hidden resources do not evaluate JSON encoding options', function () {
    $resource = new class([]) extends JsonResource
    {
        #[Override]
        public function jsonOptions(): int
        {
            throw new LogicException('Hidden resource options were evaluated.');
        }
    };
    config(['response.format.data.show' => false]);
    expect(Response::success($resource)->getData(true))->not->toHaveKey('data');
});

test('explicit shortcuts set the HTTP status of JSON:API documents', function (string $method, int $code, bool $list) {
    $user = new User(['name' => 'Example']);
    $user->id = 1;
    $resource = $list ? JsonApiResource::collection([$user]) : new JsonApiResource($user);
    $response = Response::$method($resource, location: '/jobs/1');

    expect($response->status())->toBe($code)
        ->and($response->getContent())->toBe($resource->toResponse(request())->getContent())
        ->and($response->headers->get('Location'))->toBe('/jobs/1')
        ->and($response->headers->get('Content-Type'))->toBe('application/vnd.api+json');
})->with([
    ['created', HttpResponse::HTTP_CREATED],
    ['accepted', HttpResponse::HTTP_ACCEPTED],
])->with([false, true]);

test('success keeps the native JSON:API status regardless of the business code', function () {
    $user = new User(['name' => 'Example']);
    $user->id = 1;
    $resource = new JsonApiResource($user);
    expect(Response::success($resource, code: HttpResponse::HTTP_ACCEPTED)->status())->toBe(HttpResponse::HTTP_OK);
});

test('HTTP 205 has an empty response body', function () {
    Route::get('/reset', fn () => Response::success(['id' => 1], code: HttpResponse::HTTP_RESET_CONTENT));
    $this->getJson('/reset')->assertNoContent(HttpResponse::HTTP_RESET_CONTENT);
});

test('extended 205 codes retain their business payload under HTTP 200', function () {
    Route::get('/reset', fn () => Response::success(['id' => 1], code: 205001));
    $this->getJson('/reset')->assertOk()->assertJsonPath('code', 205001)->assertJsonPath('data.id', 1);
});

test('bodyless statuses skip all resource and translation work', function (int $code) {
    $resource = new class([]) extends JsonResource
    {
        public function toArray(Request $request): array
        {
            throw new LogicException('Unexpected resource conversion');
        }
    };

    $response = Response::success($resource, code: $code);
    expect($response->status())->toBe($code)
        ->and($response->getContent())->toBe('')
        ->and(Response::localize($code)->getContent())->toBe('');
})->with([HttpResponse::HTTP_NO_CONTENT, HttpResponse::HTTP_RESET_CONTENT]);
