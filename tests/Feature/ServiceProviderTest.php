<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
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
        'exceptions' => [ValidationException::class => false],
    ]]);
    (new LaravelServiceProvider($this->app))->register();

    $failure = Response::fail('Invalid', HttpResponse::HTTP_UNPROCESSABLE_ENTITY, ['email' => ['Invalid']]);

    expect(config('response.exceptions.'.ValidationException::class))->toBeFalse()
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

test('the default handler and facade honor a mixed exception map after registration', function (): void {
    config(['response' => ['exceptions' => [
        404 => ResponseEnum::MODEL_NOT_FOUND,
        ValidationException::class => ResponseEnum::VALIDATION_FAILED,
    ]]]);
    (new LaravelServiceProvider($this->app))->register();
    Route::get('/form', fn (): never => throw ValidationException::withMessages(['name' => 'Required']));

    $this->getJson('/missing')->assertNotFound()->assertJsonPath('code', 404001);
    $this->getJson('/form')->assertUnprocessable()->assertJsonPath('code', 422001);
    expect(Response::ok('ok')->getData(true)['status'])->toBe('success');
});

test('disabling exception handling preserves the host binding and response facade', function () {
    $handler = new Handler($this->app);
    $this->app->instance(ExceptionHandler::class, $handler);
    config(['response' => ['exception_handler' => false]]);

    (new LaravelServiceProvider($this->app))->register();

    expect(app(ExceptionHandler::class))->toBe($handler)
        ->and(Response::ok('ok')->getData()->status)->toBe('success');
    $this->getJson('/missing')->assertNotFound()->assertJsonMissingPath('code');
});

