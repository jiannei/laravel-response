<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Enums\HttpStatus;
use Jiannei\Response\Laravel\Providers\LaravelServiceProvider;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Support\ResponseCode;
use Jiannei\Response\Laravel\Support\ResponseFields;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Tests\Support\Format as CustomFormat;

test('partial host configuration keeps the production error default', function () {
    $previous = $_SERVER['APP_DEBUG'] ?? null;

    try {
        $_SERVER['APP_DEBUG'] = 'false';
        config(['app.debug' => false, 'response' => [
            'format' => ['message' => 'msg'],
            'exception' => [ValidationException::class => false],
        ]]);
        (new LaravelServiceProvider($this->app))->register();
    } finally {
        if ($previous === null) {
            unset($_SERVER['APP_DEBUG']);
        } else {
            $_SERVER['APP_DEBUG'] = $previous;
        }
    }

    expect(config('response.exception.'.ValidationException::class))->toBeFalse()
        ->and(config('response.format.error'))->toBeFalse()
        ->and(Response::fail('Invalid', HttpStatus::HTTP_UNPROCESSABLE_ENTITY, ['email' => ['invalid']])->getData(true))
        ->toHaveKey('msg', 'Invalid')->not->toHaveKey('error');
});

test('disabling exception handling preserves the host binding and response facade', function () {
    $handler = new Handler($this->app);
    $this->app->instance(ExceptionHandler::class, $handler);
    config(['response' => ['exception_handler' => false]]);

    (new LaravelServiceProvider($this->app))->register();

    expect(app(ExceptionHandler::class))->toBe($handler)
        ->and(Response::ok('ok')->getData(true)['status'])->toBe('success');
});

test('an application formatter binding handles both normal responses and exceptions', function () {
    $custom = new class implements ResponseFormatter
    {
        public function make(
            mixed $payload = null,
            string $text = '',
            int|BackedEnum $status = HttpStatus::HTTP_OK,
            array|object|null $details = null,
        ): JsonResponse {
            [, $httpStatus] = ResponseCode::resolve($status);

            return new JsonResponse(['custom' => $text], $httpStatus);
        }
    };
    $this->app->instance(ResponseFormatter::class, $custom);
    (new LaravelServiceProvider($this->app))->register();

    expect(Response::ok('hello')->getData(true))->toBe(['custom' => 'hello']);
    expect(Response::fail('failed')->getData(true))->toBe(['custom' => 'failed']);
    Route::get('/teapot', fn () => abort(HttpStatus::HTTP_I_AM_A_TEAPOT->value, 'Teapot'));
    $this->getJson('/teapot')->assertStatus(HttpStatus::HTTP_I_AM_A_TEAPOT->value)->assertExactJson(['custom' => 'Teapot']);
});

test('the facade and handler both honor a formatter rebound after first use', function () {
    expect(Response::ok()->getData(true))->not->toHaveKey('extra');
    $this->app->singleton(ResponseFormatter::class, CustomFormat::class);

    expect(Response::ok()->getData(true))->toHaveKey('extra.time');
    $this->getJson('/missing')->assertNotFound()->assertJsonStructure(['extra' => ['time']]);
});

test('published field rules support swaps and nested aliases together', function () {
    config(['response.format' => [
        'status' => 'message',
        'message' => 'status',
        'error' => false,
        'data' => 'payload',
        'list' => ['data' => 'list', 'meta' => false],
    ]]);
    (new LaravelServiceProvider($this->app))->register();

    $page = new LengthAwarePaginator([1, 2], 2, 15, 1);
    expect(Response::success($page, 'OK')->getData(true))->toEqual([
        'code' => HttpStatus::HTTP_OK->value,
        'message' => 'success',
        'status' => 'OK',
        'payload' => ['list' => [1, 2]],
    ]);
});

enum InvalidExceptionCode: string
{
    case LITERAL = 'Invalid';
    case SUCCESS = '201001';
    case FALLBACK = '300001';
}

test('invalid exception mappings are rejected during registration', function (mixed $value) {
    config(['response.exception' => [ValidationException::class => $value]]);

    expect(fn () => (new LaravelServiceProvider($this->app))->register())
        ->toThrow(InvalidArgumentException::class, 'response.exception.'.ValidationException::class);
})->with([
    'legacy message' => [['message' => 'Invalid']],
    'nested enum' => [['code' => ResponseEnum::VALIDATION_FAILED]],
    'empty array' => [[]],
    'literal string' => ['Invalid'],
    'literal enum' => [InvalidExceptionCode::LITERAL],
    'success enum' => [ResponseEnum::SERVICE_LOGIN_SUCCESS],
    'string success enum' => [InvalidExceptionCode::SUCCESS],
    'fallback success enum' => [InvalidExceptionCode::FALLBACK],
    'raw code' => [HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value],
    'null' => [null],
    'true' => [true],
]);

