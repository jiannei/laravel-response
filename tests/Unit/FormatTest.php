<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Lang;
use Jiannei\Response\Laravel\Http\JsonResponse;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Support\Format;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

test('format builds the response envelope', function () {
    $response = (new Format)->format(httpStatus: 200, data: ['name' => 'Jiannei']);

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpResponse::HTTP_OK,
            'message' => '操作成功',
            'data' => ['name' => 'Jiannei'],
            'error' => [],
        ]);
});

test('response metadata keeps the status before override and the optional enum outside the JSON body', function (): void {
    config(['response.error_http_status' => 200, 'response.format.code.show' => false]);

    $first = Response::fail(code: ResponseEnum::ZERO, httpStatus: 503);
    $second = Response::fail(httpStatus: 409);

    expect($first)->toBeInstanceOf(JsonResponse::class)
        ->and($first->status())->toBe(200)
        ->and($first->originalStatus)->toBe(503)
        ->and($first->businessCode)->toBe(ResponseEnum::ZERO)
        ->and($first->getData(true))->toBe(['status' => 'fail', 'message' => 'Service Unavailable', 'data' => [], 'error' => []]);
    expect($second->originalStatus)->toBe(409)
        ->and($second->businessCode)->toBeNull();
    expect(response()->json(['code' => 503]))->not->toBeInstanceOf(JsonResponse::class);
});

test('cloned responses keep their read-only metadata when the HTTP status changes', function (): void {
    $response = Response::errorNotFound(code: ResponseEnum::MODEL_NOT_FOUND);

    $copy = clone $response;
    $copy->setStatusCode(200);

    expect($copy->status())->toBe(200)
        ->and($copy->originalStatus)->toBe(404)
        ->and($copy->businessCode)->toBe(ResponseEnum::MODEL_NOT_FOUND);
    expect(fn () => $copy->originalStatus = 200)->toThrow(Error::class);
    expect(fn () => $copy->businessCode = null)->toThrow(Error::class);
});

test('fromJsonString preserves raw JSON and never infers a business code from its fields', function (): void {
    $response = JsonResponse::fromJsonString('{"code":503}', 202, ['X-Request-Id' => 'abc']);

    expect($response->getContent())->toBe('{"code":503}')
        ->and($response->headers->get('X-Request-Id'))->toBe('abc')
        ->and($response->originalStatus)->toBe(202)
        ->and($response->businessCode)->toBeNull();
});

test('format carries the error payload', function () {
    $errors = ['email' => ['The email field is required.']];

    $response = (new Format)->format(422, message: 'Validation failed', error: $errors);

    expect($response->status())->toEqual(HttpResponse::HTTP_UNPROCESSABLE_ENTITY)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'error',
            'code' => HttpResponse::HTTP_UNPROCESSABLE_ENTITY,
            'message' => 'Validation failed',
            'error' => $errors,
        ]);
});

test('changing exception rules does not change formatter or facade responses', function (): void {
    $format = new Format;
    $code = ResponseEnum::CLIENT_PARAMETER_ERROR;
    $original = $format->format(418, $code);

    expect($original->status())->toBe(418)
        ->and($original->getData(true))->toMatchArray(['status' => 'error', 'code' => 400001, 'message' => '参数错误']);

    config(['response.exceptions' => [418 => ['http_status' => 409, 'code' => ResponseEnum::CLIENT_CREATED_ERROR]]]);
    expect($format->format(418, $code)->getContent())->toBe($original->getContent())
        ->and(Response::fail(code: $code, httpStatus: 418)->getContent())->toBe($original->getContent())
        ->and($format->format(418)->getData(true))->toMatchArray(['status' => 'error', 'code' => 418, 'message' => "I'm a teapot"])
        ->and(Response::fail(httpStatus: 418)->getData()->code)->toBe(418);
});

test('empty error is encoded as an object', function () {
    $response = (new Format)->format(200);

    expect($response->getData(true)['error'])->toEqual([])
        ->and($response->getContent())->toContain('"error":{}');
});

test('success responses include an empty error object regardless of debug mode', function (bool $debug): void {
    config(['app.debug' => $debug]);

    expect(Response::ok()->getData()->error)->toEqual(new stdClass);
})->with([true, false]);

