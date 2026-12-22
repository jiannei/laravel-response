<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Http\JsonResponse;
use Jiannei\Response\Laravel\Providers\LaravelServiceProvider;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Support\Format;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Tests\Support\Format as CustomFormat;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

test('partial host configuration keeps explicit field errors visible in production', function (): void {
    config(['app.debug' => false, 'response' => [
        'format' => ['message' => ['alias' => 'msg']],
    ]]);
    (new LaravelServiceProvider($this->app))->register();

    $failure = Response::errorUnprocessableEntity('Invalid', errors: ['email' => ['Invalid']]);

    expect(config('response.format'))->toBe(['message' => ['alias' => 'msg']])
        ->and($failure->getData(true))->toHaveKey('msg', 'Invalid')
        ->toHaveKey('error.email', ['Invalid']);
});

test('incomplete cached configuration uses defaults for missing options', function (array $options, string $messageKey) {
    $this->app->instance('config_loaded_from_cache', true);
    $this->app->instance(ExceptionHandler::class, new Handler($this->app));
    config(['response' => $options]);

    (new LaravelServiceProvider($this->app))->register();

    $this->getJson('/missing')->assertNotFound()->assertJsonPath('code', 404);
    expect(Response::ok('ok')->getData(true))->toHaveKey($messageKey, 'ok');
})->with([
    'no options' => [[], 'message'],
    'formatter only' => [['format' => ['message' => ['alias' => 'msg']]], 'msg'],
    'handler only' => [['exception_handler' => true], 'message'],
]);

test('a mixed exception map applies only to the handler after registration', function (): void {
    config(['response' => ['exceptions' => [
        404 => ['code' => ResponseEnum::MODEL_NOT_FOUND],
        ValidationException::class => ['code' => ResponseEnum::VALIDATION_FAILED],
    ]]]);
    (new LaravelServiceProvider($this->app))->register();
    Route::get('/form', fn (): never => throw ValidationException::withMessages(['name' => 'Required']));

    $this->getJson('/missing')->assertNotFound()->assertJsonPath('code', 404001);
    $this->getJson('/form')->assertUnprocessable()->assertJsonPath('code', 422001);
    expect(Response::errorNotFound()->getData()->code)->toBe(404)
        ->and(Response::errorUnprocessableEntity()->getData()->code)->toBe(422);
});

test('disabling exception handling preserves the host binding and response facade', function () {
    $handler = new Handler($this->app);
    $this->app->instance(ExceptionHandler::class, $handler);
    config(['response' => [
        'exception_handler' => false,
        'exceptions' => ['Optional\\MissingException' => ['http_status' => 409]],
    ]]);

    (new LaravelServiceProvider($this->app))->register();

    expect(app(ExceptionHandler::class))->toBe($handler)
        ->and(Response::ok('ok')->getData()->status)->toBe('success');
    $this->getJson('/missing')->assertNotFound()->assertJsonMissingPath('code');
});

test('disabling exception handling still validates the formatter', function () {
    config(['response.exception_handler' => false, 'response.error_http_status' => 201]);

    expect(fn () => (new LaravelServiceProvider($this->app))->register())
        ->toThrow(InvalidArgumentException::class, 'response.error_http_status');
});

test('an application formatter binding handles both normal responses and exceptions', function () {
    config(['app.debug' => false]);
    $custom = new class extends Format
    {
        #[Override]
        public function format(
            int $httpStatus,
            ?BackedEnum $code = null,
            mixed $data = null,
            string $message = '',
            array|object|null $error = null,
        ): JsonResponse {
            return new JsonResponse(['custom' => $message, 'error' => $error], $httpStatus, businessCode: $code);
        }
    };
    $this->app->instance(Format::class, $custom);
    (new LaravelServiceProvider($this->app))->register();

    expect(Response::ok('hello')->getData(true))->toBe(['custom' => 'hello', 'error' => null]);
    $failure = Response::fail('failed', ResponseEnum::SYSTEM_ERROR);
    expect($failure->getData(true))->toBe(['custom' => 'failed', 'error' => null])
        ->and($failure->originalStatus)->toBe(HttpResponse::HTTP_INTERNAL_SERVER_ERROR)
        ->and($failure->businessCode)->toBe(ResponseEnum::SYSTEM_ERROR);
    Route::get('/form', fn (): never => throw ValidationException::withMessages(['name' => 'Required']));
    $this->getJson('/form')->assertUnprocessable()->assertExactJson(['custom' => 'Required', 'error' => ['name' => ['Required']]]);

    Route::get('/teapot', fn () => abort(HttpResponse::HTTP_I_AM_A_TEAPOT, 'Teapot'));
    $this->getJson('/teapot')->assertStatus(HttpResponse::HTTP_I_AM_A_TEAPOT)->assertExactJson(['custom' => 'Teapot', 'error' => null]);
});

