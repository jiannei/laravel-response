<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response as AccessResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Http\Exceptions\Handler;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Support\Format;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

test('handler renders validation exceptions through the module', function () {
    Route::get('/validation', function () {
        throw ValidationException::withMessages([
            'email' => ['The email field is required.'],
        ]);
    });

    $this->getJson('/validation')
        ->assertUnprocessable()
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('code', HttpResponse::HTTP_UNPROCESSABLE_ENTITY)
        ->assertJsonPath('message', 'The email field is required.')
        ->assertJsonPath('error.email.0', 'The email field is required.');
});

test('validation keeps its custom status unless mapped to a business code', function () {
    Route::get('/duplicate', fn () => throw ValidationException::withMessages(['email' => 'Duplicate'])
        ->status(HttpResponse::HTTP_CONFLICT));

    $this->getJson('/duplicate')->assertConflict()
        ->assertJsonPath('code', HttpResponse::HTTP_CONFLICT)
        ->assertJsonPath('message', 'Duplicate');
    config(['response.exceptions' => [ValidationException::class => ResponseEnum::VALIDATION_FAILED]]);
    $this->getJson('/duplicate')->assertUnprocessable()->assertJsonPath('code', 422001);
});

test('production validation errors hide messages and fields if either status is 5xx', function (
    int $status,
    ?ResponseEnum $rule,
    ?string $details,
) {
    config([
        'app.debug' => false,
        'response.format.error' => ['alias' => $details ?? 'error', 'show' => $details !== null],
        'response.exceptions' => $rule ? [ValidationException::class => $rule] : [],
    ]);
    Route::get('/validation', fn () => throw ValidationException::withMessages([
        'email' => ['private_marker', 'another_marker'],
    ])->status($status));

    $expected = Response::fail(code: $rule ?? $status);
    $response = $this->getJson('/validation')->assertStatus($expected->status())
        ->assertJsonPath('code', $rule?->value ?? $status)
        ->assertJsonPath('message', $expected->getData()->message)
        ->assertDontSee('private_marker')->assertDontSee('another_marker');
    if ($details === null) {
        $response->assertJsonMissingPath('error');
    } else {
        expect($response->getData()->details)->toEqual(new stdClass);
    }
})->with([
    'custom status, hidden details' => [HttpResponse::HTTP_SERVICE_UNAVAILABLE, null, null],
    'custom status, visible details' => [HttpResponse::HTTP_SERVICE_UNAVAILABLE, null, 'details'],
    'client error mapped to server error' => [HttpResponse::HTTP_UNPROCESSABLE_ENTITY, ResponseEnum::UNAVAILABLE, 'details'],
    'server error mapped to client error' => [HttpResponse::HTTP_SERVICE_UNAVAILABLE, ResponseEnum::VALIDATION_FAILED, 'details'],
]);

test('validation retains field messages for client errors and debugging', function (int $status, bool $debug) {
    config(['app.debug' => $debug, 'response.format.error.show' => true]);
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Invalid'])
        ->status($status));

    $this->getJson('/validation')->assertStatus($status)
        ->assertJsonPath('message', 'Invalid')->assertJsonPath('error.email.0', 'Invalid');
})->with([
    [HttpResponse::HTTP_NOT_FOUND, false],
    [HttpResponse::HTTP_CONFLICT, false],
    [HttpResponse::HTTP_UNPROCESSABLE_ENTITY, false],
    [HttpResponse::HTTP_SERVICE_UNAVAILABLE, true],
]);

test('hiding the error field keeps the first validation message', function () {
    $this->useResponseConfig([
        'format' => ['error' => ['show' => false]],
    ]);

    Route::get('/validation-hidden', function () {
        throw ValidationException::withMessages([
            'email' => ['The email field is required.'],
        ]);
    });

    $this->getJson('/validation-hidden')
        ->assertUnprocessable()
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('message', 'The email field is required.')
        ->assertJsonMissingPath('error');
});