test('error field is omitted when the error field is hidden', function () {
    $this->useResponseConfig([
        'format' => ['error' => ['show' => false]],
    ]);

    $success = Response::success();
    $failure = Response::fail('Validation failed', errors: [
        'email' => ['The email field is required.'],
    ], httpStatus: HttpResponse::HTTP_UNPROCESSABLE_ENTITY);

    expect($success->getData(true))->not->toHaveKey('error')
        ->and($failure->getData(true))->not->toHaveKey('error')
        ->and($failure->getContent())->not->toContain('"error":');
});

test('fields can be hidden and aliased', function () {
    config(['response.format' => [
        'status' => ['show' => false],
        'message' => ['alias' => 'msg'],
        'error' => ['show' => false],
    ]]);

    $data = (new Format)->format(200)->getData(true);

    expect($data)->toMatchArray([
        'code' => HttpResponse::HTTP_OK,
        'msg' => '操作成功',
        'data' => [],
    ])->not->toHaveKey('status')
        ->not->toHaveKey('error');
});

test('paginator aliases are local to their level', function () {
    config(['response.format' => [
        'data' => [
            'alias' => 'payload',
            'fields' => ['data' => ['alias' => 'rows'], 'meta' => ['alias' => 'info']],
        ],
    ]]);

    $paginator = new LengthAwarePaginator([['id' => 1], ['id' => 2]], 2, 15, 1, ['path' => '/']);
    $data = (new Format)->format(200, data: $paginator)->getData(true);

    expect($data)->toHaveKey('payload')
        ->not->toHaveKey('data')
        ->and($data['payload']['rows'])->toHaveCount(2)
        ->and($data['payload']['info'])->toHaveKey('pagination');
});

test('collection aliases leave business fields and input objects intact', function () {
    config(['response.format.data.fields' => ['data' => ['alias' => 'list'], 'meta' => ['alias' => 'info']]]);
    $format = new Format;
    $row = ['data' => [1], 'list' => [2], 'meta' => 'original'];
    $object = new ArrayObject($row);

    foreach ([$row, $object, (object) $row, new JsonResource($row), collect($row)] as $input) {
        expect($format->format(200, data: $input)->getData(true)['data'])->toBe($row);
    }
    expect($object->getArrayCopy())->toBe($row);

    $collection = JsonResource::collection([$row])->additional(['source' => 'items']);
    expect($format->format(200, data: $collection)->getData(true)['data'])->toBe([
        'list' => [$row],
        'info' => ['source' => 'items'],
    ]);
});

test('hidden messages never trigger translation', function () {
    config(['response.format.message.show' => false]);
    Lang::shouldReceive('has')->never();
    $format = new class extends Format
    {
        #[Override]
        protected function resolveMessage(?BackedEnum $code, int $httpStatus): string
        {
            throw new LogicException('Hidden messages should not be translated.');
        }
    };

    expect($format->format(200)->getData(true))->not->toHaveKey('message');
    expect($format->format(404, ResponseEnum::MODEL_NOT_FOUND)->getData(true))->not->toHaveKey('message');
});

test('hidden data and list items never serialize', function () {
    $item = new class implements Arrayable
    {
        public function toArray(): array
        {
            throw new LogicException('Hidden items should not be converted.');
        }
    };
    $page = new LengthAwarePaginator([$item], 1, 15, 1);
    $format = new Format;

    config(['response.format.data' => ['show' => false, 'fields' => ['data' => ['alias' => 'list']]]]);
    expect($format->format(200, data: $item)->getData(true))->not->toHaveKey('data')
        ->and($format->format(200, data: $page)->getData(true))->not->toHaveKey('data');

    config(['response.format.data.show' => true, 'response.format.data.fields.data.show' => false]);
    expect($format->format(200, data: $page)->getData(true)['data']['meta']['pagination']['count'])->toBe(1);
});

test('hidden collection fields skip resource callbacks', function () {
    $collection = new class(collect()) extends ResourceCollection
    {
        public function toArray($request): array
        {
            throw new LogicException('Hidden items');
        }

        public function with($request): array
        {
            throw new LogicException('Hidden metadata');
        }
    };
    config(['response.format.data.fields' => ['data' => ['show' => false], 'meta' => ['show' => false]]]);
    expect((new Format)->format(200, data: $collection)->getData()->data)->toBeInstanceOf(stdClass::class);
});