test('the facade and handler both honor a formatter rebound after first use', function () {
    expect(Response::ok()->getData(true))->not->toHaveKey('extra');
    $this->app->singleton(Format::class, CustomFormat::class);

    expect(Response::ok()->getData(true))->toHaveKey('extra.time');
    $this->getJson('/missing')->assertNotFound()->assertJsonStructure(['extra' => ['time']]);
});

test('published field rules support swaps and nested aliases together', function () {
    config(['response.format' => [
        'status' => ['alias' => 'message'],
        'message' => ['alias' => 'status'],
        'error' => ['show' => false],
        'data' => [
            'alias' => 'payload',
            'fields' => ['data' => ['alias' => 'list'], 'meta' => ['show' => false]],
        ],
    ]]);
    (new LaravelServiceProvider($this->app))->register();

    $page = new LengthAwarePaginator([1, 2], 2, 15, 1);
    expect(Response::success($page, 'OK')->getData(true))->toEqual([
        'code' => HttpResponse::HTTP_OK,
        'message' => 'success',
        'status' => 'OK',
        'payload' => ['list' => [1, 2]],
    ]);
});

enum InvalidExceptionCode: string
{
    case LITERAL = 'Invalid';
    case NUMERIC = '422001';
}

test('registration rejects invalid exception targets', function (mixed $value): void {
    config(['response.exceptions' => [ValidationException::class => $value]]);

    expect(fn () => (new LaravelServiceProvider($this->app))->register())
        ->toThrow(InvalidArgumentException::class, 'response.exceptions.'.ValidationException::class);
})->with([
    'unknown option' => [['http_status' => 422, 'message' => 'Invalid']],
    'wrong status key' => [['status' => 409]],
    'false' => [false],
    'empty array' => [[]],
    'bare enum' => [ResponseEnum::VALIDATION_FAILED],
    'bare status' => [422],
    'integer code' => [['code' => 422001]],
    'literal string enum' => [['code' => InvalidExceptionCode::LITERAL]],
    'numeric string enum' => [['code' => InvalidExceptionCode::NUMERIC]],
    'null code' => [['http_status' => 422, 'code' => null]],
    'null status' => [['http_status' => null, 'code' => ResponseEnum::VALIDATION_FAILED]],
    'string status' => [['http_status' => '422']],
    'success status' => [['http_status' => 200]],
    'redirect status' => [['http_status' => 399]],
    'invalid status' => [['http_status' => 600, 'code' => ResponseEnum::VALIDATION_FAILED]],
    'null' => [null],
    'true' => [true],
]);

test('invalid runtime status mappings fall back to the original exception status', function (mixed $rule): void {
    config(['response.exceptions' => [422 => $rule]]);
    Route::get('/invalid', fn () => throw ValidationException::withMessages(['email' => 'Required']));

    $this->getJson('/invalid')->assertUnprocessable()
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('code', HttpResponse::HTTP_UNPROCESSABLE_ENTITY)
        ->assertJsonPath('message', 'Required');
})->with([
    'false' => [false],
    'invalid status' => [['http_status' => HttpResponse::HTTP_OK]],
    'literal enum' => [['code' => InvalidExceptionCode::LITERAL]],
    'raw code' => [['code' => 422001]],
]);

test('registration accepts independent status and enum overrides and ignores unrelated host options', function (): void {
    config(['response.codes' => [], 'response.exceptions' => [
        ValidationException::class => ['http_status' => 409, 'code' => ResponseEnum::ZERO],
        400 => ['code' => ResponseEnum::CLIENT_PARAMETER_ERROR],
        599 => ['http_status' => 503],
    ]]);
    (new LaravelServiceProvider($this->app))->register();
    Route::get('/form', fn (): never => throw ValidationException::withMessages(['email' => 'Required']));

    $this->getJson('/form')->assertConflict()->assertJsonPath('code', 0)->assertJsonPath('error.email.0', 'Required');
});

