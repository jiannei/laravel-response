<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions as LaravelExceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

enum ApiError: int
{
    case Unauthenticated = 4010001;
    case InvalidToken = -7;
    case DuplicateEmail = 0;
    case ValidationFailed = 42;
}

enum StringApiError: string
{
    case Unauthenticated = '4010002';
}

beforeEach(function () {
    config(['app.debug' => false]);
    $exceptions = new Exceptions(app(ExceptionHandler::class));
    $exceptions->shouldRenderJsonWhen(
        fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson()
    );
});

test('the application can request JSON for the API root and subpaths without changing web routes', function (array $headers) {
    Route::get('/api', fn () => 'API');

    $this->post('/api', [], $headers)->assertMethodNotAllowed()->assertHeader('Allow', 'GET, HEAD')
        ->assertHeader('Content-Type', 'application/json')->assertJsonPath('code', HttpResponse::HTTP_METHOD_NOT_ALLOWED);
    $this->get('/api/missing', $headers)->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')->assertJsonPath('code', HttpResponse::HTTP_NOT_FOUND);
    $this->get('/web/missing', $headers)->assertNotFound()->assertHeader('Content-Type', 'text/html; charset=utf-8');
})->with(['no Accept' => [[]], 'HTML' => [['Accept' => 'text/html']]]);

test('a versioned validation callback overrides the code only for ordinary V1 validation failures', function () {
    app('translator')->addLines(['enums.'.ApiError::class.'.ValidationFailed' => 'Validation failed.'], 'zh_CN');
    $exceptions = new Exceptions(app(ExceptionHandler::class));
    $exceptions->render(function (ValidationException $e, Request $request) {
        if (
            ! $request->is('api/v1', 'api/v1/*')
            || $e->response !== null
            || $e->status !== HttpResponse::HTTP_UNPROCESSABLE_ENTITY
        ) {
            return null;
        }

        return Response::errorUnprocessableEntity(code: ApiError::ValidationFailed, errors: $e->errors());
    });

    $errors = ['email' => ['Invalid', 'Too long'], 'name' => ['Required']];
    Route::get('/api/v1/form', fn () => throw ValidationException::withMessages($errors));
    Route::get('/api/form', fn () => throw ValidationException::withMessages($errors));
    Route::get('/api/v1/conflict', fn () => throw ValidationException::withMessages($errors)
        ->status(HttpResponse::HTTP_CONFLICT));
    Route::get('/api/v1/custom', function () use ($errors) {
        $e = ValidationException::withMessages($errors);
        $e->response = response()->json(['custom' => true], HttpResponse::HTTP_BAD_REQUEST);
        throw $e;
    });

    $v1 = $this->get('/api/v1/form')->assertUnprocessable()->assertJsonPath('code', 42)
        ->assertJsonPath('message', 'Validation failed.')->assertJsonPath('error', $errors)
        ->assertJsonMissingPath('data.errors');
    $this->get('/api/form')->assertUnprocessable()->assertJsonPath('code', HttpResponse::HTTP_UNPROCESSABLE_ENTITY)
        ->assertJsonPath('message', 'Invalid')->assertJsonPath('error', $errors)->assertJsonMissingPath('data.errors');
    $this->get('/api/v1/form')->assertExactJson($v1->json());
    $this->get('/api/v1/conflict')->assertConflict()->assertJsonPath('code', HttpResponse::HTTP_CONFLICT);
    $this->get('/api/v1/custom')->assertBadRequest()->assertExactJson(['custom' => true]);
});

test('a versioned authentication callback leaves legacy requests unchanged', function () {
    $exceptions = new Exceptions(app(ExceptionHandler::class));
    $exceptions->render(function (AuthenticationException $e, Request $request) {
        return $request->is('api/v1', 'api/v1/*') ? Response::errorUnauthorized(code: ApiError::Unauthenticated) : null;
    });
    Route::get('/api/user', fn () => throw new AuthenticationException);
    Route::get('/api/v1/user', fn () => throw new AuthenticationException);

    $this->get('/api/user')->assertUnauthorized()->assertJsonPath('code', HttpResponse::HTTP_UNAUTHORIZED);
    $this->get('/api/v1/user')->assertUnauthorized()->assertJsonPath('code', 4010001);
    $this->get('/api/user')->assertUnauthorized()->assertJsonPath('code', HttpResponse::HTTP_UNAUTHORIZED);
});