test('an application formatter binding handles both normal responses and exceptions', function () {
    config(['app.debug' => false]);
    $custom = new class extends Format
    {
        #[Override]
        public function make(
            mixed $data = null,
            string $message = '',
            int|BackedEnum $code = HttpResponse::HTTP_OK,
            array|object|null $error = null,
        ): JsonResponse {
            [, $httpStatus] = self::resolveCode($code);

            return new JsonResponse(['custom' => $message, 'error' => $error], $httpStatus);
        }
    };
    $this->app->instance(Format::class, $custom);
    (new LaravelServiceProvider($this->app))->register();

    expect(Response::ok('hello')->getData(true))->toBe(['custom' => 'hello', 'error' => null]);
    expect(Response::fail('failed')->getData(true))->toBe(['custom' => 'failed', 'error' => null]);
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
    case SUCCESS = '201001';
    case FALLBACK = '300001';
}

test('an invalid exception mapping does not interrupt registration or change the original status', function (mixed $value): void {
    config(['response.exceptions' => [ValidationException::class => $value]]);

    (new LaravelServiceProvider($this->app))->register();
    Route::get('/invalid', fn (): never => throw ValidationException::withMessages(['email' => 'Required']));

    $this->getJson('/invalid')->assertUnprocessable()->assertJsonPath('code', 422)->assertJsonPath('error.email.0', 'Required');
})->with([
    'legacy message' => [['message' => 'Invalid']],
    'nested enum' => [['code' => ResponseEnum::VALIDATION_FAILED]],
    'empty array' => [[]],
    'literal string' => ['Invalid'],
    'literal enum' => [InvalidExceptionCode::LITERAL],
    'success enum' => [ResponseEnum::SERVICE_LOGIN_SUCCESS],
    'string success enum' => [InvalidExceptionCode::SUCCESS],
    'fallback success enum' => [InvalidExceptionCode::FALLBACK],
    'raw business code' => [422001],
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
    'success enum' => [ResponseEnum::SERVICE_LOGIN_SUCCESS],
    'literal enum' => [InvalidExceptionCode::LITERAL],
    'raw code' => [HttpResponse::HTTP_OK],
]);

test('unused or invalid exception settings leave validation responses intact', function (string $key, mixed $value): void {
    config(["response.{$key}" => $value]);
    (new LaravelServiceProvider($this->app))->register();
    Route::get('/form', fn (): never => throw ValidationException::withMessages(['email' => 'Required']));

    $this->getJson('/form')->assertUnprocessable()->assertJsonPath('code', 422);
})->with([
    'singular exception key' => ['exception', []],
    'non-array rules' => ['exceptions', false],
    'success HTTP status' => ['exceptions.200', ResponseEnum::SYSTEM_ERROR],
    'invalid HTTP status' => ['exceptions.600', ResponseEnum::SYSTEM_ERROR],
    'invalid HTTP mapping' => ['exceptions.422', ResponseEnum::SERVICE_REGISTER_SUCCESS],
    'non-numeric status key' => ['exceptions.4xx', ResponseEnum::CLIENT_PARAMETER_ERROR],
    'invalid exception type' => ['exceptions.'.stdClass::class, false],
    'unknown exception type' => ['exceptions.MissingException', ResponseEnum::SYSTEM_ERROR],
]);

test('invalid response settings are rejected during registration', function (string $key, mixed $value) {
    config(["response.{$key}" => $value]);

    expect(fn () => (new LaravelServiceProvider($this->app))->register())
        ->toThrow(InvalidArgumentException::class, "response.{$key}");
})->with([
    'unsupported error_code' => ['error_code', 201],
    'string error_code' => ['error_code', '200'],
    'boolean true error_code' => ['error_code', true],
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
        'response.exceptions' => [NotFoundHttpException::class => ResponseEnum::MODEL_NOT_FOUND],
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

    $failure = Response::fail(code: HttpResponse::HTTP_CONFLICT, errors: ['private' => 'hidden']);
    expect($failure->status())->toBe(HttpResponse::HTTP_CONFLICT)
        ->and($failure->getData(true))->toHaveKey('msg', 'Duplicate')->not->toHaveKey('error');
    $this->getJson('/conflict')->assertConflict()->assertJsonPath('msg', 'Duplicate')->assertJsonMissingPath('error');

    config(['response.format' => ['error' => ['alias' => 'details']]]);
    expect(app(Format::class))->toBe($formatter)
        ->and($formatter->make(code: HttpResponse::HTTP_CONFLICT)->status())->toBe(HttpResponse::HTTP_CONFLICT)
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
        'response.exceptions' => [NotFoundHttpException::class => ResponseEnum::MODEL_NOT_FOUND],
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

test('error_code changes only the HTTP status of formatted exceptions', function (int|false $override): void {
    config([
        'app.debug' => false,
        'response.error_code' => $override,
        'response.exceptions' => [422 => ResponseEnum::VALIDATION_FAILED, 403 => false],
    ]);
    (new LaravelServiceProvider($this->app))->register();
    Route::get('/form', fn (): never => throw ValidationException::withMessages(['email' => 'Invalid']));
    Route::get('/down', fn () => abort(503, 'private_marker', ['Retry-After' => '30']));
    Route::get('/native', fn () => abort(403));

    $this->getJson('/form')->assertStatus($override ?: 422)
        ->assertJsonPath('status', 'error')->assertJsonPath('code', 422001)
        ->assertJsonPath('message', '验证失败')->assertJsonPath('error.email.0', 'Invalid');
    $this->getJson('/down')->assertStatus($override ?: 503)->assertHeader('Retry-After', '30')
        ->assertJsonPath('status', 'fail')->assertJsonPath('code', 503)
        ->assertJsonPath('message', 'Service Unavailable')->assertDontSee('private_marker');
    $this->getJson('/native')->assertForbidden()->assertJsonMissingPath('code');
})->with([false, 200, 500]);

test('the Laravel fallback locale supplies missing status and business translations', function (): void {
    app('translator')->setFallback('zh_CN');
    app()->setLocale('fr');

    expect(Response::ok()->getData()->message)->toBe('操作成功')
        ->and(Response::fail(code: ResponseEnum::UNAUTHENTICATED)->getData()->message)->toBe('请先登录');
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

test('runtime alias conflicts preserve unaffected settings and never overwrite data', function () {
    config(['response.format' => [
        'data' => ['alias' => 'code', 'fields' => ['data' => ['alias' => 'meta']]],
        'code' => ['alias' => 'same'],
        'status' => ['alias' => 'same'],
        'message' => ['alias' => 'msg'],
    ]]);
    $page = new LengthAwarePaginator([42], 1, 15, 1);
    $result = Response::success($page, 'ok')->getData(true);
    expect($result)->toMatchArray(['status' => 'success', 'code' => HttpResponse::HTTP_OK, 'msg' => 'ok'])
        ->and($result['data']['data'])->toBe([42])
        ->and($result['data']['meta']['pagination']['total'])->toBe(1);
});

test('invalid runtime field names fall back without enabling hidden fields', function () {
    config(['response.format' => [
        'data' => ['show' => false, 'alias' => 'bad.name'],
        'code' => ['alias' => 'bad.name'],
        'message' => ['alias' => 1],
        'error' => ['alias' => '123'],
    ]]);
    expect(Response::fail('bad', HttpResponse::HTTP_BAD_REQUEST, ['field' => 'email'])->getData(true))
        ->toBe(['status' => 'error', 'code' => HttpResponse::HTTP_BAD_REQUEST, 'message' => 'bad', 'error' => ['field' => 'email']]);
});