test('invalid runtime mappings fall back to the original exception status', function (mixed $rule) {
    config(['response.exception' => [ValidationException::class => $rule]]);
    Route::get('/invalid', fn () => throw ValidationException::withMessages(['email' => 'Required']));

    $this->getJson('/invalid')->assertUnprocessable()
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('code', HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value)
        ->assertJsonPath('message', 'Required');
})->with([
    'success enum' => [ResponseEnum::SERVICE_LOGIN_SUCCESS],
    'literal enum' => [InvalidExceptionCode::LITERAL],
    'raw code' => [HttpStatus::HTTP_OK->value],
]);

test('invalid settings are rejected during registration', function (string $key, mixed $value) {
    config(["response.{$key}" => $value]);

    expect(fn () => (new LaravelServiceProvider($this->app))->register())
        ->toThrow(InvalidArgumentException::class, "response.{$key}");
})->with([
    'invalid status' => ['error_code', 999],
    'unsupported HTTP override' => ['error_code', HttpStatus::HTTP_CREATED->value],
    'string status' => ['error_code', (string) HttpStatus::HTTP_OK->value],
    'invalid prefix' => ['locale', []],
    'nested switch' => ['exception_handler', ['enabled' => false]],
    'invalid format' => ['format', false],
    'invalid list' => ['format.list', false],
    'null at registration' => ['format.error', null],
    'unknown list field' => ['format.list.status', false],
    'dotted list key' => ['format', ['data.data' => 'items']],
    'nested data alias' => ['format.data', ['meta' => false]],
    'numeric alias' => ['format.message', '0'],
    'numeric list alias' => ['format.list.data', '123'],
    'negative integer alias' => ['format.status', '-1'],
    'invalid alias' => ['format.message', ''],
    'cross-level alias' => ['format.message', 'data.message'],
    'legacy destination path' => ['format.list.data', 'data.list'],
    'hidden error escape' => ['format', ['error' => false, 'error.message' => 'detail']],
    'business field' => ['format', ['data.private' => false]],
    'nested alias overwrites metadata' => ['format.list', ['data' => 'meta']],
    'nested alias collision' => ['format.list', ['data' => 'items', 'meta' => 'items']],
    'duplicate alias' => ['format', ['message' => 'result', 'status' => 'result']],
    'alias overwrites an unchanged field' => ['format', ['message' => 'code']],
    'nested format' => ['format.config', ['message' => ['alias' => 'msg']]],
    'invalid exception type' => ['exception.'.stdClass::class, false],
    'unknown exception type' => ['exception.MissingException', ResponseEnum::SYSTEM_ERROR],
]);

test('package discovery leaves the global Laravel response facade intact', function () {
    $package = json_decode(file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $aliases = $package['extra']['laravel']['aliases'] ?? [];

    expect($aliases)->not->toHaveKey('Response')
        ->and(\Response::json(['id' => 1])->getData(true))->toBe(['id' => 1]);
});

test('replacing format without an error setting keeps business and exception details hidden', function () {
    config([
        'app.debug' => false,
        'response.format' => ['message' => 'msg'],
        'response.exception' => [ModelNotFoundException::class => ResponseEnum::MODEL_NOT_FOUND],
    ]);
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('PrivateModel', 42));
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Required']));

    expect(Response::fail(errors: ['private' => true])->getData(true))->not->toHaveKey('error');
    $this->getJson('/model')->assertNotFound()->assertJsonPath('msg', '数据未找到')
        ->assertJsonMissingPath('error')->assertDontSee('PrivateModel');
    $this->getJson('/validation')->assertUnprocessable()->assertJsonPath('msg', 'Required')->assertJsonMissingPath('error');
});

test('list options can be changed independently using Laravel dot notation', function () {
    $page = new LengthAwarePaginator([1], 1, 15, 1);
    config(['response.format.data' => 'payload', 'response.format.list.data' => 'rows']);
    expect(Response::success($page)->getData(true)['payload'])->toHaveKeys(['rows', 'meta']);

    config(['response.format.list.meta' => false]);
    expect(Response::success($page)->getData(true)['payload'])->toBe(['rows' => [1]]);
    $this->getJson('/missing')->assertNotFound()->assertJsonStructure(['payload']);
});

test('an already resolved formatter honors runtime changes for the facade and handler', function () {
    $formatter = app(ResponseFormatter::class);
    expect(Response::ok()->getData(true))->toHaveKey('error');

    config([
        'response.format' => ['message' => 'msg', 'error' => false],
        'response.error_code' => HttpStatus::HTTP_OK->value,
        'response.locale' => 'tenant',
    ]);
    app('translator')->addLines(['tenant.'.HttpStatus::class.'.HTTP_CONFLICT' => 'Duplicate'], 'zh_CN');
    Route::get('/conflict', fn () => abort(HttpStatus::HTTP_CONFLICT->value));

    $failure = Response::fail(code: HttpStatus::HTTP_CONFLICT, errors: ['private' => 'hidden']);
    expect($failure->status())->toBe(HttpStatus::HTTP_OK->value)
        ->and($failure->getData(true))->toHaveKey('msg', 'Duplicate')->not->toHaveKey('error');
    $this->getJson('/conflict')->assertOk()->assertJsonPath('msg', 'Duplicate')->assertJsonMissingPath('error');

    config(['response.format' => ['error' => 'details'], 'response.error_code' => false]);
    expect(app(ResponseFormatter::class))->toBe($formatter)
        ->and($formatter->make(code: HttpStatus::HTTP_CONFLICT)->status())->toBe(HttpStatus::HTTP_CONFLICT->value)
        ->and(Response::ok()->getData(true))->toHaveKey('details');
});

