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
use Jiannei\Response\Laravel\Enums\HttpStatus;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Support\Format;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;

test('make builds the response envelope', function () {
    $response = (new Format)->make(['name' => 'Jiannei']);

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpStatus::HTTP_OK->value,
            'message' => '操作成功',
            'data' => ['name' => 'Jiannei'],
            'error' => [],
        ]);
});

test('make carries the error payload', function () {
    $errors = ['email' => ['The email field is required.']];

    $response = (new Format)->make(message: 'Validation failed', code: HttpStatus::HTTP_UNPROCESSABLE_ENTITY, error: $errors);

    expect($response->status())->toEqual(HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'error',
            'code' => HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value,
            'message' => 'Validation failed',
            'error' => $errors,
        ]);
});

test('empty error is encoded as an object', function () {
    $response = (new Format)->make();

    expect($response->getData(true)['error'])->toEqual([])
        ->and($response->getContent())->toContain('"error":{}');
});

test('error field is visible in debug mode by default', function () {
    expect(config('response.format.error'))->toBeTrue();
});

test('error field is omitted when the error field is hidden', function () {
    $this->useResponseConfig([
        'format' => ['error' => false],
    ]);

    $success = Response::success();
    $failure = Response::fail('Validation failed', HttpStatus::HTTP_UNPROCESSABLE_ENTITY, [
        'email' => ['The email field is required.'],
    ]);

    expect($success->getData(true))->not->toHaveKey('error')
        ->and($failure->getData(true))->not->toHaveKey('error')
        ->and($failure->getContent())->not->toContain('"error":');
});

test('fields can be hidden and aliased', function () {
    config(['response.format' => [
        'status' => false,
        'message' => 'msg',
        'error' => false,
    ]]);

    $data = (new Format)->make()->getData(true);

    expect($data)->toMatchArray([
        'code' => HttpStatus::HTTP_OK->value,
        'msg' => '操作成功',
        'data' => [],
    ])->not->toHaveKey('status')
        ->not->toHaveKey('error');
});

test('paginator aliases are local to their level', function () {
    config(['response.format' => [
        'data' => 'payload',
        'list' => ['data' => 'rows', 'meta' => 'info'],
    ]]);

    $paginator = new LengthAwarePaginator([['id' => 1], ['id' => 2]], 2, 15, 1, ['path' => '/']);
    $data = (new Format)->make($paginator)->getData(true);

    expect($data)->toHaveKey('payload')
        ->not->toHaveKey('data')
        ->and($data['payload']['rows'])->toHaveCount(2)
        ->and($data['payload']['info'])->toHaveKey('pagination');
});

test('collection aliases leave business fields and input objects intact', function () {
    config(['response.format' => ['list' => ['data' => 'list', 'meta' => 'info']]]);
    $format = new Format;
    $row = ['data' => [1], 'list' => [2], 'meta' => 'original'];
    $object = new ArrayObject($row);

    foreach ([$row, $object, (object) $row, new JsonResource($row), collect($row)] as $input) {
        expect($format->make($input)->getData(true)['data'])->toBe($row);
    }
    expect($object->getArrayCopy())->toBe($row);

    $collection = JsonResource::collection([$row])->additional(['source' => 'items']);
    expect($format->make($collection)->getData(true)['data'])->toBe([
        'list' => [$row],
        'info' => ['source' => 'items'],
    ]);
});