test('handler renders authentication exceptions through the module', function () {
    Route::get('/auth', function () {
        throw new AuthenticationException('Login required.');
    });

    $this->getJson('/auth')
        ->assertUnauthorized()
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('code', HttpResponse::HTTP_UNAUTHORIZED)
        ->assertJsonPath('message', 'Login required.');
});

test('handler keeps the status and message of unconfigured http exceptions', function () {
    Route::get('/teapot', fn () => abort(HttpResponse::HTTP_I_AM_A_TEAPOT, 'Teapot'));

    $this->getJson('/teapot')
        ->assertStatus(HttpResponse::HTTP_I_AM_A_TEAPOT)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('code', HttpResponse::HTTP_I_AM_A_TEAPOT)
        ->assertJsonPath('message', 'Teapot')
        ->assertJsonPath('error.message', 'Teapot');
});

test('mapped HTTP exceptions preserve Unicode and response headers', function (int|BackedEnum $case, string $message) {
    $this->useResponseConfig([
        'exceptions' => [UnauthorizedHttpException::class => $case],
    ]);

    Route::get('/unauthorized', fn () => throw new UnauthorizedHttpException('Bearer', 'Original'));

    $response = $this->getJson('/unauthorized');
    $response->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertJsonPath('code', $case instanceof BackedEnum ? $case->value : $case)->assertJsonPath('message', $message);

    expect($response->getContent())->toContain($message);
})->with([
    'business code' => [ResponseEnum::UNAUTHENTICATED, '请先登录'],
    'HTTP status' => [HttpResponse::HTTP_UNAUTHORIZED, '授权失败'],
]);

test('production HTTP server errors never expose the exception, even through aliases', function (int $status, ?string $details) {
    config([
        'app.debug' => false,
        'response.format.error' => ['alias' => $details ?? 'error', 'show' => $details !== null],
        'response.format.message.alias' => 'msg',
    ]);
    Route::get('/down', fn () => abort($status, 'private_marker', ['Retry-After' => '30']));

    $response = $this->getJson('/down')->assertStatus($status)->assertHeader('Retry-After', '30')
        ->assertJsonPath('status', 'fail')->assertJsonPath('code', $status)
        ->assertJsonPath('msg', Response::fail(code: $status)->getData()->msg)
        ->assertDontSee('private_marker');
    if ($details === null) {
        $response->assertJsonMissingPath('error');
    } else {
        expect($response->getData()->$details)->toEqual(new stdClass);
    }
})->with([
    [HttpResponse::HTTP_INTERNAL_SERVER_ERROR, null],
    [HttpResponse::HTTP_BAD_GATEWAY, 'error'],
    [HttpResponse::HTTP_SERVICE_UNAVAILABLE, null],
    [HttpResponse::HTTP_SERVICE_UNAVAILABLE, 'details'],
    [HttpResponse::HTTP_GATEWAY_TIMEOUT, 'error'],
]);

test('a production HTTP error uses its translated message while debug mode keeps the original', function () {
    config(['app.debug' => false, 'response.format.error.show' => true]);
    app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_SERVICE_UNAVAILABLE => '暂不可用'], 'zh_CN');
    Route::get('/down', fn () => abort(HttpResponse::HTTP_SERVICE_UNAVAILABLE, 'private_marker'));
    Route::get('/client', fn () => abort(HttpResponse::HTTP_I_AM_A_TEAPOT, 'Teapot'));

    $this->getJson('/down')->assertServiceUnavailable()->assertJsonPath('message', '暂不可用')->assertDontSee('private_marker');
    $this->getJson('/client')->assertStatus(HttpResponse::HTTP_I_AM_A_TEAPOT)
        ->assertJsonPath('message', 'Teapot')->assertJsonPath('error', []);
    config(['app.debug' => true]);
    $this->getJson('/down')->assertJsonPath('message', 'private_marker')->assertJsonPath('error.message', 'private_marker');
});

test('production 4xx mappings never expose the original message in error', function (): void {
    config(['app.debug' => false, 'response.exceptions' => [400 => ResponseEnum::CLIENT_PARAMETER_ERROR]]);
    Route::get('/bad-input', fn (): never => abort(400, 'private_marker'));

    $result = $this->getJson('/bad-input')->assertBadRequest()
        ->assertJsonPath('message', '参数错误')
        ->assertDontSee('private_marker');

    expect($result->getData()->error)->toEqual(new stdClass);
});