test('plain objects use JSON serialization even if they declare a toArray method', function () {
    $private = new class
    {
        public int $id = 1;

        private function toArray(): array
        {
            return [];
        }
    };
    $custom = new class implements JsonSerializable
    {
        public function toArray(string $key): array
        {
            return [$key => 1];
        }

        public function jsonSerialize(): array
        {
            return ['id' => 2];
        }
    };

    expect(Response::success($private)->getData(true)['data'])->toBe(['id' => 1])
        ->and(Response::success($custom)->getData(true)['data'])->toBe(['id' => 2]);
});

test('nested fields can be hidden', function () {
    config(['response.format.data.fields.data.show' => false]);

    $paginator = new LengthAwarePaginator([['id' => 1], ['id' => 2]], 2, 15, 1, ['path' => '/']);
    $data = (new Format)->format(200, data: $paginator)->getData(true);

    expect($data['data'])->not->toHaveKey('data')
        ->and($data['data'])->toHaveKey('meta');
});

test('format derives the category only from the HTTP status and preserves the exact enum value', function (int $status, ResponseEnum $code, string $type): void {
    $response = (new Format)->format($status, $code);

    expect($response->status())->toBe($status)
        ->and($response->getData()->code)->toBe($code->value)
        ->and($response->getData()->status)->toBe($type);
})->with([
    [200, ResponseEnum::ZERO, 'success'],
    [201, ResponseEnum::SYSTEM_ERROR, 'success'],
    [299, ResponseEnum::NEGATIVE, 'success'],
    [400, ResponseEnum::SERVICE_LOGIN_SUCCESS, 'error'],
    [499, ResponseEnum::CUSTOM, 'error'],
    [500, ResponseEnum::VALIDATION_FAILED, 'fail'],
    [599, ResponseEnum::ZERO, 'fail'],
]);

test('format accepts a business code, data, message and error in order', function () {
    $response = (new Format)->format(409, ResponseEnum::CLIENT_PARAMETER_ERROR, ['id' => 1], 'Duplicate', ['email' => 'Taken']);

    expect($response->status())->toBe(HttpResponse::HTTP_CONFLICT)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'error',
            'code' => 400001,
            'message' => 'Duplicate',
            'data' => ['id' => 1],
            'error' => ['email' => 'Taken'],
        ]);
});

test('format rejects HTTP statuses outside 2xx, 4xx and 5xx', function (int $status): void {
    (new Format)->format($status);
})->with([-1, 0, 100, 199, 300, 304, 399, 600, 200102, 422001])->throws(InvalidArgumentException::class);

test('format skips the entire envelope for bodyless HTTP statuses', function (int $status): void {
    $response = (new Format)->format($status, ResponseEnum::CUSTOM, ['id' => 1], 'Ignored', ['ignored']);

    expect($response)->toBeInstanceOf(JsonResponse::class)
        ->and($response->originalStatus)->toBe($status)
        ->and($response->businessCode)->toBe(ResponseEnum::CUSTOM)
        ->and($response->status())->toBe($status)
        ->and($response->getContent())->toBe('');
})->with([204, 205]);

test('pagination count reflects the current page items', function () {
    $paginator = new LengthAwarePaginator([['id' => 16], ['id' => 17]], 40, 15, 2, ['path' => '/']);

    $pagination = (new Format)->format(200, data: $paginator)->getData(true)['data']['meta']['pagination'];

    expect($pagination['count'])->toBe(2)
        ->and($pagination['total'])->toBe(40)
        ->and($pagination['current_page'])->toBe(2);
});

test('HTTP statuses and business enums follow Laravel locale changes on the same formatter', function (): void {
    $format = new Format;
    app('translator')->addLines([
        'enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_OK => 'Success',
        'enums.'.ResponseEnum::class.'.SERVICE_REGISTER_SUCCESS' => 'Welcome',
    ], 'en');

    expect($format->format(200)->getData()->message)->toBe('操作成功')
        ->and($format->format(200, ResponseEnum::SERVICE_REGISTER_SUCCESS)->getData()->message)->toBe('注册成功');

    app()->setLocale('en');

    expect($format->format(200)->getData()->message)->toBe('Success')
        ->and($format->format(200, ResponseEnum::SERVICE_REGISTER_SUCCESS)->getData()->message)->toBe('Welcome');
});