test('hidden messages never trigger translation', function () {
    config(['response.format.message' => false]);
    Lang::shouldReceive('has')->never();
    $format = new class extends Format
    {
        #[Override]
        protected function localizedMessage(int $code): string
        {
            throw new LogicException('Hidden messages should not be translated.');
        }
    };

    expect($format->make()->getData(true))->not->toHaveKey('message');
    expect($format->make(code: ResponseEnum::MODEL_NOT_FOUND)->getData(true))->not->toHaveKey('message');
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

    config(['response.format' => ['data' => false, 'list' => ['data' => 'list']]]);
    expect($format->make($item)->getData(true))->not->toHaveKey('data')
        ->and($format->make($page)->getData(true))->not->toHaveKey('data');

    config(['response.format' => ['list' => ['data' => false]]]);
    expect($format->make($page)->getData(true)['data']['meta']['pagination']['count'])->toBe(1);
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
    config(['response.format' => ['list' => ['data' => false, 'meta' => false]]]);
    expect((new Format)->make($collection)->getData()->data)->toBeInstanceOf(stdClass::class);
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
    config(['response.format' => ['list' => ['data' => false]]]);

    $paginator = new LengthAwarePaginator([['id' => 1], ['id' => 2]], 2, 15, 1, ['path' => '/']);
    $data = (new Format)->make($paginator)->getData(true);

    expect($data['data'])->not->toHaveKey('data')
        ->and($data['data'])->toHaveKey('meta');
});

test('error_code only overrides failed responses', function () {
    $format = new Format;

    config(['response.error_code' => HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value]);
    expect($format->make(code: HttpStatus::HTTP_OK)->status())->toBe(HttpStatus::HTTP_OK->value)
        ->and($format->make(code: 201001)->status())->toBe(HttpStatus::HTTP_CREATED->value)
        ->and($format->make(code: 422001)->getData()->status)->toBe('error')
        ->and($format->make(code: 422001)->status())->toBe(HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value)
        ->and($format->make(code: HttpStatus::HTTP_INTERNAL_SERVER_ERROR)->status())
        ->toBe(HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value);

    config(['response.error_code' => HttpStatus::HTTP_OK->value]);
    expect($format->make(code: HttpStatus::HTTP_INTERNAL_SERVER_ERROR)->status())->toBe(HttpStatus::HTTP_OK->value)
        ->and($format->make(code: HttpStatus::HTTP_BAD_REQUEST)->status())->toBe(HttpStatus::HTTP_OK->value);
});

test('business code drives status and localized message', function () {
    $response = (new Format)->make(code: ResponseEnum::CLIENT_PARAMETER_ERROR);

    expect($response->status())->toEqual(HttpStatus::HTTP_BAD_REQUEST->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'error',
            'code' => 400001,
            'message' => '参数错误',
        ]);
});

test('non-2xx successful business codes fall back to http 200', function () {
    $format = new Format;

    expect($format->make(code: 100001)->status())->toBe(HttpStatus::HTTP_OK->value)
        ->and($format->make(code: 300001)->status())->toBe(HttpStatus::HTTP_OK->value)
        ->and($format->make(code: 200102)->status())->toBe(HttpStatus::HTTP_OK->value)
        ->and($format->make(code: 422001)->status())->toBe(HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value);
});

test('pagination count reflects the current page items', function () {
    $paginator = new LengthAwarePaginator([['id' => 16], ['id' => 17]], 40, 15, 2, ['path' => '/']);

    $pagination = (new Format)->make($paginator)->getData(true)['data']['meta']['pagination'];

    expect($pagination['count'])->toBe(2)
        ->and($pagination['total'])->toBe(40)
        ->and($pagination['current_page'])->toBe(2);
});

test('HTTP and business enums share the default and custom translation groups', function () {
    app('translator')->addLines([
        'custom.codes.'.HttpStatus::class.'.HTTP_OK' => 'Custom',
        'custom.codes.'.ResponseEnum::class.'.SERVICE_REGISTER_SUCCESS' => 'Welcome',
    ], 'zh_CN');

    expect(config('response.locale'))->toBe('enums')
        ->and(Response::ok()->getData()->message)->toBe('操作成功')
        ->and(Response::success(code: ResponseEnum::SERVICE_REGISTER_SUCCESS)->getData()->message)->toBe('注册成功');

    config(['response.locale' => '']);
    expect(Response::ok()->getData()->message)->toBe('操作成功');

    config(['response.locale' => 'custom.codes']);
    expect(Response::ok()->getData()->message)->toBe('Custom')
        ->and(Response::localize(HttpStatus::HTTP_OK)->getData()->message)->toBe('Custom')
        ->and(Response::success(code: ResponseEnum::SERVICE_REGISTER_SUCCESS)->getData()->message)->toBe('Welcome');
});