test('server errors stay private when the business code changes the HTTP status', function (
    int $source,
    BackedEnum $mapped,
    int $expected,
) {
    config([
        'app.debug' => false,
        'response.format.error.alias' => 'details',
        'response.exceptions' => [$source => $mapped],
    ]);
    app('translator')->addLines(['enums.'.$mapped::class.'.'.$mapped->name => 'Public message'], 'zh_CN');
    Route::get('/mapped', fn () => abort($source, 'private_marker'));

    $this->getJson('/mapped')->assertStatus($expected)->assertJsonPath('code', $mapped->value)
        ->assertDontSee('private_marker')->assertJsonPath('message', 'Public message');
})->with([
    [HttpResponse::HTTP_SERVICE_UNAVAILABLE, ResponseEnum::UNAVAILABLE, HttpResponse::HTTP_SERVICE_UNAVAILABLE],
    [HttpResponse::HTTP_SERVICE_UNAVAILABLE, ResponseEnum::MODEL_NOT_FOUND, HttpResponse::HTTP_NOT_FOUND],
    [HttpResponse::HTTP_FORBIDDEN, ResponseEnum::SYSTEM_ERROR, HttpResponse::HTTP_INTERNAL_SERVER_ERROR],
]);

test('a custom formatter receives no protected exception details in production', function (int $status) {
    config(['app.debug' => false, 'response.format.message.show' => false, 'response.format.error.show' => true]);
    $this->mock(Format::class)->shouldReceive('make')
        ->once()->with(null, '', $status, null)->andReturn(response()->json(['public' => true], $status));
    Route::get('/down', fn () => abort($status, 'private_marker'));

    $this->getJson('/down')->assertStatus($status)->assertExactJson(['public' => true]);
})->with([HttpResponse::HTTP_NOT_FOUND, HttpResponse::HTTP_SERVICE_UNAVAILABLE]);

test('a mapped server error without a translation falls back to public HTTP text', function () {
    app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_SERVICE_UNAVAILABLE => '暂不可用'], 'zh_CN');
    config([
        'app.debug' => false,
        'response.format.error.show' => true,
        'response.exceptions' => [503 => ResponseEnum::UNAVAILABLE],
    ]);
    Route::get('/down', fn () => abort(HttpResponse::HTTP_SERVICE_UNAVAILABLE, 'private_marker', ['Retry-After' => '30']));

    $this->getJson('/down')->assertServiceUnavailable()->assertHeader('Retry-After', '30')
        ->assertJsonPath('code', 5030001)->assertJsonPath('message', 'Service Unavailable')
        ->assertDontSee('private_marker');
});

test('handler renders generic throwables through the module', function () {
    Route::get('/boom', function () {
        throw new RuntimeException('boom');
    });

    $this->getJson('/boom')
        ->assertInternalServerError()
        ->assertJsonPath('status', 'fail')
        ->assertJsonPath('code', HttpResponse::HTTP_INTERNAL_SERVER_ERROR)
        ->assertJsonPath('message', 'Internal Server Error');
});

test('handler falls through when the exception is opted out', function () {
    $this->useResponseConfig([
        'exceptions' => [
            NotFoundHttpException::class => false,
        ],
    ]);

    Route::get('/missing-opt-out', fn () => abort(HttpResponse::HTTP_NOT_FOUND, 'Original message'));

    $this->getJson('/missing-opt-out')
        ->assertNotFound()
        ->assertJsonMissingPath('status')
        ->assertJsonPath('message', 'Original message');
});

test('validation opt-out maps to the parent invalidJson hook', function () {
    $this->useResponseConfig([
        'exceptions' => [
            ValidationException::class => false,
        ],
    ]);

    Route::get('/validation-opt-out', function () {
        throw ValidationException::withMessages([
            'email' => ['The email field is required.'],
        ]);
    });

    $this->getJson('/validation-opt-out')
        ->assertUnprocessable()
        ->assertJsonMissingPath('status')
        ->assertJsonStructure(['message', 'errors']);
});