test('plain objects stay objects in the data field', function () {
    $response = (new Format)->format(200, null, (object) ['a' => 1], 'message');

    expect($response->getContent())->toContain('"data":{"a":1}');
});

test('missing translations use the explicit HTTP status regardless of the enum value', function (int $status, ?ResponseEnum $code, string $expected): void {
    app()->setLocale('en');

    expect((new Format)->format($status, $code)->getData()->message)->toBe($expected);
})->with([
    'standard success' => [HttpResponse::HTTP_OK, null, 'OK'],
    'created' => [201, ResponseEnum::CUSTOM, 'Created'],
    'extended no content' => [200, ResponseEnum::EXTENDED_NO_CONTENT, 'OK'],
    'unrelated prefix' => [200, ResponseEnum::UNAVAILABLE, 'OK'],
    'unknown HTTP status' => [599, ResponseEnum::UNAVAILABLE, ''],
]);

test('explicit messages and exact translations take precedence over the HTTP description', function () {
    app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_INTERNAL_SERVER_ERROR => '操作失败'], 'zh_CN');

    expect(Response::fail('0')->getData()->message)->toBe('0')
        ->and(Response::fail()->getData()->message)->toBe('操作失败')
        ->and(Response::fail(code: ResponseEnum::UNAVAILABLE)->getData()->message)->toBe('操作失败');
});

test('Laravel fallback translations and deliberately empty strings take precedence over HTTP descriptions', function () {
    app('translator')->setFallback('en');
    app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_NOT_FOUND => 'Missing resource'], 'en');
    app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_FORBIDDEN => ''], 'zh_CN');

    expect(Response::errorNotFound()->getData()->message)->toBe('Missing resource')
        ->and(Response::errorForbidden()->getData()->message)->toBe('');
});

test('JSON preserves Unicode and slashes', function () {
    $response = (new Format)->format(200, null, ['url' => 'https://example.com/test'], '操作成功');

    expect($response->getContent())->toContain('操作成功', 'https://example.com/test')
        ->and($response->getContent())->not->toContain('\u64cd');
});

enum StringResponseCode: string
{
    case Numeric = '422001';
    case Padded = '000422001';
    case Invalid = 'INVALID';
    case Overflow = '9999999999999999999999999999';
}

enum AlternateResponseCode: int
{
    case VALIDATION_FAILED = 422001;
    case MODEL_NOT_FOUND = 404001;

    public function description(): string
    {
        throw new LogicException('The response should only look up translation keys.');
    }
}

test('enum classes with the same numeric value have independent translations', function () {
    app('translator')->addLines([
        'enums.'.ResponseEnum::class.'.VALIDATION_FAILED' => 'Invalid fields',
        'enums.'.AlternateResponseCode::class.'.VALIDATION_FAILED' => 'Another enum',
        'enums.'.ResponseEnum::class.'.SERVICE_REGISTER_SUCCESS' => 'Welcome',
    ], 'zh_CN');

    $case = ResponseEnum::VALIDATION_FAILED;
    $failure = Response::fail(code: $case, httpStatus: 422);
    $alternate = Response::errorUnprocessableEntity(code: AlternateResponseCode::VALIDATION_FAILED);
    $success = Response::success(code: ResponseEnum::SERVICE_REGISTER_SUCCESS);
    expect($failure->status())->toBe(HttpResponse::HTTP_UNPROCESSABLE_ENTITY)
        ->and($failure->getData()->code)->toBe(422001)
        ->and($failure->getData()->message)->toBe('Invalid fields')
        ->and(Response::errorUnprocessableEntity(code: $case)->getData()->message)->toBe('Invalid fields')
        ->and(Response::errorUnprocessableEntity()->getData()->message)->toBe('Unprocessable Content')
        ->and(Response::fail('Explicit', $case)->getData()->message)->toBe('Explicit')
        ->and($alternate->getData()->message)->toBe('Another enum')
        ->and($alternate->getData()->code)->toBe(422001)
        ->and($success->status())->toBe(HttpResponse::HTTP_OK)
        ->and($success->getData()->code)->toBe(200101)
        ->and($success->getData()->message)->toBe('Welcome');
});

