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
use Symfony\Component\HttpKernel\Exception\HttpException;

enum ApiError: int
{
    case Unauthenticated = 4010001;
    case DuplicateEmail = 4090101;
    case ValidationFailed = 4220001;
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

        return Response::fail(code: ApiError::ValidationFailed, errors: $e->errors());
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

    $v1 = $this->get('/api/v1/form')->assertUnprocessable()->assertJsonPath('code', 4220001)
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
        return $request->is('api/v1', 'api/v1/*') ? Response::fail(code: ApiError::Unauthenticated) : null;
    });
    Route::get('/api/user', fn () => throw new AuthenticationException);
    Route::get('/api/v1/user', fn () => throw new AuthenticationException);

    $this->get('/api/user')->assertUnauthorized()->assertJsonPath('code', HttpResponse::HTTP_UNAUTHORIZED);
    $this->get('/api/v1/user')->assertUnauthorized()->assertJsonPath('code', 4010001);
    $this->get('/api/user')->assertUnauthorized()->assertJsonPath('code', HttpResponse::HTTP_UNAUTHORIZED);
});

test('a 401 status mapping covers both authentication failures and aborts', function (Throwable $exception): void {
    config(['response.exceptions' => [401 => ApiError::Unauthenticated]]);
    Route::get('/api/private', fn (): never => throw $exception);

    $this->get('/api/private', ['Accept' => 'text/html'])
        ->assertUnauthorized()
        ->assertJsonPath('code', 4010001)
        ->assertDontSee('private_marker');
})->with([
    'authentication' => [new AuthenticationException('private_marker')],
    'HTTP' => [new HttpException(401, 'private_marker')],
]);

test('an exception mapping or opt-out wins over its HTTP status rule', function (): void {
    config([
        'response.exceptions' => [401 => false, AuthenticationException::class => ApiError::Unauthenticated],
    ]);
    Route::get('/api/auth', fn (): never => throw new AuthenticationException);
    Route::get('/api/abort', fn (): never => abort(401));

    $this->get('/api/auth')->assertUnauthorized()->assertJsonPath('code', 4010001);
    $this->get('/api/abort')->assertUnauthorized()->assertJsonMissingPath('code');

    config([
        'response.exceptions' => [AuthenticationException::class => false, 401 => ApiError::Unauthenticated],
    ]);
    $this->get('/api/auth')->assertUnauthorized()->assertJsonMissingPath('code');
});

test('an invalid class rule still allows a matching HTTP status rule', function (): void {
    config(['response.exceptions' => [
        AuthenticationException::class => HttpResponse::HTTP_OK,
        401 => ApiError::Unauthenticated,
    ]]);
    Route::get('/api/auth', fn (): never => throw new AuthenticationException);

    $this->get('/api/auth')->assertUnauthorized()->assertJsonPath('code', 4010001);
});

test('a 422 mapping keeps every field message and leaves custom 409 validation intact', function (): void {
    config(['response.exceptions' => [422 => ApiError::ValidationFailed]]);
    app('translator')->addLines(['enums.'.ApiError::class.'.ValidationFailed' => 'Validation failed.'], 'zh_CN');
    $errors = ['email' => ['Invalid', 'Too long'], 'name' => ['Required']];
    Route::get('/api/form', fn (): never => throw ValidationException::withMessages($errors));
    Route::get('/api/conflict', fn (): never => throw ValidationException::withMessages($errors)->status(409));

    $this->get('/api/form')->assertUnprocessable()->assertExactJson([
        'status' => 'error',
        'code' => 4220001,
        'message' => 'Validation failed.',
        'data' => [],
        'error' => $errors,
    ]);
    $this->get('/api/conflict')->assertConflict()->assertJsonPath('code', 409);
});

test('validation and explicit failures use the same error field rules', function (array $format): void {
    config(['response.format' => $format]);
    $errors = ['email' => ['Invalid']];
    Route::get('/api/form', fn (): never => throw ValidationException::withMessages($errors));

    $this->get('/api/form')->assertUnprocessable()
        ->assertExactJson(Response::fail('Invalid', 422, $errors)->getData(true));
})->with([
    'visible errors' => [['error' => ['show' => true]]],
    'hidden data and errors' => [['data' => ['show' => false], 'error' => ['show' => false]]],
    'renamed errors' => [['error' => ['alias' => 'details']]],
    'reused field name' => [['code' => ['alias' => 'error'], 'error' => ['show' => false]]],
]);

test('an explicit 409 business code keeps its public payload and is not reported', function (): void {
    LaravelExceptions::fake();
    config([
        'response.exceptions' => [409 => ApiError::ValidationFailed],
    ]);
    app('translator')->addLines(['enums.'.ApiError::class.'.DuplicateEmail' => 'Already registered.'], 'zh_CN');
    Route::get('/api/signup', fn (): never => abort(Response::fail(
        code: ApiError::DuplicateEmail,
        errors: ['field' => 'email'],
    )));

    $this->get('/api/signup')->assertConflict()->assertExactJson([
        'status' => 'error',
        'code' => 4090101,
        'message' => 'Already registered.',
        'data' => [],
        'error' => ['field' => 'email'],
    ]);
    LaravelExceptions::assertNotReported(HttpResponseException::class);
});

test('a mapped 401 keeps its challenge and drops headers for the previous body', function (): void {
    config(['response.exceptions' => [401 => ApiError::Unauthenticated]]);
    Route::get('/api/protected', fn (): never => abort(401, '', ['WWW-Authenticate' => 'Bearer', 'ETag' => 'stale']));

    $this->get('/api/protected')->assertUnauthorized()->assertJsonPath('code', 4010001)
        ->assertHeader('WWW-Authenticate', 'Bearer')
        ->assertHeaderMissing('ETag');
});

test('application exceptions can map to client or server errors without exposing their message', function (int|BackedEnum $code, int $status): void {
    config(['response.exceptions' => [DomainException::class => $code]]);
    Route::get('/api/domain', fn (): never => throw new DomainException('private_marker'));

    $this->get('/api/domain')->assertStatus($status)->assertJsonPath('code', $code instanceof BackedEnum ? $code->value : $code)->assertDontSee('private_marker');
})->with([
    [ApiError::DuplicateEmail, 409],
    [HttpResponse::HTTP_FORBIDDEN, 403],
    [HttpResponse::HTTP_INTERNAL_SERVER_ERROR, 500],
]);

test('Laravel finalizes formatted, native and HTML exception responses', function (): void {
    config(['response.exceptions' => [403 => false]]);
    $exceptions = new Exceptions(app(ExceptionHandler::class));
    $exceptions->respond(function (HttpResponse $response): HttpResponse {
        $response->headers->set('X-Final', 'yes');

        return $response;
    });
    Route::get('/api/auth', fn (): never => throw new AuthenticationException);
    Route::get('/api/form', fn (): never => throw ValidationException::withMessages(['name' => 'Invalid']));

    Route::get('/api/native', fn (): never => abort(403));

    foreach (['api/missing' => 404, 'api/auth' => 401, 'api/form' => 422] as $path => $status) {
        $this->get('/'.$path)->assertStatus($status)->assertJsonPath('code', $status)->assertHeader('X-Final', 'yes');
    }
    $this->get('/api/native')->assertForbidden()->assertJsonMissingPath('code')->assertHeader('X-Final', 'yes');
    $this->get('/web')->assertNotFound()->assertHeader('Content-Type', 'text/html; charset=utf-8')->assertHeader('X-Final', 'yes');
});