test('authentication opt-out maps to the parent unauthenticated hook', function () {
    $this->useResponseConfig([
        'exceptions' => [
            AuthenticationException::class => false,
        ],
    ]);

    Route::get('/auth-opt-out', function () {
        throw new AuthenticationException('Login required.');
    });

    $this->getJson('/auth-opt-out')
        ->assertUnauthorized()
        ->assertJsonMissingPath('status')
        ->assertJsonPath('message', 'Login required.');
});

test('non-json authentication requests still redirect', function () {
    Route::get('/login', fn () => 'login-page')->name('login');
    Route::get('/auth-web', function () {
        throw new AuthenticationException('Login required.');
    });

    $this->get('/auth-web')->assertRedirect('/login');
});

test('the prepared HTTP opt-out applies to both model and route 404s', function () {
    $this->useResponseConfig(['exceptions' => [
        ModelNotFoundException::class => ResponseEnum::MODEL_NOT_FOUND,
        NotFoundHttpException::class => false,
    ]]);

    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('Example', 42));

    $this->getJson('/model')->assertNotFound()->assertJsonMissingPath('status');
    $this->getJson('/unknown')->assertNotFound()->assertJsonMissingPath('status');
});

test('a model without an explicit rule inherits the configured HTTP rule', function () {
    $this->useResponseConfig(['exceptions' => [
        NotFoundHttpException::class => ResponseEnum::MODEL_NOT_FOUND,
    ]]);
    Route::get('/model', fn () => throw new ModelNotFoundException);

    $this->getJson('/model')->assertJsonPath('message', '数据未找到')->assertJsonPath('code', 404001);
});

test('the prepared HTTP rule takes priority over an original exception opt-out', function () {
    $this->useResponseConfig(['exceptions' => [
        ModelNotFoundException::class => false,
        NotFoundHttpException::class => ResponseEnum::MODEL_NOT_FOUND,
    ]]);
    Route::get('/model', fn () => throw new ModelNotFoundException);

    $this->getJson('/model')->assertNotFound()->assertJsonPath('code', 404001);
});

test('parent classes, interfaces and previous exceptions do not match a concrete exception', function (): void {
    config(['response.exceptions' => [
        HttpExceptionInterface::class => ResponseEnum::SYSTEM_ERROR,
        HttpException::class => ResponseEnum::CLIENT_PARAMETER_ERROR,
        LogicException::class => ResponseEnum::SYSTEM_UNAVAILABLE,
    ]]);
    Route::get('/limited', fn (): never => throw new TooManyRequestsHttpException(60, 'Slow', new LogicException));

    $this->getJson('/limited')->assertTooManyRequests()->assertJsonPath('code', 429)->assertJsonPath('message', 'Slow');
});

test('only an exact exception class overrides an HTTP status mapping', function (): void {
    config(['response.exceptions' => [
        HttpException::class => false,
        404 => ResponseEnum::MODEL_NOT_FOUND,
        RuntimeException::class => ResponseEnum::SYSTEM_ERROR,
    ]]);
    Route::get('/model', fn (): never => throw new ModelNotFoundException);
    Route::get('/plain', fn (): never => throw new RuntimeException);

    $this->getJson('/model')->assertNotFound()->assertJsonPath('code', 404001);
    $this->getJson('/missing')->assertNotFound()->assertJsonPath('code', 404001);
    $this->getJson('/plain')->assertInternalServerError()->assertJsonPath('code', 500001);
});

test('class opt-out wins over a status mapping regardless of configuration order', function (bool $reverse): void {
    $rules = [
        404 => ResponseEnum::MODEL_NOT_FOUND,
        NotFoundHttpException::class => false,
    ];
    config(['response.exceptions' => $reverse ? array_reverse($rules, true) : $rules]);
    Route::get('/model', fn (): never => throw new ModelNotFoundException);

    $this->getJson('/model')->assertNotFound()->assertJsonMissingPath('code');
    $this->getJson('/missing')->assertNotFound()->assertJsonMissingPath('code');
})->with([true, false]);