test('a 401 status mapping covers both authentication failures and aborts', function (Throwable $exception): void {
    config(['response.exceptions' => [401 => ['code' => ApiError::Unauthenticated]]]);
    Route::get('/api/private', fn (): never => throw $exception);

    $this->get('/api/private', ['Accept' => 'text/html'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 4010001)
        ->assertJsonPath('message', '授权失败')
        ->assertDontSee('private_marker');
})->with([
    'authentication' => [new AuthenticationException('private_marker')],
    'HTTP' => [new HttpException(401, 'private_marker')],
]);

test('an exact exception mapping wins over its HTTP status rule', function (): void {
    config(['response.exceptions' => [
        401 => ['http_status' => 403, 'code' => ApiError::InvalidToken],
        AuthenticationException::class => ['code' => ApiError::Unauthenticated],
    ]]);
    Route::get('/api/auth', fn (): never => throw new AuthenticationException('Sign in'));
    Route::get('/api/abort', fn (): never => abort(401, 'Sign in'));

    $this->get('/api/auth')->assertUnauthorized()->assertJsonPath('code', 4010001);
    $this->get('/api/abort')->assertForbidden()->assertJsonPath('code', -7);
});

test('a status-only class rule uses neither the source nor the target status rule', function (): void {
    config(['response.exceptions' => [
        500 => ['http_status' => 503, 'code' => ApiError::InvalidToken],
        DomainException::class => ['http_status' => 409],
        409 => ['code' => ApiError::DuplicateEmail],
    ]]);
    Route::get('/api/domain', fn (): never => throw new DomainException('private_marker'));
    Route::get('/api/unexpected', fn (): never => throw new RuntimeException('private_marker'));
    Route::get('/api/conflict', fn (): never => abort(409));

    $this->get('/api/domain')->assertConflict()->assertJsonPath('status', 'error')
        ->assertJsonPath('code', 409)->assertJsonPath('message', 'Conflict')->assertDontSee('private_marker');
    $this->get('/api/unexpected')->assertServiceUnavailable()->assertJsonPath('code', -7)->assertDontSee('private_marker');
    $this->get('/api/conflict')->assertConflict()->assertJsonPath('code', 0);
});

test('only exact error statuses match at runtime, not ranges', function (int $status, int $code, string $category, string $message): void {
    config(['response.exceptions' => [
        '4xx' => ['http_status' => 409],
        '5xx' => ['http_status' => 500],
        400 => ['code' => ApiError::InvalidToken],
        599 => ['code' => ApiError::InvalidToken],
    ]]);
    app('translator')->addLines(['enums.'.ApiError::class.'.InvalidToken' => 'Invalid token.'], 'zh_CN');
    Route::get('/api/problem', fn (): never => abort($status, 'Original'));

    $this->get('/api/problem')->assertStatus($status)->assertJsonPath('code', $code)
        ->assertJsonPath('status', $category)->assertJsonPath('message', $message);
})->with([
    'first error status' => [400, -7, 'error', 'Invalid token.'],
    'last error status' => [599, -7, 'fail', 'Invalid token.'],
    'ignored client range' => [418, 418, 'error', 'Original'],
    'ignored server range' => [503, 503, 'fail', 'Service Unavailable'],
]);

test('a validation status rule translates once and HTTP overrides leave its payload intact', function (int|false $override): void {
    config([
        'response.error_http_status' => $override,
        'response.exceptions' => [422 => ['http_status' => 409], 409 => ['code' => ApiError::DuplicateEmail]],
    ]);
    app('translator')->addLines(['enums.'.HttpResponse::class.'.409' => 'Conflict detected.'], 'zh_CN');
    $errors = ['email' => ['Invalid', 'Too long'], 'name' => ['Required']];
    Route::get('/api/form', fn (): never => throw ValidationException::withMessages($errors));

    $this->get('/api/form')->assertStatus($override ?: 409)->assertJsonPath('status', 'error')
        ->assertJsonPath('code', 409)->assertJsonPath('message', 'Conflict detected.')->assertJsonPath('error', $errors);
})->with([false, 200, 500]);

test('an invalid runtime class rule falls back to the original HTTP status rule', function (mixed $rule): void {
    config(['response.exceptions' => [
        AuthenticationException::class => $rule,
        401 => ['code' => ApiError::Unauthenticated],
    ]]);
    Route::get('/api/auth', fn (): never => throw new AuthenticationException('private_marker'));

    $this->get('/api/auth')->assertUnauthorized()->assertJsonPath('code', 4010001)->assertDontSee('private_marker');
})->with([
    'false' => [false],
    'bare HTTP status' => [409],
    'bare enum' => [ApiError::InvalidToken],
    'empty rule' => [[]],
    'non-error status' => [['http_status' => 200]],
    'out-of-range status with a valid code' => [['http_status' => 600, 'code' => ApiError::InvalidToken]],
    'string status' => [['http_status' => '409']],
    'integer code' => [['code' => 4010002]],
    'numeric string enum with a valid status' => [['http_status' => 409, 'code' => StringApiError::Unauthenticated]],
    'unknown field' => [['http_status' => 409, 'message' => 'Custom']],
]);

test('a 422 mapping keeps every field message and leaves custom 409 validation intact', function (): void {
    config(['response.exceptions' => [422 => ['code' => ApiError::ValidationFailed]]]);
    app('translator')->addLines(['enums.'.ApiError::class.'.ValidationFailed' => 'Validation failed.'], 'zh_CN');
    $errors = ['email' => ['Invalid', 'Too long'], 'name' => ['Required']];
    Route::get('/api/form', fn (): never => throw ValidationException::withMessages($errors));
    Route::get('/api/conflict', fn (): never => throw ValidationException::withMessages($errors)->status(409));

    $this->get('/api/form')->assertUnprocessable()->assertExactJson([
        'status' => 'error',
        'code' => 42,
        'message' => 'Validation failed.',
        'data' => [],
        'error' => $errors,
    ]);
    $this->get('/api/conflict')->assertConflict()->assertJsonPath('code', 409)
        ->assertJsonPath('message', 'Invalid')->assertJsonPath('error', $errors);
});

test('validation and explicit failures use the same error field rules', function (array $format): void {
    config(['response.format' => $format]);
    $errors = ['email' => ['Invalid']];
    Route::get('/api/form', fn (): never => throw ValidationException::withMessages($errors));

    $this->get('/api/form')->assertUnprocessable()
        ->assertExactJson(Response::fail('Invalid', errors: $errors, httpStatus: 422)->getData(true));
})->with([
    'visible errors' => [['error' => ['show' => true]]],
    'hidden data and errors' => [['data' => ['show' => false], 'error' => ['show' => false]]],
    'renamed errors' => [['error' => ['alias' => 'details']]],
    'reused field name' => [['code' => ['alias' => 'error'], 'error' => ['show' => false]]],
]);

test('exception rules do not rewrite responses returned by the facade', function (): void {
    config(['response.exceptions' => [
        409 => ['http_status' => 503, 'code' => ApiError::InvalidToken],
        429 => ['http_status' => 409],
        500 => ['http_status' => 409],
        503 => ['http_status' => 429],
    ]]);
    Route::get('/api/exception', fn (): never => abort(409));
    Route::get('/api/success', fn () => Response::success(['id' => 1], '', ApiError::Unauthenticated, 201));
    Route::get('/api/failure', fn () => Response::fail(code: ApiError::Unauthenticated));
    Route::get('/api/explicit', fn () => Response::fail(httpStatus: 409));
    Route::get('/api/conflict', fn () => Response::errorConflict());
    Route::get('/api/limited', fn () => Response::errorTooManyRequests('Slow down', ApiError::InvalidToken));
    Route::get('/api/unavailable', fn () => Response::errorServiceUnavailable(code: ApiError::DuplicateEmail));

    $this->get('/api/exception')->assertServiceUnavailable()->assertJsonPath('code', -7);
    $this->get('/api/success')->assertCreated()->assertJsonPath('status', 'success')->assertJsonPath('code', 4010001);
    $this->get('/api/failure')->assertInternalServerError()->assertJsonPath('status', 'fail')->assertJsonPath('code', 4010001);
    $this->get('/api/explicit')->assertConflict()->assertJsonPath('code', 409);
    $this->get('/api/conflict')->assertConflict()->assertJsonPath('code', 409);
    $this->get('/api/limited')->assertTooManyRequests()->assertJsonPath('code', -7)->assertJsonPath('message', 'Slow down');
    $this->get('/api/unavailable')->assertServiceUnavailable()->assertJsonPath('code', 0);
});

test('an explicit 409 response keeps its public payload and is not reported', function (): void {
    LaravelExceptions::fake();
    config(['response.exceptions' => [409 => ['http_status' => 503, 'code' => ApiError::InvalidToken]]]);
    app('translator')->addLines(['enums.'.ApiError::class.'.DuplicateEmail' => 'Already registered.'], 'zh_CN');
    Route::get('/api/signup', fn (): never => abort(Response::fail(
        code: ApiError::DuplicateEmail,
        errors: ['field' => 'email'],
        httpStatus: HttpResponse::HTTP_CONFLICT,
    )));

    $this->get('/api/signup')->assertConflict()->assertExactJson([
        'status' => 'error',
        'code' => 0,
        'message' => 'Already registered.',
        'data' => [],
        'error' => ['field' => 'email'],
    ]);
    LaravelExceptions::assertNotReported(HttpResponseException::class);
});

test('a mapped 401 keeps its challenge and drops headers for the previous body', function (): void {
    config(['response.exceptions' => [401 => ['code' => ApiError::Unauthenticated]]]);
    Route::get('/api/protected', fn (): never => abort(401, '', ['WWW-Authenticate' => 'Bearer', 'ETag' => 'stale']));

    $this->get('/api/protected')->assertUnauthorized()->assertJsonPath('code', 4010001)
        ->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertHeaderMissing('ETag');
});

test('application exceptions require an explicit status to change HTTP 500 and never expose their message', function (array $rule, int $status, int $code): void {
    config(['response.exceptions' => [DomainException::class => $rule]]);
    Route::get('/api/domain', fn (): never => throw new DomainException('private_marker'));

    $this->get('/api/domain')->assertStatus($status)->assertJsonPath('code', $code)->assertDontSee('private_marker');
})->with([
    'code only' => [['code' => ApiError::Unauthenticated], 500, 4010001],
    'status and code' => [['http_status' => 409, 'code' => ApiError::DuplicateEmail], 409, 0],
    'client status' => [['http_status' => 403], 403, 403],
    'server status' => [['http_status' => 500], 500, 500],
]);

test('Laravel finalizes formatted, native and HTML exception responses', function (): void {
    $exceptions = new Exceptions(app(ExceptionHandler::class));
    $exceptions->render(fn (AccessDeniedHttpException $e) => response()->json(['custom' => true], 403));
    $exceptions->respond(function (HttpResponse $response): HttpResponse {
        $response->headers->set('X-Final', 'yes');

        return $response;
    });
    Route::get('/api/auth', fn (): never => throw new AuthenticationException);
    Route::get('/api/form', fn (): never => throw ValidationException::withMessages(['name' => 'Invalid']));

    Route::get('/api/native', fn (): never => throw new AccessDeniedHttpException);

    foreach (['api/missing' => 404, 'api/auth' => 401, 'api/form' => 422] as $path => $status) {
        $this->get('/'.$path)->assertStatus($status)->assertJsonPath('code', $status)->assertHeader('X-Final', 'yes');
    }
    $this->get('/api/native')->assertForbidden()->assertExactJson(['custom' => true])->assertHeader('X-Final', 'yes');
    $this->get('/web')->assertNotFound()->assertHeader('Content-Type', 'text/html; charset=utf-8')->assertHeader('X-Final', 'yes');
});