test('plain objects stay objects in the data field', function () {
    $response = (new Format)->make((object) ['a' => 1], 'message');

    expect($response->getContent())->toContain('"data":{"a":1}');
});

test('missing translations use the HTTP status resolved from the business code', function (int $code, string $expected) {
    config(['response.locale' => 'untranslated']);

    expect(Response::localize($code)->getData()->message)->toBe($expected);
})->with([
    'standard success' => [HttpStatus::HTTP_OK->value, 'OK'],
    'extended created' => [201001, 'Created'],
    'extended no content uses HTTP 200' => [204001, 'OK'],
    'custom success uses HTTP 200' => [300001, 'OK'],
    'unknown HTTP status' => [599001, ''],
]);

test('explicit messages and exact translations take precedence over the HTTP description', function () {
    app('translator')->addLines(['enums.'.HttpStatus::class.'.HTTP_INTERNAL_SERVER_ERROR' => '操作失败'], 'zh_CN');

    expect(Response::fail('0')->getData()->message)->toBe('0')
        ->and(Response::fail()->getData()->message)->toBe('操作失败')
        ->and(Response::fail(code: 500999)->getData()->message)->toBe('Internal Server Error');
});

test('Laravel fallback translations and deliberately empty strings take precedence over HTTP descriptions', function () {
    app('translator')->setFallback('en');
    app('translator')->addLines(['enums.'.HttpStatus::class.'.HTTP_NOT_FOUND' => 'Missing resource'], 'en');
    app('translator')->addLines(['enums.'.HttpStatus::class.'.HTTP_FORBIDDEN' => ''], 'zh_CN');

    expect(Response::errorNotFound()->getData()->message)->toBe('Missing resource')
        ->and(Response::errorForbidden()->getData()->message)->toBe('');
});

test('JSON preserves Unicode and slashes', function () {
    $response = (new Format)->make(['url' => 'https://example.com/test'], '操作成功');

    expect($response->getContent())->toContain('操作成功', 'https://example.com/test')
        ->and($response->getContent())->not->toContain('\u64cd');
});

enum StringResponseCode: string
{
    case Valid = '422001';
    case Invalid = 'INVALID';
    case Overflow = '9999999999999999999999999999';

    public function description(): string
    {
        throw new LogicException('The response should only look up translation keys.');
    }
}

test('enum classes with the same numeric value have independent translations', function () {
    app('translator')->addLines([
        'enums.'.ResponseEnum::class.'.VALIDATION_FAILED' => 'Invalid fields',
        'enums.'.StringResponseCode::class.'.Valid' => 'Another enum',
        'enums.'.ResponseEnum::class.'.SERVICE_REGISTER_SUCCESS' => 'Welcome',
    ], 'zh_CN');

    $case = ResponseEnum::VALIDATION_FAILED;
    $failure = Response::fail(code: $case);
    $success = Response::success(code: ResponseEnum::SERVICE_REGISTER_SUCCESS);
    expect($failure->status())->toBe(HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value)
        ->and($failure->getData()->code)->toBe(422001)
        ->and($failure->getData()->message)->toBe('Invalid fields')
        ->and(Response::localize($case)->getData()->message)->toBe('Invalid fields')
        ->and(Response::localize($case->value)->getData()->message)->toBe('Unprocessable Content')
        ->and(Response::fail('Explicit', $case)->getData()->message)->toBe('Explicit')
        ->and(Response::fail(code: StringResponseCode::Valid)->getData()->message)->toBe('Another enum')
        ->and(Response::fail(code: StringResponseCode::Valid)->getData()->code)->toBe(422001)
        ->and($success->status())->toBe(HttpStatus::HTTP_OK->value)
        ->and($success->getData()->code)->toBe(200101)
        ->and($success->getData()->message)->toBe('Welcome');
});