test('unmapped HTTP exceptions preserve headers', function () {
    Route::get('/limit', fn () => throw new TooManyRequestsHttpException(30, 'Slow', headers: ['X-Custom' => 'original']));

    $this->getJson('/limit')->assertTooManyRequests()->assertHeader('Retry-After', '30')->assertHeader('X-Custom', 'original');
});

test('an interface rule leaves the original status or its explicit mapping in effect', function (): void {
    Route::get('/limit', fn (): never => throw new TooManyRequestsHttpException(60));
    config(['response.exceptions' => [HttpExceptionInterface::class => false]]);

    $this->getJson('/limit')->assertTooManyRequests()->assertJsonPath('code', 429);

    config(['response.exceptions' => [HttpExceptionInterface::class => false, 429 => ResponseEnum::UNAVAILABLE]]);
    $this->getJson('/limit')->assertServiceUnavailable()->assertJsonPath('code', 5030001);
});

test('authentication respects the application JSON rendering callback', function () {
    app(ExceptionHandler::class)->shouldRenderJsonWhen(fn ($request) => $request->is('api/*'));
    Route::get('/api/auth', fn () => throw new AuthenticationException('Sign in'));
    Route::get('/web/auth', fn () => throw new AuthenticationException('Sign in'));
    Route::get('/login', fn () => 'login')->name('login');

    $this->get('/api/auth')->assertUnauthorized()->assertJsonPath('status', 'error');
    $this->getJson('/web/auth')->assertRedirect('/login');
});

test('error aliases apply to business, server and validation errors', function () {
    $this->useResponseConfig([
        'format' => ['error' => ['alias' => 'details']],
    ]);
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Required']));
    Route::get('/failure', fn () => throw new RuntimeException('Internal'));

    $this->getJson('/validation')->assertJsonPath('details.email.0', 'Required')->assertJsonMissingPath('error');
    $this->getJson('/failure')->assertJsonStructure(['details'])->assertJsonMissingPath('error');
    expect(Response::fail('Bad', HttpResponse::HTTP_BAD_REQUEST, ['reason' => 'Bad'])->getData(true))
        ->toHaveKey('details.reason', 'Bad')->not->toHaveKey('error');
});

test('HTTP exceptions retain protocol headers', function (string $type, string $name, string $value) {
    Route::get('/protocol', fn () => throw match ($type) {
        MethodNotAllowedHttpException::class => new MethodNotAllowedHttpException(['POST']),
        UnauthorizedHttpException::class => new UnauthorizedHttpException('Bearer'),
    });

    $this->getJson('/protocol')->assertHeader($name, $value);
})->with([
    [MethodNotAllowedHttpException::class, 'Allow', 'POST'],
    [UnauthorizedHttpException::class, 'WWW-Authenticate', 'Bearer'],
]);

test('hiding the error field suppresses exception details even in debug mode', function () {
    $this->useResponseConfig(['format' => ['error' => ['show' => false]]]);
    $this->app->instance(ExceptionHandler::class, new class($this->app) extends Handler
    {
        protected function convertExceptionToArray(Throwable $e): array
        {
            throw new LogicException('Hidden exception details should not be built.');
        }
    });
    Route::get('/boom', fn () => throw new RuntimeException('Sensitive'));

    $this->getJson('/boom')->assertInternalServerError()->assertJsonMissingPath('error')->assertDontSee('Sensitive');
});

test('enum mapping localizes authentication exceptions in the active request language', function () {
    $this->useResponseConfig(['exceptions' => [AuthenticationException::class => ResponseEnum::UNAUTHENTICATED]]);
    Route::get('/auth', fn () => throw new AuthenticationException('Original message'));

    $this->getJson('/auth')->assertUnauthorized()->assertJsonPath('code', 401001)->assertJsonPath('message', '请先登录');
    app('translator')->addLines(['enums.'.ResponseEnum::class.'.UNAUTHENTICATED' => 'Please sign in'], 'en');
    app()->setLocale('en');
    $this->getJson('/auth')->assertJsonPath('message', 'Please sign in');
});