test('invalid response settings are rejected during registration', function (string $key, mixed $value) {
    config(["response.{$key}" => $value]);

    expect(fn () => (new LaravelServiceProvider($this->app))->register())
        ->toThrow(InvalidArgumentException::class, "response.{$key}");
})->with([
    'non-array rules' => ['exceptions', false],
    'false status rule' => ['exceptions.401', false],
    'success status' => ['exceptions.200', ['http_status' => 400]],
    'redirect' => ['exceptions.399', ['http_status' => 400]],
    'invalid HTTP status' => ['exceptions.600', ['http_status' => 500]],
    'client range' => ['exceptions.4xx', ['code' => ResponseEnum::CLIENT_PARAMETER_ERROR]],
    'server range' => ['exceptions.5xx', ['http_status' => 500]],
    'invalid exception type' => ['exceptions.'.stdClass::class, ['http_status' => 500]],
    'exception interface' => ['exceptions.'.Throwable::class, ['http_status' => 500]],
    'unknown exception type' => ['exceptions.MissingException', ['http_status' => 500]],
    'leading namespace separator' => ['exceptions.\\DomainException', ['http_status' => 409]],
    'incorrect exception case' => ['exceptions.domainexception', ['http_status' => 409]],
    'unsupported error_http_status' => ['error_http_status', 201],
    'null error_http_status' => ['error_http_status', null],
    'string error_http_status' => ['error_http_status', '200'],
    'boolean true error_http_status' => ['error_http_status', true],
    'invalid handler switch' => ['exception_handler', ['enabled' => false]],
    'invalid format' => ['format', false],
    'legacy list' => ['format.list', ['data' => 'items']],
    'legacy boolean' => ['format.error', false],
    'legacy string' => ['format.message', 'msg'],
    'null at registration' => ['format.error', null],
    'invalid fields' => ['format.data.fields', false],
    'unknown list field' => ['format.data.fields.status', ['show' => false]],
    'unknown option' => ['format.message.visible', false],
    'invalid visibility' => ['format.data.show', 0],
    'invalid nested visibility' => ['format.data.fields.meta.show', 'false'],
    'fields on another top-level field' => ['format.error.fields', []],
    'unsupported depth' => ['format.data.fields.data.fields', []],
    'dotted list key' => ['format', ['data.data' => ['alias' => 'items']]],
    'nested data alias' => ['format.data', ['meta' => false]],
    'numeric alias' => ['format.message.alias', '0'],
    'numeric list alias' => ['format.data.fields.data.alias', '123'],
    'negative integer alias' => ['format.status.alias', '-1'],
    'invalid alias' => ['format.message.alias', ''],
    'null alias' => ['format.message.alias', null],
    'cross-level alias' => ['format.message.alias', 'data.message'],
    'legacy destination path' => ['format.data.fields.data.alias', 'data.list'],
    'hidden error escape' => ['format', ['error' => ['show' => false], 'error.message' => 'detail']],
    'business field' => ['format', ['data.private' => false]],
    'nested alias overwrites metadata' => ['format.data.fields', ['data' => ['alias' => 'meta']]],
    'nested alias collision' => ['format.data.fields', ['data' => ['alias' => 'items'], 'meta' => ['alias' => 'items']]],
    'duplicate alias' => ['format', ['message' => ['alias' => 'result'], 'status' => ['alias' => 'result']]],
    'alias overwrites an unchanged field' => ['format', ['message' => ['alias' => 'code']]],
    'nested format' => ['format.config', ['message' => ['alias' => 'msg']]],
]);

test('package discovery leaves the global Laravel response facade intact', function () {
    $package = json_decode(file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $aliases = $package['extra']['laravel']['aliases'] ?? [];

    expect($aliases)->not->toHaveKey('Response')
        ->and(\Response::json(['id' => 1])->getData(true))->toBe(['id' => 1]);
});

test('partial formatting shows public validation messages and hides model details in production', function (): void {
    config([
        'app.debug' => false,
        'response.format' => ['message' => ['alias' => 'msg']],
        'response.exceptions' => [NotFoundHttpException::class => ['code' => ResponseEnum::MODEL_NOT_FOUND]],
    ]);
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('PrivateModel', 42));
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Required']));

    $missing = $this->getJson('/model')->assertNotFound()->assertJsonPath('msg', '数据未找到')
        ->assertDontSee('PrivateModel');
    expect($missing->getData()->error)->toEqual(new stdClass);
    $this->getJson('/validation')->assertUnprocessable()->assertJsonPath('msg', 'Required')->assertJsonPath('error.email.0', 'Required');
});