test('enum translations follow the request language and skip numeric keys on fallback', function () {
    app()->setLocale('fr');
    $case = ResponseEnum::MODEL_NOT_FOUND;
    $key = 'enums.'.$case::class.'.'.$case->name;
    $translator = app('translator');
    $translator->setFallback('en');
    $translator->addLines(['enums.404001' => 'Numeric'], 'fr');
    expect(Response::errorNotFound(code: $case)->getData()->message)->toBe('Not Found');
    $translator->addLines([$key => 'Fallback'], 'en');
    expect(Response::errorNotFound(code: $case)->getData()->message)->toBe('Fallback')
        ->and(Response::errorNotFound(code: AlternateResponseCode::MODEL_NOT_FOUND)->getData()->message)->toBe('Not Found');
    app()->setLocale('zh_CN');
    expect(Response::errorNotFound(code: $case)->getData()->message)->toBe('数据未找到');
    app()->setLocale('en');
    expect(Response::errorNotFound(code: $case)->getData()->message)->toBe('Fallback')
        ->and(Response::errorNotFound(code: AlternateResponseCode::MODEL_NOT_FOUND)->getData()->message)->toBe('Not Found')
        ->and(Response::errorServiceUnavailable(code: ResponseEnum::UNAVAILABLE)->getData()->message)->toBe('Service Unavailable');
    app()->setLocale('zh_CN');
    expect(Response::errorNotFound(code: $case)->getData()->message)->toBe('数据未找到');
});

test('enum translations preserve string values and skip non-strings', function (mixed $translation, string $expected) {
    app('translator')->addLines(['enums.'.ResponseEnum::class.'.MODEL_NOT_FOUND' => $translation], 'zh_CN');

    expect(Response::errorNotFound(code: ResponseEnum::MODEL_NOT_FOUND)->getData()->message)->toBe($expected);
})->with([['', ''], ['0', '0'], [['nested' => 'value'], 'Not Found']]);

test('string-backed enums are rejected even for numeric strings', function (StringResponseCode $code): void {
    expect(fn () => (new Format)->format(422, $code))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Response::fail(code: $code, httpStatus: 422))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Response::success(code: $code))->toThrow(InvalidArgumentException::class);
})->with(StringResponseCode::cases());

test('format rejects raw integers in the business code position', function (): void {
    expect(fn () => (new Format)->format(200, 200))->toThrow(TypeError::class)
        ->and(fn () => (new Format)->format(422, 422001))->toThrow(TypeError::class);
});

test('responses preserve scalar values and distinguish empty lists from omitted data', function () {
    foreach ([0, '0', false, true, '', 'text', 2.5, []] as $value) {
        expect(Response::success($value)->getData()->data)->toBe($value);
    }

    expect(Response::success()->getData()->data)->toBeInstanceOf(stdClass::class)
        ->and(Response::success(null)->getData()->data)->toBeInstanceOf(stdClass::class)
        ->and(Response::created()->getData()->data)->toBeInstanceOf(stdClass::class);
});

test('empty pages keep the list and pagination metadata', function () {
    $page = new LengthAwarePaginator([], 0, 15, 1, ['path' => '/']);
    $payload = Response::success($page)->getData()->data;

    expect($payload->data)->toBe([])
        ->and($payload->meta->pagination->count)->toBe(0)
        ->and($payload->meta->pagination->links)->toBeInstanceOf(stdClass::class);
});

test('paginators expose items and delegate custom row filtering to resources', function () {
    $page = new class([['id' => 1, 'private' => true]], 1, 15, 1) extends LengthAwarePaginator
    {
        #[Override]
        public function toArray(): array
        {
            throw new LogicException('Only the pagination contract should be used.');
        }
    };
    $resource = new class(null) extends JsonResource
    {
        #[Override]
        public function toArray(Request $request): array
        {
            return ['custom' => $this->resource['id']];
        }
    };

    expect(Response::success($page)->getData(true)['data']['data'])->toBe($page->items())
        ->and(Response::success($resource::collection($page))->getData(true)['data']['data'])->toBe([['custom' => 1]]);
});