test('a mapped validation exception retains field errors and uses the enum code and translation', function (
    ResponseEnum $rule,
    int $status,
    string $message,
) {
    config([
        'app.debug' => false,
        'response.format.error.show' => true,
        'response.exceptions' => [ValidationException::class => $rule],
    ]);
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Required']));

    $this->getJson('/validation')->assertStatus($status)->assertJsonPath('code', $rule->value)
        ->assertJsonPath('message', $message)->assertJsonPath('error.email.0', 'Required');
})->with([
    [ResponseEnum::VALIDATION_FAILED, HttpResponse::HTTP_UNPROCESSABLE_ENTITY, '验证失败'],
    [ResponseEnum::MODEL_NOT_FOUND, HttpResponse::HTTP_NOT_FOUND, '数据未找到'],
]);

test('an untranslated exception uses the mapped status description without exposing the exception message', function () {
    app()->setLocale('en');
    $this->useResponseConfig([
        'exceptions' => [RuntimeException::class => ResponseEnum::MODEL_NOT_FOUND],
        'format' => ['error' => ['show' => false]],
    ]);
    Route::get('/mapped', fn () => throw new RuntimeException('Internal details'));

    $this->getJson('/mapped')->assertNotFound()->assertJsonPath('code', 404001)
        ->assertJsonPath('message', 'Not Found')->assertDontSee('Internal details');
});

test('a Throwable rule does not intercept authentication, validation or routing errors', function (): void {
    expect(config('response.exceptions'))->toBe([]);
    $this->useResponseConfig(['exceptions' => [Throwable::class => ResponseEnum::SYSTEM_ERROR]]);
    Route::get('/auth', fn () => throw new AuthenticationException);
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Required']));

    foreach (['/auth' => 401, '/validation' => 422, '/missing' => 404] as $uri => $status) {
        $this->getJson($uri)->assertStatus($status)->assertJsonPath('code', $status);
    }
});

test('default 404 messages stay localized without exposing the original model or route', function () {
    config(['app.debug' => true, 'response.format.error.show' => true]);
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('Example', 42));
    $this->getJson('/model')->assertNotFound()->assertJsonPath('message', 'Not Found');
    $this->getJson('/missing')->assertNotFound()->assertJsonPath('message', 'Not Found');
    app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_NOT_FOUND => '未找到'], 'zh_CN');
    $this->getJson('/missing')->assertNotFound()->assertJsonPath('message', '未找到');
    $this->getJson('/model')->assertJsonPath('message', '未找到');

    Route::get('/denied', fn () => throw (new AuthorizationException)->asNotFound());
    Route::get('/generic', fn () => throw new HttpException(HttpResponse::HTTP_NOT_FOUND, 'Internal message'));
    $this->getJson('/denied')->assertNotFound()->assertJsonPath('message', '未找到');
    $this->getJson('/generic')->assertNotFound()->assertJsonPath('message', '未找到')
        ->assertJsonPath('error.message', 'Internal message');
});

test('production HTTP 404s hide model, route and authorization details', function (?string $details) {
    config([
        'app.debug' => false,
        'response.format.error' => ['alias' => $details ?? 'error', 'show' => $details !== null],
        'response.format.message.alias' => 'msg',
    ]);
    app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_NOT_FOUND => '未找到'], 'zh_CN');
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('PrivateModel', 987654));
    Route::get('/denied', fn () => AccessResponse::denyAsNotFound('private_policy')->authorize());
    Route::get('/explicit', fn () => abort(HttpResponse::HTTP_NOT_FOUND, 'private_message'));

    foreach (['/model', '/private_route', '/denied', '/explicit'] as $url) {
        $response = $this->getJson($url)->assertNotFound()->assertJsonPath('msg', '未找到')
            ->assertDontSee('PrivateModel')->assertDontSee('987654')->assertDontSee('private_');
        if ($details === null) {
            $response->assertJsonMissingPath('error');
        } else {
            expect($response->getData()->$details)->toEqual(new stdClass);
        }
    }
})->with([null, 'error', 'details']);

