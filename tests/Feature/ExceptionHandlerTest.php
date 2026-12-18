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
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Enums\HttpStatus;
use Jiannei\Response\Laravel\Http\Exceptions\Handler;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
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
        ->assertJsonPath('code', HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value)
        ->assertJsonPath('message', 'The email field is required.')
        ->assertJsonPath('error.email.0', 'The email field is required.');
});

test('validation keeps its custom status unless mapped to a business code', function () {
    Route::get('/duplicate', fn () => throw ValidationException::withMessages(['email' => 'Duplicate'])
        ->status(HttpStatus::HTTP_CONFLICT->value));

    $this->getJson('/duplicate')->assertConflict()
        ->assertJsonPath('code', HttpStatus::HTTP_CONFLICT->value)
        ->assertJsonPath('message', 'Duplicate');
    config(['response.exception' => [ValidationException::class => ResponseEnum::VALIDATION_FAILED]]);
    $this->getJson('/duplicate')->assertUnprocessable()->assertJsonPath('code', 422001);
});

test('production validation errors hide messages and fields if either status is 5xx', function (
    HttpStatus $status,
    ?ResponseEnum $rule,
    bool|string $details,
) {
    config([
        'app.debug' => false,
        'response.format.error' => $details,
        'response.exception' => $rule ? [ValidationException::class => $rule] : [],
    ]);
    Route::get('/validation', fn () => throw ValidationException::withMessages([
        'email' => ['private_marker', 'another_marker'],
    ])->status($status->value));

    $expected = Response::fail(code: $rule ?? $status);
    $response = $this->getJson('/validation')->assertStatus($expected->status())
        ->assertJsonPath('code', ($rule ?? $status)->value)
        ->assertJsonPath('message', $expected->getData()->message)
        ->assertDontSee('private_marker')->assertDontSee('another_marker');
    if ($details === false) {
        $response->assertJsonMissingPath('error');
    } else {
        expect($response->getData()->details)->toEqual(new stdClass);
    }
})->with([
    'custom status, hidden details' => [HttpStatus::HTTP_SERVICE_UNAVAILABLE, null, false],
    'custom status, visible details' => [HttpStatus::HTTP_SERVICE_UNAVAILABLE, null, 'details'],
    'client error mapped to server error' => [HttpStatus::HTTP_UNPROCESSABLE_ENTITY, ResponseEnum::UNAVAILABLE, 'details'],
    'server error mapped to client error' => [HttpStatus::HTTP_SERVICE_UNAVAILABLE, ResponseEnum::VALIDATION_FAILED, 'details'],
]);

test('validation retains field messages for client errors and debugging', function (HttpStatus $status, bool $debug) {
    config(['app.debug' => $debug, 'response.format.error' => true]);
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Invalid'])
        ->status($status->value));

    $this->getJson('/validation')->assertStatus($status->value)
        ->assertJsonPath('message', 'Invalid')->assertJsonPath('error.email.0', 'Invalid');
})->with([
    [HttpStatus::HTTP_NOT_FOUND, false],
    [HttpStatus::HTTP_CONFLICT, false],
    [HttpStatus::HTTP_UNPROCESSABLE_ENTITY, false],
    [HttpStatus::HTTP_SERVICE_UNAVAILABLE, true],
]);