test('enum translations follow the request language and skip numeric keys on fallback', function () {
    config(['response.locale' => 'custom.codes']);
    $case = ResponseEnum::MODEL_NOT_FOUND;
    $key = 'custom.codes.'.$case::class.'.'.$case->name;
    $translator = app('translator');
    $translator->setFallback('en');
    $translator->addLines(['custom.codes.404001' => 'Numeric'], 'zh_CN');
    expect(Response::fail(code: $case)->getData()->message)->toBe('Not Found');
    $translator->addLines([$key => 'Fallback'], 'en');
    expect(Response::fail(code: $case)->getData()->message)->toBe('Fallback')
        ->and(Response::fail(code: 404001)->getData()->message)->toBe('Not Found');
    $translator->addLines([$key => '本地译文'], 'zh_CN');
    expect(Response::localize($case)->getData()->message)->toBe('本地译文');
    app()->setLocale('en');
    expect(Response::localize($case)->getData()->message)->toBe('Fallback')
        ->and(Response::localize(404001)->getData()->message)->toBe('Not Found')
        ->and(Response::localize(ResponseEnum::UNAVAILABLE)->getData()->message)->toBe('Service Unavailable');
    app()->setLocale('zh_CN');
    expect(Response::localize($case)->getData()->message)->toBe('本地译文');
});

test('enum translations preserve string values and skip non-strings', function (mixed $translation, string $expected) {
    app('translator')->addLines(['enums.'.ResponseEnum::class.'.MODEL_NOT_FOUND' => $translation], 'zh_CN');

    expect(Response::fail(code: ResponseEnum::MODEL_NOT_FOUND)->getData()->message)->toBe($expected);
})->with([['', ''], ['0', '0'], [['nested' => 'value'], 'Not Found']]);

test('string enums must represent integer business codes', function () {
    expect(Response::fail(code: StringResponseCode::Valid)->status())->toBe(HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value)
        ->and(fn () => Response::fail(code: StringResponseCode::Invalid))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Response::fail(code: StringResponseCode::Overflow))->toThrow(InvalidArgumentException::class);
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

    expect(Response::fail(code: ResponseEnum::MODEL_NOT_FOUND)->getData()->message)->toBe('数据未找到')
        ->and(Response::fail(code: ResponseEnum::UNAVAILABLE)->getData()->message)->toBe('Service Unavailable')
        ->and(Response::fail(code: HttpStatus::HTTP_INTERNAL_SERVER_ERROR)->getData()->message)->toBe('Internal Server Error');
});

test('an alias can reuse a hidden field name regardless of configuration order', function () {
    config(['response.format' => [
        'status' => 'message',
        'message' => false,
    ]]);

    expect((new Format)->make(message: 'hidden')->getData(true))
        ->toHaveKey('message', 'success')->not->toHaveKey('status');
});

test('swapping sibling aliases preserves both original values', function () {
    config(['response.format' => [
        'message' => 'status',
        'status' => 'message',
    ]]);

    expect((new Format)->make(message: 'ok')->getData(true))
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
    config(['response.format.error' => false]);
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

    config(['response.format' => ['data' => false, 'error' => false]]);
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
    config(['response.format.error' => true]);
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
    config(['response.format' => array_fill_keys(['status', 'code', 'message', 'error', 'data'], false)]);
    expect(Response::ok()->getContent())->toBe('{}');
});

test('named success and failure methods reject incompatible codes', function (string $method, int|BackedEnum $code) {
    expect(fn () => Response::$method(code: $code))->toThrow(InvalidArgumentException::class);
})->with([
    ['ok', HttpStatus::HTTP_NOT_FOUND->value],
    ['ok', ResponseEnum::SYSTEM_ERROR],
    ['success', HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value],
    ['success', ResponseEnum::VALIDATION_FAILED],
    ['fail', HttpStatus::HTTP_NO_CONTENT->value],
    ['fail', 300001],
    ['fail', ResponseEnum::SERVICE_LOGIN_SUCCESS],
]);