test('production HTTP 404s stay private across business code mappings', function (
    int $source,
    ResponseEnum $mapped,
    int $target,
    string $message,
) {
    config([
        'app.debug' => false,
        'response.format.error.alias' => 'details',
        'response.exceptions' => [$source => $mapped],
    ]);
    Route::get('/mapped', fn () => abort($source, 'private_marker', ['X-Request-Id' => 'abc']));

    $response = $this->getJson('/mapped')->assertStatus($target)
        ->assertHeader('X-Request-Id', 'abc')->assertJsonPath('code', $mapped->value)
        ->assertJsonPath('message', $message)->assertDontSee('private_marker');
    expect($response->getData()->details)->toEqual(new stdClass);
})->with([
    [HttpResponse::HTTP_NOT_FOUND, ResponseEnum::CLIENT_PARAMETER_ERROR, HttpResponse::HTTP_BAD_REQUEST, '参数错误'],
    [HttpResponse::HTTP_FORBIDDEN, ResponseEnum::MODEL_NOT_FOUND, HttpResponse::HTTP_NOT_FOUND, '数据未找到'],
]);

test('cached enum configuration preserves the business code and its HTTP status', function () {
    $cache = tempnam(sys_get_temp_dir(), 'response-enums-');
    $config = [
        'exceptions' => [RuntimeException::class => ResponseEnum::SYSTEM_ERROR],
    ];

    try {
        file_put_contents($cache, '<?php return '.var_export($config, true).';');
        $this->useResponseConfig(require $cache);
    } finally {
        unlink($cache);
    }

    Route::get('/boom', fn () => throw new RuntimeException('Internal'));
    $this->getJson('/boom')->assertInternalServerError()->assertJsonPath('status', 'fail')
        ->assertJsonPath('code', 500001)->assertJsonPath('message', '服务器错误');
});

test('authentication asks the application for the response type only once', function (bool $json, bool $optOut) {
    if ($optOut) {
        config(['response.exceptions' => [AuthenticationException::class => false]]);
    }

    $calls = 0;
    app(ExceptionHandler::class)->shouldRenderJsonWhen(function () use (&$calls, $json) {
        $calls++;

        return $json;
    });
    Route::get('/auth-check', fn () => throw new AuthenticationException(redirectTo: '/sign-in'));

    $response = $this->get('/auth-check');
    $json ? $response->assertUnauthorized() : $response->assertRedirect('/sign-in');
    expect($calls)->toBe(1);
})->with([
    'custom JSON' => [true, false],
    'Laravel JSON' => [true, true],
    'redirect' => [false, false],
]);

test('HTTP exceptions only forward headers applicable to the new JSON body', function () {
    config(['app.debug' => false, 'response.format.error.show' => false]);
    Route::get('/limited', fn () => abort(HttpResponse::HTTP_TOO_MANY_REQUESTS, 'Slow', [
        'content-type' => 'text/plain',
        'Content-Length' => '4',
        'Content-Encoding' => 'gzip',
        'Transfer-Encoding' => 'chunked',
        'ETag' => '"old"',
        'Retry-After' => '15',
        'X-Request-Id' => 'abc',
    ]));
    $this->getJson('/limited')->assertTooManyRequests()->assertHeader('Retry-After', '15')
        ->assertHeaderMissing('Content-Length')->assertHeaderMissing('Content-Encoding')
        ->assertHeaderMissing('Transfer-Encoding')->assertHeaderMissing('ETag')
        ->assertHeader('X-Request-Id', 'abc')->assertHeader('Content-Type', 'application/json');
});

test('invalid exception statuses return a safe 500 response', function (int $status) {
    config(['app.debug' => false]);
    Route::get('/invalid', fn () => throw new HttpException($status, 'private_marker'));
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'private_marker'])->status($status));

    foreach (['/invalid', '/validation'] as $path) {
        $this->getJson($path)->assertInternalServerError()
            ->assertJsonPath('status', 'fail')->assertJsonPath('code', 500)
            ->assertDontSee('private_marker');
    }
})->with([99, 600, 200001]);

