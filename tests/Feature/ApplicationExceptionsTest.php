<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Enums\HttpStatus;
use Jiannei\Response\Laravel\Support\Facades\Response;

enum ApiError: int
{
    case Unauthenticated = 4010001;
    case ValidationFailed = 4220001;
}

beforeEach(function () {
    config(['app.debug' => false, 'response.format.error' => false]);
    $exceptions = new Exceptions(app(ExceptionHandler::class));
    $exceptions->shouldRenderJsonWhen(
        fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson()
    );
});

test('the application can request JSON for the API root and subpaths without changing web routes', function (array $headers) {
    Route::get('/api', fn () => 'API');

    $this->post('/api', [], $headers)->assertMethodNotAllowed()->assertHeader('Allow', 'GET, HEAD')
        ->assertHeader('Content-Type', 'application/json')->assertJsonPath('code', HttpStatus::HTTP_METHOD_NOT_ALLOWED->value);
    $this->get('/api/missing', $headers)->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')->assertJsonPath('code', HttpStatus::HTTP_NOT_FOUND->value);
    $this->get('/web/missing', $headers)->assertNotFound()->assertHeader('Content-Type', 'text/html; charset=utf-8');
})->with(['no Accept' => [[]], 'HTML' => [['Accept' => 'text/html']]]);

test('a versioned validation callback exposes field errors only for ordinary V1 validation failures', function () {
    app('translator')->addLines(['enums.'.ApiError::class.'.ValidationFailed' => 'Validation failed.'], 'zh_CN');
    $exceptions = new Exceptions(app(ExceptionHandler::class));
    $exceptions->render(function (ValidationException $e, Request $request) {
        if (
            ! $request->is('api/v1', 'api/v1/*')
            || $e->response !== null
            || $e->status !== HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value
        ) {
            return null;
        }

        return app(ResponseFormatter::class)->make(
            data: ['errors' => $e->errors()],
            code: ApiError::ValidationFailed,
        );
    });

    $errors = ['email' => ['Invalid', 'Too long'], 'name' => ['Required']];
    Route::get('/api/v1/form', fn () => throw ValidationException::withMessages($errors));
    Route::get('/api/form', fn () => throw ValidationException::withMessages($errors));
    Route::get('/api/v1/conflict', fn () => throw ValidationException::withMessages($errors)
        ->status(HttpStatus::HTTP_CONFLICT->value));
    Route::get('/api/v1/custom', function () use ($errors) {
        $e = ValidationException::withMessages($errors);
        $e->response = response()->json(['custom' => true], HttpStatus::HTTP_BAD_REQUEST->value);
        throw $e;
    });

    $v1 = $this->get('/api/v1/form')->assertUnprocessable()->assertJsonPath('code', 4220001)
        ->assertJsonPath('message', 'Validation failed.')->assertJsonPath('data.errors', $errors)
        ->assertJsonMissingPath('error');
    $this->get('/api/form')->assertUnprocessable()->assertJsonPath('code', HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value)
        ->assertJsonPath('message', 'Invalid')->assertJsonMissingPath('data.errors')->assertJsonMissingPath('error');
    $this->get('/api/v1/form')->assertExactJson($v1->json());
    $this->get('/api/v1/conflict')->assertConflict()->assertJsonPath('code', HttpStatus::HTTP_CONFLICT->value);
    $this->get('/api/v1/custom')->assertBadRequest()->assertExactJson(['custom' => true]);
});

test('a versioned authentication callback leaves legacy requests unchanged', function () {
    $exceptions = new Exceptions(app(ExceptionHandler::class));
    $exceptions->render(function (AuthenticationException $e, Request $request) {
        return $request->is('api/v1', 'api/v1/*') ? Response::fail(code: ApiError::Unauthenticated) : null;
    });
    Route::get('/api/user', fn () => throw new AuthenticationException);
    Route::get('/api/v1/user', fn () => throw new AuthenticationException);

    $this->get('/api/user')->assertUnauthorized()->assertJsonPath('code', HttpStatus::HTTP_UNAUTHORIZED->value);
    $this->get('/api/v1/user')->assertUnauthorized()->assertJsonPath('code', 4010001);
    $this->get('/api/user')->assertUnauthorized()->assertJsonPath('code', HttpStatus::HTTP_UNAUTHORIZED->value);
});