test('aliases include only visible fields and restore defaults for unset options', function () {
    config(['response.format' => [
        'message' => 'msg',
        'status' => false,
        'error' => 'details',
        'list' => ['data' => 'rows', 'meta' => false],
    ]]);
    expect(ResponseFields::aliases())->toEqual(['code' => 'code', 'message' => 'msg', 'data' => 'data', 'error' => 'details'])
        ->and(ResponseFields::aliases('list'))->toBe(['data' => 'rows']);

    unset(app('config')['response.format.message'], app('config')['response.format.list.meta']);
    expect(ResponseFields::aliases()['message'])->toBe('message')
        ->and(ResponseFields::aliases('list'))->toEqual(['data' => 'rows', 'meta' => 'meta']);
});

test('unsetting an error flag does not reveal business errors', function () {
    config(['app.debug' => false, 'response.format.error' => false]);
    unset(app('config')['response.format.error']);
    expect(Response::fail(errors: ['reason' => 'internal'])->getData(true))->not->toHaveKey('error');
});

test('unsetting an error flag does not reveal model identifiers', function () {
    config([
        'app.debug' => false, 'response.format.error' => false,
        'response.exception' => [ModelNotFoundException::class => ResponseEnum::MODEL_NOT_FOUND],
    ]);
    unset(app('config')['response.format.error']);
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('InternalModel', 42));
    $this->getJson('/model')->assertNotFound()->assertJsonPath('code', 404001)
        ->assertDontSee('InternalModel')->assertJsonMissingPath('error');
});

test('invalid runtime error aliases cannot expose model identifiers or replace the message', function (string $alias) {
    config(['app.debug' => false, 'response.format.error' => $alias]);
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('TestModel', 17));

    $this->getJson('/model')->assertNotFound()->assertDontSee('TestModel')
        ->assertJsonPath('message', 'Not Found');
})->with(['empty' => [''], 'duplicate' => ['message'], 'numeric' => ['1'], 'dotted' => ['a.b']]);

test('an unset HTTP override restores the default status', function () {
    unset(app('config')['response.error_code']);
    expect(Response::errorForbidden()->status())->toBe(HttpStatus::HTTP_FORBIDDEN->value);
});

test('an unsupported HTTP override keeps the original status at runtime', function () {
    config(['response.error_code' => HttpStatus::HTTP_CREATED->value]);
    expect(Response::errorForbidden()->status())->toBe(HttpStatus::HTTP_FORBIDDEN->value);
});

test('an unset locale restores the default translation prefix', function () {
    unset(app('config')['response.locale']);
    expect(Response::ok()->getData()->message)->toBe('操作成功');
});

test('an unset exception map restores default handling', function () {
    unset(app('config')['response.exception']);
    $this->getJson('/missing')->assertNotFound()->assertJsonPath('message', 'Not Found');
});

test('runtime type errors fall back without breaking exception rendering', function () {
    config([
        'response.exception' => 42,
        'response.error_code' => (string) HttpStatus::HTTP_OK->value,
        'response.locale' => ['bad'],
    ]);
    Route::get('/unauthorized', fn () => abort(HttpStatus::HTTP_UNAUTHORIZED->value));
    $this->getJson('/unauthorized')->assertUnauthorized()->assertJsonPath('message', '授权失败');
});

test('runtime alias conflicts preserve unaffected settings and never overwrite data', function () {
    config(['response.format' => [
        'data' => 'code', 'code' => 'same', 'status' => 'same', 'message' => 'msg',
        'list' => ['data' => 'meta'],
    ]]);
    $page = new LengthAwarePaginator([42], 1, 15, 1);
    $result = Response::success($page, 'ok')->getData(true);
    expect($result)->toMatchArray(['status' => 'success', 'code' => HttpStatus::HTTP_OK->value, 'msg' => 'ok'])
        ->and($result['data']['data'])->toBe([42])
        ->and($result['data']['meta']['pagination']['total'])->toBe(1);
});

test('invalid runtime field names fall back without enabling hidden fields', function () {
    config(['response.format' => ['data' => false, 'code' => 'bad.name', 'message' => 1, 'error' => '123']]);
    expect(Response::fail('bad', HttpStatus::HTTP_BAD_REQUEST, ['secret' => 1])->getData(true))
        ->toBe(['status' => 'error', 'code' => HttpStatus::HTTP_BAD_REQUEST->value, 'message' => 'bad']);
});