test('resource metadata combines with and additional on collections', function () {
    $collection = new class(collect([collect(['id' => 1])])) extends ResourceCollection
    {
        public function with($request): array
        {
            return ['info' => ['source' => 'with', 'extra' => true, 'tags' => ['a', 'b']]];
        }
    };
    $collection->additional(['info' => ['source' => 'additional', 'tags' => ['c']]]);

    expect(Response::success($collection)->getData(true)['data']['meta']['info'])
        ->toBe(['source' => 'additional', 'extra' => true, 'tags' => ['c', 'b']]);
});

test('last page includes only the previous page link', function () {
    $page = new LengthAwarePaginator([['id' => 16]], 16, 15, 2, ['path' => '/users']);
    $payload = Response::success($page)->getData(true)['data'];

    expect($payload['data'])->toBe([['id' => 16]])
        ->and($payload['meta']['pagination']['links'])->toBe(['previous' => '/users?page=1']);
});

test('missing response translations do not trigger application missing-key handlers', function () {
    Lang::handleMissingKeysUsing(fn () => throw new LogicException('Unexpected lookup'));

    expect(Response::errorNotFound(code: ResponseEnum::MODEL_NOT_FOUND)->getData()->message)->toBe('数据未找到')
        ->and(Response::errorServiceUnavailable(code: ResponseEnum::UNAVAILABLE)->getData()->message)->toBe('Service Unavailable')
        ->and(Response::fail(httpStatus: HttpResponse::HTTP_INTERNAL_SERVER_ERROR)->getData()->message)->toBe('Internal Server Error');
});

test('an alias can reuse a hidden field name regardless of configuration order', function () {
    config(['response.format' => [
        'status' => ['alias' => 'message'],
        'message' => ['show' => false],
    ]]);

    expect((new Format)->format(200, message: 'hidden')->getData(true))
        ->toHaveKey('message', 'success')->not->toHaveKey('status');
});

test('swapping sibling aliases preserves both original values', function () {
    config(['response.format' => [
        'message' => ['alias' => 'status'],
        'status' => ['alias' => 'message'],
    ]]);

    expect((new Format)->format(200, message: 'ok')->getData(true))
        ->toHaveKey('status', 'ok')->toHaveKey('message', 'success');
});

test('JSON serialization takes precedence for data, errors, collections and paginated items', function () {
    $row = new class implements Arrayable, JsonSerializable
    {
        public function toArray(): array
        {
            throw new LogicException('Use the JSON representation.');
        }

        public function jsonSerialize(): array
        {
            return ['id' => 1];
        }
    };

    $expected = ['id' => 1];
    $page = new LengthAwarePaginator([$row], 1, 15, 1);
    $subclass = new class([$row], 1, 15, 1) extends LengthAwarePaginator {};

    expect(Response::success($row)->getData(true)['data'])->toBe($expected)
        ->and(Response::fail(errors: $row)->getData(true)['error'])->toBe($expected)
        ->and(Response::success([$row])->getData(true)['data'])->toBe([$expected])
        ->and(Response::success(collect([$row]))->getData(true)['data'])->toBe([$expected])
        ->and(Response::success($page)->getData(true)['data']['data'])->toBe([$expected])
        ->and(Response::success($subclass)->getData(true)['data']['data'])->toBe([$expected]);
});

test('an Arrayable error is serialized only when visible', function () {
    $error = new class implements Arrayable
    {
        public int $calls = 0;

        public function toArray(): array
        {
            $this->calls++;

            return ['email' => 'Required'];
        }
    };

    expect(Response::fail(errors: $error)->getData(true)['error'])->toBe(['email' => 'Required']);
    config(['response.format.error.show' => false]);
    expect(Response::fail(errors: $error)->getData(true))->not->toHaveKey('error')
        ->and($error->calls)->toBe(1);
});

test('cursor pagination works with the Laravel contract alone', function () {
    $page = Mockery::mock(CursorPaginator::class);
    $page->shouldReceive('items')->andReturn([['id' => 1]]);
    $page->shouldReceive('cursor', 'previousCursor', 'nextCursor')->andReturnNull();

    expect(Response::success($page)->getData(true)['data'])->toBe([
        'data' => [['id' => 1]],
        'meta' => ['cursor' => ['current' => null, 'prev' => null, 'next' => null, 'count' => 1]],
    ]);
});