test('toggling visibility preserves aliases for messages and nested fields', function () {
    config(['response.format' => [
        'message' => ['alias' => 'msg', 'show' => false],
        'data' => ['fields' => ['meta' => ['alias' => 'info', 'show' => false]]],
    ]]);
    (new LaravelServiceProvider($this->app))->register();
    $page = new LengthAwarePaginator([1], 1, 15, 1);

    $hidden = Response::success($page, 'Done')->getData(true);
    expect($hidden)->not->toHaveKeys(['message', 'msg'])
        ->and($hidden['data'])->toBe(['data' => [1]]);
    $this->getJson('/missing')->assertJsonMissingPath('msg');

    config(['response.format.message.show' => true, 'response.format.data.fields.meta.show' => true]);
    expect(Response::success($page, 'Done')->getData(true))
        ->toHaveKey('msg', 'Done')->toHaveKey('data.info.pagination.total', 1);
    $this->getJson('/missing')->assertJsonPath('msg', 'Not Found');
});

test('list options can be changed independently using Laravel dot notation', function () {
    $page = new LengthAwarePaginator([1], 1, 15, 1);
    config(['response.format.data.alias' => 'payload', 'response.format.data.fields.data.alias' => 'rows']);
    expect(Response::success($page)->getData(true)['payload'])->toHaveKeys(['rows', 'meta']);

    config(['response.format.data.fields.meta.show' => false]);
    expect(Response::success($page)->getData(true)['payload'])->toBe(['rows' => [1]]);
    $this->getJson('/missing')->assertNotFound()->assertJsonStructure(['payload']);
});

test('an already resolved formatter honors runtime changes for the facade and handler', function () {
    $formatter = app(Format::class);
    expect(Response::ok()->getData(true))->toHaveKey('error');

    config(['response.format' => ['message' => ['alias' => 'msg'], 'error' => ['show' => false]]]);
    app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_CONFLICT => 'Duplicate'], 'en');
    app()->setLocale('en');
    Route::get('/conflict', fn () => abort(HttpResponse::HTTP_CONFLICT));

    $failure = Response::fail(errors: ['private' => 'hidden'], httpStatus: HttpResponse::HTTP_CONFLICT);
    expect($failure->status())->toBe(HttpResponse::HTTP_CONFLICT)
        ->and($failure->getData(true))->toHaveKey('msg', 'Duplicate')->not->toHaveKey('error');
    $this->getJson('/conflict')->assertConflict()->assertJsonPath('msg', 'Duplicate')->assertJsonMissingPath('error');

    config(['response.format' => ['error' => ['alias' => 'details']]]);
    expect(app(Format::class))->toBe($formatter)
        ->and($formatter->format(HttpResponse::HTTP_CONFLICT)->status())->toBe(HttpResponse::HTTP_CONFLICT)
        ->and(Response::ok()->getData(true))->toHaveKey('details');
});

test('aliases include only visible fields and restore defaults for unset options', function () {
    config(['response.format' => [
        'message' => ['alias' => 'msg'],
        'status' => ['show' => false],
        'error' => ['alias' => 'details'],
        'data' => ['fields' => ['data' => ['alias' => 'rows'], 'meta' => ['show' => false]]],
    ]]);
    $page = new LengthAwarePaginator([42], 1, 15, 1);
    expect(Response::success($page, 'Done')->getData(true))->toBe([
        'code' => 200,
        'msg' => 'Done',
        'data' => ['rows' => [42]],
        'details' => [],
    ]);

    unset(app('config')['response.format.message.alias'], app('config')['response.format.data.fields.meta.show']);
    $payload = Response::success($page, 'Done')->getData(true);
    expect($payload)->toHaveKey('message', 'Done')->not->toHaveKey('msg')
        ->and($payload['data'])->toHaveKey('rows', [42])->toHaveKey('meta.pagination.total', 1);
});

test('unsetting the error flag restores public business errors', function (): void {
    config(['app.debug' => false, 'response.format.error.show' => false]);
    unset(app('config')['response.format.error.show']);
    expect(Response::fail(errors: ['reason' => 'invalid'])->getData(true))->toHaveKey('error.reason', 'invalid');
});

test('unsetting an error flag does not reveal model identifiers', function () {
    config([
        'app.debug' => false, 'response.format.error.show' => false,
        'response.exceptions' => [NotFoundHttpException::class => ['code' => ResponseEnum::MODEL_NOT_FOUND]],
    ]);
    unset(app('config')['response.format.error.show']);
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('InternalModel', 42));
    $this->getJson('/model')->assertNotFound()->assertJsonPath('code', 404001)
        ->assertDontSee('InternalModel')->assertJsonPath('error', []);
});

test('invalid runtime error aliases cannot expose model identifiers or replace the message', function (string $alias) {
    config(['app.debug' => false, 'response.format.error.alias' => $alias]);
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('TestModel', 17));

    $this->getJson('/model')->assertNotFound()->assertDontSee('TestModel')
        ->assertJsonPath('message', 'Not Found');
})->with(['empty' => [''], 'duplicate' => ['message'], 'numeric' => ['1'], 'dotted' => ['a.b']]);