test('unmapped 204 and 205 exceptions have no response body', function (int $status) {
    Route::get('/empty', fn () => abort($status, 'Ignored', ['X-Request-Id' => 'abc']));
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Ignored'])->status($status));

    $this->getJson('/empty')->assertNoContent($status)->assertHeader('X-Request-Id', 'abc');
    $this->getJson('/validation')->assertNoContent($status);
})->with([204, 205]);

test('unmapped HTTP redirects keep the status and Location', function () {
    Route::get('/moved', fn () => abort(HttpResponse::HTTP_TEMPORARY_REDIRECT, 'Moved', ['Location' => '/new']));
    $this->getJson('/moved')->assertTemporaryRedirect()->assertHeader('Location', '/new');
});

test('unmapped HTTP 304 stays empty', function () {
    Route::get('/fresh', fn () => abort(HttpResponse::HTTP_NOT_MODIFIED));
    $this->getJson('/fresh')->assertNoContent(HttpResponse::HTTP_NOT_MODIFIED);
});

test('explicit exception mappings still apply to HTTP redirects', function () {
    config(['response.exceptions' => [HttpException::class => ResponseEnum::SYSTEM_ERROR]]);
    Route::get('/mapped', fn () => abort(HttpResponse::HTTP_FOUND, 'Moved', ['Location' => '/other']));
    $this->getJson('/mapped')->assertInternalServerError()->assertJsonPath('code', 500001)->assertHeader('Location', '/other');
});

test('invalid UTF-8 in an HTTP exception keeps its HTTP status', function () {
    Route::get('/bad', fn () => abort(HttpResponse::HTTP_BAD_REQUEST, "Bad\xff"));
    $this->getJson('/bad')->assertBadRequest()->assertJsonPath('message', "Bad\u{FFFD}")
        ->assertJsonPath('error.message', "Bad\u{FFFD}");
});

test('authentication without a web redirect returns an empty 401', function () {
    Route::get('/auth', fn () => throw new class extends AuthenticationException
    {
        #[Override]
        public function redirectTo(Request $request): ?string
        {
            return null;
        }
    });
    $this->get('/auth')->assertNoContent(HttpResponse::HTTP_UNAUTHORIZED);
});

test('a mapped authentication response never serializes the replaced message', function () {
    config(['response.exceptions' => [AuthenticationException::class => ResponseEnum::UNAUTHENTICATED]]);
    Route::get('/auth', fn () => throw new AuthenticationException("invalid\xff"));
    $this->getJson('/auth')->assertUnauthorized()->assertJsonPath('code', 401001)->assertJsonPath('message', '请先登录');
});

test('bad encoding in validation errors does not turn 422 into 500', function () {
    Route::get('/val', fn () => throw ValidationException::withMessages(['email' => "invalid\xff"]));
    $this->getJson('/val')->assertUnprocessable()->assertJsonPath('message', "invalid\u{FFFD}");
});

test('an unhandled exception uses the same safe message as a failure with no explicit message', function (bool $translated) {
    config(['app.debug' => false, 'response.format.error.show' => false]);
    if ($translated) {
        app('translator')->addLines(['enums.'.HttpResponse::class.'.'.HttpResponse::HTTP_INTERNAL_SERVER_ERROR => '操作失败'], 'zh_CN');
    }
    Route::get('/boom', fn () => throw new RuntimeException('private details'));

    $this->getJson('/boom')->assertInternalServerError()->assertDontSee('private details')
        ->assertJsonPath('message', Response::fail()->getData()->message);
})->with([false, true]);

test('a prebuilt response preserves the business code across request types and opt-outs', function (bool $json, bool $optOut) {
    config(['app.debug' => false, 'response.format.error.show' => false]);
    if ($optOut) {
        config(['response.exceptions' => [500 => false]]);
    }
    Route::get('/failure', fn () => abort(Response::fail('登录失败', ResponseEnum::SERVICE_LOGIN_ERROR)));

    ($json ? $this->getJson('/failure') : $this->get('/failure'))
        ->assertInternalServerError()->assertJsonPath('code', 500102)->assertJsonPath('message', '登录失败');
})->with([[true, false], [false, false], [true, true]]);