test('Jsonable preserves JSON shapes and skips conversion for hidden fields', function () {
    $value = new class implements Jsonable
    {
        public string $json = '{}';

        public function toJson($options = 0): string
        {
            return $this->json;
        }
    };

    $page = new LengthAwarePaginator([$value], 1, 1);
    expect(Response::success($value)->getData()->data)->toBeInstanceOf(stdClass::class)
        ->and(Response::success($page)->getData()->data->data[0])->toBeInstanceOf(stdClass::class);
    $value->json = 'false';
    expect(Response::success($value)->getData()->data)->toBeFalse();
    $value->json = 'invalid';
    expect(fn () => Response::success($value))->toThrow(JsonException::class)
        ->and(fn () => Response::success($page))->toThrow(JsonException::class);

    config(['response.format.data.show' => false, 'response.format.error.show' => false]);
    expect(Response::success($value)->getData(true))->not->toHaveKey('data')
        ->and(Response::fail(errors: $value)->getData(true))->not->toHaveKey('error');
});

test('JsonSerializable takes precedence over Jsonable', function () {
    $value = new class implements Jsonable, JsonSerializable
    {
        public function jsonSerialize(): string
        {
            return 'public';
        }

        public function toJson($options = 0): string
        {
            throw new LogicException('Unexpected conversion.');
        }
    };

    expect(Response::success($value)->getData()->data)->toBe('public');
});

test('Jsonable uses the same representation in data, errors and paginators', function (bool $both) {
    config(['response.format.error.show' => true]);
    $dto = $both ? new class implements Arrayable, Jsonable
    {
        public function toArray(): array
        {
            return ['internal' => true];
        }

        public function toJson($options = 0): string
        {
            return '{"id":42}';
        }
    } : new class implements Jsonable
    {
        public bool $internal = true;

        public function toJson($options = 0): string
        {
            return '{"id":42}';
        }
    };
    $expected = response()->json($dto)->getData(true);
    $page = new LengthAwarePaginator([$dto], 1, 1, 1);
    expect(Response::success($page)->getData(true)['data']['data'])->toBe([$expected])
        ->and(Response::success($dto)->getData(true)['data'])->toBe($expected)
        ->and(Response::fail(errors: $dto)->getData(true)['error'])->toBe($expected);
})->with([false, true]);

test('a Jsonable integer beyond the PHP range does not get rounded', function () {
    $value = new class implements Jsonable
    {
        public function toJson($options = 0): string
        {
            return '{"id":18446744073709551615}';
        }
    };

    expect(Response::success($value)->getData()->data->id)->toBe('18446744073709551615')
        ->and(Response::fail(errors: $value)->getData()->error->id)->toBe('18446744073709551615')
        ->and(Response::success(new LengthAwarePaginator([$value], 1, 1))->getData()->data->data[0]->id)
        ->toBe('18446744073709551615');
});

test('empty envelopes and metadata are objects while empty rows remain a list', function () {
    $collection = JsonResource::collection([]);
    $payload = Response::success($collection)->getData()->data;
    expect($payload->data)->toBe([])->and($payload->meta)->toBeInstanceOf(stdClass::class);
    config(['response.format' => array_fill_keys(['status', 'code', 'message', 'error', 'data'], ['show' => false])]);
    expect(Response::ok()->getContent())->toBe('{}');
});

test('facade methods reject raw integer codes and string-backed enums', function (string $method, int $integer): void {
    expect(fn () => Response::$method(code: $integer))->toThrow(TypeError::class)
        ->and(fn () => Response::$method(code: StringResponseCode::Numeric))->toThrow(InvalidArgumentException::class);
})->with([
    ['success', 200],
    ['success', 200102],
    ['ok', 200],
    ['created', 201],
    ['accepted', 202],
    ['fail', 500],
    ['fail', 422001],
    ['errorBadRequest', 400],
    ['errorUnauthorized', 401],
    ['errorForbidden', 403],
    ['errorNotFound', 404],
    ['errorMethodNotAllowed', 405],
    ['errorConflict', 409],
    ['errorUnprocessableEntity', 422],
    ['errorTooManyRequests', 429],
    ['errorInternal', 500],
    ['errorServiceUnavailable', 503],
]);