test('a 403 shortcut keeps its HTTP status with a partial host configuration', function (): void {
    config(['response' => ['format' => ['code' => ['show' => false]]]]);
    (new LaravelServiceProvider($this->app))->register();

    $response = Response::errorForbidden();

    expect($response->status())->toBe(403)
        ->and($response->getData(true))->not->toHaveKey('code');
});

test('error_http_status changes only the HTTP status of formatted exceptions', function (int|false $override): void {
    config([
        'app.debug' => false,
        'response.error_http_status' => $override,
        'response.exceptions' => [422 => ['code' => ResponseEnum::VALIDATION_FAILED]],
    ]);
    (new LaravelServiceProvider($this->app))->register();
    Route::get('/form', fn (): never => throw ValidationException::withMessages(['email' => 'Invalid']));
    Route::get('/down', fn () => abort(503, 'private_marker', ['Retry-After' => '30']));
    Route::get('/native', fn (): never => abort(response()->json(['custom' => true], 403)));

    $this->getJson('/form')->assertStatus($override ?: 422)
        ->assertJsonPath('status', 'error')->assertJsonPath('code', 422001)
        ->assertJsonPath('message', '验证失败')->assertJsonPath('error.email.0', 'Invalid');
    $this->getJson('/down')->assertStatus($override ?: 503)->assertHeader('Retry-After', '30')
        ->assertJsonPath('status', 'fail')->assertJsonPath('code', 503)
        ->assertJsonPath('message', 'Service Unavailable')->assertDontSee('private_marker');
    $this->getJson('/native')->assertForbidden()->assertExactJson(['custom' => true]);
})->with([false, 200, 500]);

test('the Laravel fallback locale supplies missing status and business translations', function (): void {
    app('translator')->setFallback('zh_CN');
    app()->setLocale('fr');

    expect(Response::ok()->getData()->message)->toBe('操作成功')
        ->and(Response::errorUnauthorized(code: ResponseEnum::UNAUTHENTICATED)->getData()->message)->toBe('请先登录');
});

test('an unset exception map restores default handling', function () {
    unset(app('config')['response.exceptions']);
    $this->getJson('/missing')->assertNotFound()->assertJsonPath('message', 'Not Found');
});

test('runtime type errors fall back without breaking exception rendering', function (mixed $rules): void {
    config(['response.exceptions' => $rules]);
    Route::get('/unauthorized', fn () => abort(HttpResponse::HTTP_UNAUTHORIZED));
    $this->getJson('/unauthorized')->assertUnauthorized()->assertJsonPath('message', '授权失败');
})->with([42, new stdClass]);

test('runtime alias conflicts reset only their level without restoring hidden fields', function () {
    config(['response.format' => [
        'data' => ['alias' => 'code', 'fields' => ['data' => ['alias' => 'rows']]],
        'code' => ['alias' => 'same'],
        'status' => ['alias' => 'same'],
        'message' => ['alias' => 'msg'],
        'error' => ['show' => false],
    ]]);
    $page = new LengthAwarePaginator([42], 1, 15, 1);
    $result = Response::success($page, 'ok')->getData(true);
    expect($result)->toMatchArray(['status' => 'success', 'code' => HttpResponse::HTTP_OK, 'message' => 'ok'])
        ->not->toHaveKeys(['msg', 'error'])
        ->and($result['data']['rows'])->toBe([42])
        ->and($result['data']['meta']['pagination']['total'])->toBe(1);

    config(['response.format' => ['data' => ['alias' => 'payload', 'fields' => ['data' => ['alias' => 'meta']]]]]);
    expect(Response::success($page)->getData(true)['payload'])->toHaveKey('data', [42])->toHaveKey('meta.pagination.total', 1);
});

test('invalid runtime field names fall back without enabling hidden fields', function () {
    config(['response.format' => [
        'data' => ['show' => false, 'alias' => 'bad.name'],
        'code' => ['alias' => 'bad.name'],
        'message' => ['alias' => 1],
        'error' => ['alias' => '123'],
    ]]);
    expect(Response::fail('bad', errors: ['field' => 'email'], httpStatus: HttpResponse::HTTP_BAD_REQUEST)->getData(true))
        ->toBe(['status' => 'error', 'code' => HttpResponse::HTTP_BAD_REQUEST, 'message' => 'bad', 'error' => ['field' => 'email']]);
});