test('handler omits error when the error field is hidden', function () {
    $this->useResponseConfig([
        'format' => ['error' => false],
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
        ->assertJsonPath('code', HttpStatus::HTTP_UNAUTHORIZED->value)
        ->assertJsonPath('message', 'Login required.');
});

test('handler keeps the status and message of unconfigured http exceptions', function () {
    Route::get('/teapot', fn () => abort(HttpStatus::HTTP_I_AM_A_TEAPOT->value, 'Teapot'));

    $this->getJson('/teapot')
        ->assertStatus(HttpStatus::HTTP_I_AM_A_TEAPOT->value)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('code', HttpStatus::HTTP_I_AM_A_TEAPOT->value)
        ->assertJsonPath('message', 'Teapot')
        ->assertJsonPath('error.message', 'Teapot');
});

test('mapped HTTP exceptions preserve Unicode and response headers', function (BackedEnum $case, string $message) {
    $this->useResponseConfig([
        'exception' => [UnauthorizedHttpException::class => $case],
    ]);

    Route::get('/unauthorized', fn () => throw new UnauthorizedHttpException('Bearer', 'Original'));

    $response = $this->getJson('/unauthorized');
    $response->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertJsonPath('code', $case->value)->assertJsonPath('message', $message);

    expect($response->getContent())->toContain($message);
})->with([
    'business code' => [ResponseEnum::UNAUTHENTICATED, '请先登录'],
    'HTTP status' => [HttpStatus::HTTP_UNAUTHORIZED, '授权失败'],
]);

test('production HTTP server errors never expose the exception, even through aliases', function (HttpStatus $status, bool|string $details) {
    config(['app.debug' => false, 'response.format.error' => $details, 'response.format.message' => 'msg']);
    Route::get('/down', fn () => abort($status->value, 'private_marker', ['Retry-After' => '30']));

    $response = $this->getJson('/down')->assertStatus($status->value)->assertHeader('Retry-After', '30')
        ->assertJsonPath('status', 'fail')->assertJsonPath('code', $status->value)
        ->assertJsonPath('msg', Response::fail(code: $status)->getData()->msg)
        ->assertDontSee('private_marker');
    if ($details === false) {
        $response->assertJsonMissingPath('error');
    } else {
        $name = $details === true ? 'error' : $details;
        expect($response->getData()->$name)->toEqual(new stdClass);
    }
})->with([
    [HttpStatus::HTTP_INTERNAL_SERVER_ERROR, false],
    [HttpStatus::HTTP_BAD_GATEWAY, true],
    [HttpStatus::HTTP_SERVICE_UNAVAILABLE, false],
    [HttpStatus::HTTP_SERVICE_UNAVAILABLE, 'details'],
    [HttpStatus::HTTP_GATEWAY_TIMEOUT, true],
]);

test('a production HTTP error uses its translated message while debug mode keeps the original', function () {
    config(['app.debug' => false, 'response.format.error' => true]);
    app('translator')->addLines(['enums.'.HttpStatus::class.'.HTTP_SERVICE_UNAVAILABLE' => '暂不可用'], 'zh_CN');
    Route::get('/down', fn () => abort(HttpStatus::HTTP_SERVICE_UNAVAILABLE->value, 'private_marker'));
    Route::get('/client', fn () => abort(HttpStatus::HTTP_I_AM_A_TEAPOT->value, 'Teapot'));

    $this->getJson('/down')->assertServiceUnavailable()->assertJsonPath('message', '暂不可用')->assertDontSee('private_marker');
    $this->getJson('/client')->assertStatus(HttpStatus::HTTP_I_AM_A_TEAPOT->value)
        ->assertJsonPath('message', 'Teapot')->assertJsonPath('error.message', 'Teapot');
    config(['app.debug' => true]);
    $this->getJson('/down')->assertJsonPath('message', 'private_marker')->assertJsonPath('error.message', 'private_marker');
});

test('server errors are sanitized before mapping or HTTP overrides can mask them', function (
    HttpStatus $source,
    BackedEnum $mapped,
    int|false $override,
    HttpStatus $expected,
) {
    config([
        'app.debug' => false,
        'response.format.error' => 'details',
        'response.error_code' => $override,
        'response.exception' => [HttpException::class => $mapped],
    ]);
    app('translator')->addLines(['enums.'.$mapped::class.'.'.$mapped->name => 'Public message'], 'zh_CN');
    Route::get('/mapped', fn () => abort($source->value, 'private_marker'));

    $this->getJson('/mapped')->assertStatus($expected->value)->assertJsonPath('code', $mapped->value)
        ->assertDontSee('private_marker')->assertJsonPath('message', 'Public message');
})->with([
    [HttpStatus::HTTP_SERVICE_UNAVAILABLE, ResponseEnum::UNAVAILABLE, false, HttpStatus::HTTP_SERVICE_UNAVAILABLE],
    [HttpStatus::HTTP_SERVICE_UNAVAILABLE, ResponseEnum::MODEL_NOT_FOUND, HttpStatus::HTTP_OK->value, HttpStatus::HTTP_OK],
    [
        HttpStatus::HTTP_FORBIDDEN,
        ResponseEnum::SYSTEM_ERROR,
        HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value,
        HttpStatus::HTTP_INTERNAL_SERVER_ERROR,
    ],
]);

test('a custom formatter receives no protected exception details in production', function (HttpStatus $source) {
    config(['app.debug' => false, 'response.format.message' => false, 'response.format.error' => true]);
    $status = $source->value;
    $this->mock(ResponseFormatter::class)->shouldReceive('make')
        ->once()->with(null, '', $status, null)->andReturn(response()->json(['public' => true], $status));
    Route::get('/down', fn () => abort($status, 'private_marker'));

    $this->getJson('/down')->assertStatus($status)->assertExactJson(['public' => true]);
})->with([HttpStatus::HTTP_NOT_FOUND, HttpStatus::HTTP_SERVICE_UNAVAILABLE]);

test('a mapped server error without a translation falls back to public HTTP text', function () {
    app('translator')->addLines(['enums.'.HttpStatus::class.'.HTTP_SERVICE_UNAVAILABLE' => '暂不可用'], 'zh_CN');
    config([
        'app.debug' => false,
        'response.format.error' => true,
        'response.exception' => [HttpException::class => ResponseEnum::UNAVAILABLE],
    ]);
    Route::get('/down', fn () => abort(HttpStatus::HTTP_SERVICE_UNAVAILABLE->value, 'private_marker', ['Retry-After' => '30']));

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
        ->assertJsonPath('code', HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value)
        ->assertJsonPath('message', 'Internal Server Error');
});

test('handler falls through when the exception is opted out', function () {
    $this->useResponseConfig([
        'exception' => [
            NotFoundHttpException::class => false,
        ],
    ]);

    Route::get('/missing-opt-out', fn () => abort(HttpStatus::HTTP_NOT_FOUND->value, 'Original message'));

    $this->getJson('/missing-opt-out')
        ->assertNotFound()
        ->assertJsonMissingPath('status')
        ->assertJsonPath('message', 'Original message');
});

test('validation opt-out maps to the parent invalidJson hook', function () {
    $this->useResponseConfig([
        'exception' => [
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
        'exception' => [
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

test('model rules take priority over the HTTP wrapper without changing route 404s', function () {
    $this->useResponseConfig(['exception' => [
        ModelNotFoundException::class => ResponseEnum::MODEL_NOT_FOUND,
        NotFoundHttpException::class => false,
    ]]);

    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('Example', 42));

    $this->getJson('/model')->assertNotFound()->assertJsonPath('message', '数据未找到')->assertJsonPath('code', 404001);
    $this->getJson('/unknown')->assertNotFound()->assertJsonMissingPath('status');
});

test('a model without an explicit rule inherits the configured HTTP rule', function () {
    $this->useResponseConfig(['exception' => [
        NotFoundHttpException::class => ResponseEnum::MODEL_NOT_FOUND,
    ]]);
    Route::get('/model', fn () => throw new ModelNotFoundException);

    $this->getJson('/model')->assertJsonPath('message', '数据未找到')->assertJsonPath('code', 404001);
});

test('an original exception opt-out takes priority over the HTTP rule', function () {
    $this->useResponseConfig(['exception' => [
        ModelNotFoundException::class => false,
        NotFoundHttpException::class => ResponseEnum::MODEL_NOT_FOUND,
    ]]);
    Route::get('/model', fn () => throw new ModelNotFoundException);

    $this->getJson('/model')->assertNotFound()->assertJsonMissingPath('status');
});

test('exception rules prefer the nearest parent before interfaces and ignore unrelated causes', function () {
    $this->useResponseConfig(['exception' => [
        HttpExceptionInterface::class => ResponseEnum::SYSTEM_ERROR,
        HttpException::class => ResponseEnum::CLIENT_PARAMETER_ERROR,
        LogicException::class => ResponseEnum::SYSTEM_UNAVAILABLE,
    ]]);

    Route::get('/limited', fn () => throw new TooManyRequestsHttpException(60, 'Slow', new LogicException));
    $this->getJson('/limited')->assertJsonPath('message', '参数错误');

    config(['response.exception' => [HttpExceptionInterface::class => ResponseEnum::SYSTEM_ERROR]]);
    $this->getJson('/limited')->assertJsonPath('message', '服务器错误');
});

test('specific HTTP parents and interfaces take precedence over generic exception rules', function () {
    Route::get('/model', fn () => throw new ModelNotFoundException);
    Route::get('/plain', fn () => throw new LogicException);

    foreach ([Exception::class, RuntimeException::class] as $parent) {
        config(['response.exception' => [$parent => ResponseEnum::SYSTEM_ERROR, HttpException::class => false]]);
        $this->getJson('/model')->assertNotFound()->assertJsonMissingPath('status');
        $this->getJson('/missing')->assertNotFound()->assertJsonMissingPath('status');
    }

    config(['response.exception' => [
        Throwable::class => false,
        Exception::class => ResponseEnum::SYSTEM_ERROR,
        HttpExceptionInterface::class => false,
    ]]);
    $this->getJson('/model')->assertNotFound()->assertJsonMissingPath('status');
    $this->getJson('/plain')->assertInternalServerError()->assertJsonPath('code', 500001);
});

test('HTTP interface opt-out beats the Throwable fallback in either order', function (bool $reverse) {
    $rules = [
        Throwable::class => ResponseEnum::SYSTEM_ERROR,
        HttpExceptionInterface::class => false,
    ];
    $this->useResponseConfig(['exception' => $reverse ? array_reverse($rules) : $rules]);

    Route::get('/model', fn () => throw new ModelNotFoundException);
    Route::get('/teapot', fn () => abort(HttpStatus::HTTP_I_AM_A_TEAPOT->value, 'Teapot'));
    Route::get('/limit', fn () => throw new TooManyRequestsHttpException(60));
    Route::get('/boom', fn () => throw new RuntimeException);

    foreach ([
        '/model' => HttpStatus::HTTP_NOT_FOUND,
        '/missing' => HttpStatus::HTTP_NOT_FOUND,
        '/teapot' => HttpStatus::HTTP_I_AM_A_TEAPOT,
        '/limit' => HttpStatus::HTTP_TOO_MANY_REQUESTS,
    ] as $url => $status) {
        $this->getJson($url)->assertStatus($status->value)->assertJsonMissingPath('status');
    }

    $this->getJson('/boom')->assertInternalServerError()->assertJsonPath('code', 500001);
})->with([true, false]);

test('unmapped HTTP exceptions preserve headers', function () {
    Route::get('/limit', fn () => throw new TooManyRequestsHttpException(30, 'Slow', headers: ['X-Custom' => 'original']));

    $this->getJson('/limit')->assertTooManyRequests()->assertHeader('Retry-After', '30')->assertHeader('X-Custom', 'original');
});

interface DomainFailure {}

interface PaymentFailure extends DomainFailure {}

interface RetryableFailure {}

test('child interfaces beat their parents and unrelated interfaces follow configuration order', function () {
    $rules = [
        Throwable::class => false,
        DomainFailure::class => ResponseEnum::SYSTEM_ERROR,
        RetryableFailure::class => ResponseEnum::SYSTEM_UNAVAILABLE,
        PaymentFailure::class => ResponseEnum::CLIENT_PARAMETER_ERROR,
    ];
    config(['response.exception' => $rules]);
    Route::get('/payment', fn () => throw new class extends RuntimeException implements PaymentFailure, RetryableFailure {});

    $this->getJson('/payment')->assertJsonPath('code', 500002);

    unset($rules[RetryableFailure::class]);
    config(['response.exception' => $rules]);
    $this->getJson('/payment')->assertJsonPath('code', 400001);
});

test('authentication respects the application JSON rendering callback', function () {
    app(ExceptionHandler::class)->shouldRenderJsonWhen(fn ($request) => $request->is('api/*'));
    Route::get('/api/auth', fn () => throw new AuthenticationException('Sign in'));
    Route::get('/web/auth', fn () => throw new AuthenticationException('Sign in'));
    Route::get('/login', fn () => 'login')->name('login');

    $this->get('/api/auth')->assertUnauthorized()->assertJsonPath('status', 'error');
    $this->getJson('/web/auth')->assertRedirect('/login');
});

test('one error alias applies to validation, business and server errors', function () {
    $this->useResponseConfig([
        'format' => ['error' => 'details'],
    ]);
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Required']));
    Route::get('/failure', fn () => throw new RuntimeException('Internal'));

    $this->getJson('/validation')->assertJsonPath('details.email.0', 'Required')->assertJsonMissingPath('error');
    $this->getJson('/failure')->assertJsonStructure(['details'])->assertJsonMissingPath('error');
    expect(Response::fail('Bad', HttpStatus::HTTP_BAD_REQUEST, ['reason' => 'Bad'])->getData(true))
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
    $this->useResponseConfig(['format' => ['error' => false]]);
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
    $this->useResponseConfig(['exception' => [AuthenticationException::class => ResponseEnum::UNAUTHENTICATED]]);
    Route::get('/auth', fn () => throw new AuthenticationException('Original message'));

    $this->getJson('/auth')->assertUnauthorized()->assertJsonPath('code', 401001)->assertJsonPath('message', '请先登录');
    app('translator')->addLines(['enums.'.ResponseEnum::class.'.UNAUTHENTICATED' => 'Please sign in'], 'en');
    app()->setLocale('en');
    $this->getJson('/auth')->assertJsonPath('message', 'Please sign in');
});

test('a mapped validation exception retains field errors and uses the enum code and translation', function (
    ResponseEnum $rule,
    HttpStatus $status,
    string $message,
) {
    config([
        'app.debug' => false,
        'response.format.error' => true,
        'response.exception' => [ValidationException::class => $rule],
    ]);
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Required']));

    $this->getJson('/validation')->assertStatus($status->value)->assertJsonPath('code', $rule->value)
        ->assertJsonPath('message', $message)->assertJsonPath('error.email.0', 'Required');
})->with([
    [ResponseEnum::VALIDATION_FAILED, HttpStatus::HTTP_UNPROCESSABLE_ENTITY, '验证失败'],
    [ResponseEnum::MODEL_NOT_FOUND, HttpStatus::HTTP_NOT_FOUND, '数据未找到'],
]);

test('an untranslated exception uses the mapped status description without exposing the exception message', function () {
    $this->useResponseConfig([
        'locale' => 'untranslated',
        'exception' => [RuntimeException::class => ResponseEnum::MODEL_NOT_FOUND],
        'format' => ['error' => false],
    ]);
    Route::get('/mapped', fn () => throw new RuntimeException('Internal details'));

    $this->getJson('/mapped')->assertNotFound()->assertJsonPath('code', 404001)
        ->assertJsonPath('message', 'Not Found')->assertDontSee('Internal details');
});

test('default rules do not mask catch-all enum mappings', function () {
    expect(config('response.exception'))->toBe([]);
    $this->useResponseConfig(['exception' => [Throwable::class => ResponseEnum::SYSTEM_ERROR]]);
    Route::get('/auth', fn () => throw new AuthenticationException);
    Route::get('/validation', fn () => throw ValidationException::withMessages(['email' => 'Required']));

    foreach (['/auth', '/validation', '/missing'] as $uri) {
        $this->getJson($uri)->assertInternalServerError()->assertJsonPath('code', 500001)->assertJsonPath('message', '服务器错误');
    }
});

test('default 404 messages stay localized without exposing the original model or route', function () {
    config(['app.debug' => true, 'response.format.error' => true]);
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('Example', 42));
    $this->getJson('/model')->assertNotFound()->assertJsonPath('message', 'Not Found');
    $this->getJson('/missing')->assertNotFound()->assertJsonPath('message', 'Not Found');
    app('translator')->addLines(['enums.'.HttpStatus::class.'.HTTP_NOT_FOUND' => '未找到'], 'zh_CN');
    $this->getJson('/missing')->assertNotFound()->assertJsonPath('message', '未找到');
    $this->getJson('/model')->assertJsonPath('message', '未找到');

    Route::get('/denied', fn () => throw (new AuthorizationException)->asNotFound());
    Route::get('/generic', fn () => throw new HttpException(HttpStatus::HTTP_NOT_FOUND->value, 'Internal message'));
    $this->getJson('/denied')->assertNotFound()->assertJsonPath('message', '未找到');
    $this->getJson('/generic')->assertNotFound()->assertJsonPath('message', '未找到')
        ->assertJsonPath('error.message', 'Internal message');
});

test('production HTTP 404s hide model, route and authorization details', function (bool|string $details) {
    config(['app.debug' => false, 'response.format.error' => $details, 'response.format.message' => 'msg']);
    app('translator')->addLines(['enums.'.HttpStatus::class.'.HTTP_NOT_FOUND' => '未找到'], 'zh_CN');
    Route::get('/model', fn () => throw (new ModelNotFoundException)->setModel('PrivateModel', 987654));
    Route::get('/denied', fn () => AccessResponse::denyAsNotFound('private_policy')->authorize());
    Route::get('/explicit', fn () => abort(HttpStatus::HTTP_NOT_FOUND->value, 'private_message'));

    foreach (['/model', '/private_route', '/denied', '/explicit'] as $url) {
        $response = $this->getJson($url)->assertNotFound()->assertJsonPath('msg', '未找到')
            ->assertDontSee('PrivateModel')->assertDontSee('987654')->assertDontSee('private_');
        if ($details === false) {
            $response->assertJsonMissingPath('error');
        } else {
            $name = $details === true ? 'error' : $details;
            expect($response->getData()->$name)->toEqual(new stdClass);
        }
    }
})->with([false, true, 'details']);

test('production HTTP 404s stay private across mappings and status overrides', function (
    HttpStatus $source,
    ResponseEnum $mapped,
    HttpStatus $target,
    string $message,
    int|false $override,
) {
    config([
        'app.debug' => false,
        'response.format.error' => 'details',
        'response.error_code' => $override,
        'response.exception' => [HttpException::class => $mapped],
    ]);
    Route::get('/mapped', fn () => abort($source->value, 'private_marker', ['X-Request-Id' => 'abc']));

    $response = $this->getJson('/mapped')->assertStatus($override ?: $target->value)
        ->assertHeader('X-Request-Id', 'abc')->assertJsonPath('code', $mapped->value)
        ->assertJsonPath('message', $message)->assertDontSee('private_marker');
    expect($response->getData()->details)->toEqual(new stdClass);
})->with([
    [HttpStatus::HTTP_NOT_FOUND, ResponseEnum::CLIENT_PARAMETER_ERROR, HttpStatus::HTTP_BAD_REQUEST, '参数错误'],
    [HttpStatus::HTTP_FORBIDDEN, ResponseEnum::MODEL_NOT_FOUND, HttpStatus::HTTP_NOT_FOUND, '数据未找到'],
])->with([false, HttpStatus::HTTP_OK->value, HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value]);

test('cached enum configuration keeps the business code and respects the HTTP override', function () {
    $cache = tempnam(sys_get_temp_dir(), 'response-enums-');
    $config = [
        'error_code' => HttpStatus::HTTP_OK->value,
        'exception' => [RuntimeException::class => ResponseEnum::SYSTEM_ERROR],
    ];

    try {
        file_put_contents($cache, '<?php return '.var_export($config, true).';');
        $this->useResponseConfig(require $cache);
    } finally {
        unlink($cache);
    }

    Route::get('/boom', fn () => throw new RuntimeException('Internal'));
    $this->getJson('/boom')->assertOk()->assertJsonPath('status', 'fail')
        ->assertJsonPath('code', 500001)->assertJsonPath('message', '服务器错误');
});

test('authentication asks the application for the response type only once', function (bool $json, bool $optOut) {
    if ($optOut) {
        config(['response.exception' => [AuthenticationException::class => false]]);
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
    config(['app.debug' => false, 'response.format.error' => false]);
    Route::get('/limited', fn () => abort(HttpStatus::HTTP_TOO_MANY_REQUESTS->value, 'Slow', [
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

test('unmapped HTTP redirects keep the status and Location', function () {
    Route::get('/moved', fn () => abort(HttpStatus::HTTP_TEMPORARY_REDIRECT->value, 'Moved', ['Location' => '/new']));
    $this->getJson('/moved')->assertTemporaryRedirect()->assertHeader('Location', '/new');
});

test('unmapped HTTP 304 stays empty', function () {
    Route::get('/fresh', fn () => abort(HttpStatus::HTTP_NOT_MODIFIED->value));
    $this->getJson('/fresh')->assertNoContent(HttpStatus::HTTP_NOT_MODIFIED->value);
});

test('explicit exception mappings still apply to HTTP redirects', function () {
    config(['response.exception' => [HttpException::class => ResponseEnum::SYSTEM_ERROR]]);
    Route::get('/mapped', fn () => abort(HttpStatus::HTTP_FOUND->value, 'Moved', ['Location' => '/other']));
    $this->getJson('/mapped')->assertInternalServerError()->assertJsonPath('code', 500001)->assertHeader('Location', '/other');
});

test('invalid UTF-8 in an HTTP exception keeps its HTTP status', function () {
    Route::get('/bad', fn () => abort(HttpStatus::HTTP_BAD_REQUEST->value, "Bad\xff"));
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
    $this->get('/auth')->assertNoContent(HttpStatus::HTTP_UNAUTHORIZED->value);
});

test('a mapped authentication response never serializes the replaced message', function () {
    config(['response.exception' => [AuthenticationException::class => ResponseEnum::UNAUTHENTICATED]]);
    Route::get('/auth', fn () => throw new AuthenticationException("invalid\xff"));
    $this->getJson('/auth')->assertUnauthorized()->assertJsonPath('code', 401001)->assertJsonPath('message', '请先登录');
});

test('bad encoding in validation errors does not turn 422 into 500', function () {
    Route::get('/val', fn () => throw ValidationException::withMessages(['email' => "invalid\xff"]));
    $this->getJson('/val')->assertUnprocessable()->assertJsonPath('message', "invalid\u{FFFD}");
});

test('an unhandled exception uses the same safe message as a failure with no explicit message', function (bool $translated) {
    config(['app.debug' => false, 'response.format.error' => false]);
    if ($translated) {
        app('translator')->addLines(['enums.'.HttpStatus::class.'.HTTP_INTERNAL_SERVER_ERROR' => '操作失败'], 'zh_CN');
    }
    Route::get('/boom', fn () => throw new RuntimeException('private details'));

    $this->getJson('/boom')->assertInternalServerError()->assertDontSee('private details')
        ->assertJsonPath('message', Response::fail()->getData()->message);
})->with([false, true]);

test('a prebuilt response preserves the business code across request types and opt-outs', function (bool $json, bool $optOut) {
    config(['app.debug' => false, 'response.format.error' => false]);
    if ($optOut) {
        config(['response.exception' => [Throwable::class => false]]);
    }
    Route::get('/failure', fn () => abort(Response::fail('登录失败', ResponseEnum::SERVICE_LOGIN_ERROR)));

    ($json ? $this->getJson('/failure') : $this->get('/failure'))
        ->assertInternalServerError()->assertJsonPath('code', 500102)->assertJsonPath('message', '登录失败');
})->with([[true, false], [false, false], [true, true]]);
