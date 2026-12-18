<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Lang;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Enums\HttpStatus;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

enum LoginError: int
{
    case Expired = HttpStatus::HTTP_UNAUTHORIZED->value;
}

test('HttpStatus mirrors every public HTTP status constant in Symfony', function () {
    $constants = (new ReflectionClass(SymfonyResponse::class))->getConstants(ReflectionClassConstant::IS_PUBLIC);
    $expected = array_filter(
        $constants,
        fn ($value, $name) => is_int($value) && str_starts_with($name, 'HTTP_'),
        ARRAY_FILTER_USE_BOTH,
    );
    $actual = array_column(HttpStatus::cases(), 'value', 'name');
    ksort($expected);
    ksort($actual);

    expect($actual)->toBe($expected);
});

test('defaults and shortcuts pass HTTP enum cases to the formatter', function (string $method, HttpStatus $status) {
    $this->mock(ResponseFormatter::class)->shouldReceive('make')
        ->once()
        ->withArgs(fn ($data, $message, $code) => $code === $status)
        ->andReturn(new JsonResponse(status: $status->value));

    expect(Response::$method()->status())->toBe($status->value);
})->with([
    ['success', HttpStatus::HTTP_OK],
    ['ok', HttpStatus::HTTP_OK],
    ['localize', HttpStatus::HTTP_OK],
    ['fail', HttpStatus::HTTP_INTERNAL_SERVER_ERROR],
    ['created', HttpStatus::HTTP_CREATED],
    ['accepted', HttpStatus::HTTP_ACCEPTED],
    ['errorBadRequest', HttpStatus::HTTP_BAD_REQUEST],
    ['errorUnauthorized', HttpStatus::HTTP_UNAUTHORIZED],
    ['errorForbidden', HttpStatus::HTTP_FORBIDDEN],
    ['errorNotFound', HttpStatus::HTTP_NOT_FOUND],
    ['errorMethodNotAllowed', HttpStatus::HTTP_METHOD_NOT_ALLOWED],
    ['errorInternal', HttpStatus::HTTP_INTERNAL_SERVER_ERROR],
]);

test('an HTTP enum, its status code and its shortcut use the same translation', function () {
    $response = Response::fail(code: HttpStatus::HTTP_UNAUTHORIZED);

    expect($response->status())->toBe(HttpStatus::HTTP_UNAUTHORIZED->value)
        ->and($response->getData()->code)->toBe(HttpStatus::HTTP_UNAUTHORIZED->value)
        ->and($response->getData()->message)->toBe('授权失败')
        ->and(Response::localize(HttpStatus::HTTP_UNAUTHORIZED->value)->getData()->message)->toBe('授权失败')
        ->and(Response::errorUnauthorized()->getData()->message)->toBe('授权失败')
        ->and(Response::fail(code: ResponseEnum::UNAUTHENTICATED)->getData()->message)->toBe('请先登录');
});

test('an application enum keeps its own key even when its value is an HTTP status', function () {
    expect(Response::fail(code: LoginError::Expired)->getData()->message)->toBe('Unauthorized');

    app('translator')->addLines(['enums.'.LoginError::class.'.Expired' => '登录已过期'], 'zh_CN');

    expect(Response::fail(code: LoginError::Expired)->getData()->message)->toBe('登录已过期')
        ->and(Response::fail(code: HttpStatus::HTTP_UNAUTHORIZED)->getData()->message)->toBe('授权失败');
});

test('missing enum translations never read legacy numeric keys', function () {
    app('translator')->addLines([
        'response.'.HttpStatus::HTTP_SERVICE_UNAVAILABLE->value => 'Legacy HTTP',
        'response.5030001' => 'Legacy business',
        'enums.'.HttpStatus::HTTP_SERVICE_UNAVAILABLE->value => 'Numeric HTTP',
        'enums.5030001' => 'Numeric business',
    ], 'zh_CN');

    expect(Response::fail(code: HttpStatus::HTTP_SERVICE_UNAVAILABLE)->getData()->message)->toBe('Service Unavailable')
        ->and(Response::fail(code: ResponseEnum::UNAVAILABLE)->getData()->message)->toBe('Service Unavailable');
});

test('explicit messages and bodyless HTTP enum responses skip translation', function () {
    Lang::shouldReceive('has')->never();

    expect(Response::fail('Explicit', HttpStatus::HTTP_NOT_FOUND)->getData()->message)->toBe('Explicit')
        ->and(Response::localize(HttpStatus::HTTP_NO_CONTENT)->getContent())->toBe('')
        ->and(Response::localize(HttpStatus::HTTP_RESET_CONTENT)->getContent())->toBe('');
});
