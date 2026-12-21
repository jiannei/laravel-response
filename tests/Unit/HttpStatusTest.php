<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Lang;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Support\Format;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

enum LoginError: int
{
    case Expired = HttpResponse::HTTP_UNAUTHORIZED;
}

test('Symfony HTTP constants resolve to the expected response status and business code', function (): void {
    $constants = (new ReflectionClass(HttpResponse::class))->getConstants(ReflectionClassConstant::IS_PUBLIC);

    foreach ($constants as $name => $code) {
        if (! str_starts_with($name, 'HTTP_')) {
            continue;
        }

        $response = Response::localize($code);
        $expected = $code < 200 || ($code >= 300 && $code < 400) ? HttpResponse::HTTP_OK : $code;
        expect($response->status())->toBe($expected);

        if (in_array($code, [HttpResponse::HTTP_NO_CONTENT, HttpResponse::HTTP_RESET_CONTENT], true)) {
            expect($response->getContent())->toBe('');
        } else {
            expect($response->getData()->code)->toBe($code);
        }
    }
});

test('defaults and shortcuts pass integer HTTP status codes to the formatter', function (string $method, int $status) {
    $this->mock(Format::class)->shouldReceive('make')
        ->once()
        ->withArgs(fn ($data, $message, $code) => $code === $status)
        ->andReturn(new JsonResponse(status: $status));

    expect(Response::$method()->status())->toBe($status);
})->with([
    ['success', HttpResponse::HTTP_OK],
    ['ok', HttpResponse::HTTP_OK],
    ['localize', HttpResponse::HTTP_OK],
    ['fail', HttpResponse::HTTP_INTERNAL_SERVER_ERROR],
    ['created', HttpResponse::HTTP_CREATED],
    ['accepted', HttpResponse::HTTP_ACCEPTED],
    ['errorBadRequest', HttpResponse::HTTP_BAD_REQUEST],
    ['errorUnauthorized', HttpResponse::HTTP_UNAUTHORIZED],
    ['errorForbidden', HttpResponse::HTTP_FORBIDDEN],
    ['errorNotFound', HttpResponse::HTTP_NOT_FOUND],
    ['errorMethodNotAllowed', HttpResponse::HTTP_METHOD_NOT_ALLOWED],
    ['errorInternal', HttpResponse::HTTP_INTERNAL_SERVER_ERROR],
]);

test('a Symfony constant, its numeric value and its shortcut use the same translation', function () {
    $response = Response::fail(code: HttpResponse::HTTP_UNAUTHORIZED);

    expect($response->status())->toBe(HttpResponse::HTTP_UNAUTHORIZED)
        ->and($response->getData()->code)->toBe(HttpResponse::HTTP_UNAUTHORIZED)
        ->and($response->getData()->message)->toBe('授权失败')
        ->and(Response::localize(401)->getData()->message)->toBe('授权失败')
        ->and(Response::errorUnauthorized()->getData()->message)->toBe('授权失败')
        ->and(Response::fail(code: ResponseEnum::UNAUTHENTICATED)->getData()->message)->toBe('请先登录');
});

test('an application enum keeps its own key even when its value is an HTTP status', function () {
    expect(Response::fail(code: LoginError::Expired)->getData()->message)->toBe('Unauthorized');

    app('translator')->addLines(['enums.'.LoginError::class.'.Expired' => '登录已过期'], 'zh_CN');

    expect(Response::fail(code: LoginError::Expired)->getData()->message)->toBe('登录已过期')
        ->and(Response::fail(code: HttpResponse::HTTP_UNAUTHORIZED)->getData()->message)->toBe('授权失败');
});

test('translations ignore numeric keys outside the Symfony response class', function () {
    app('translator')->addLines([
        'response.'.HttpResponse::HTTP_SERVICE_UNAVAILABLE => 'Legacy HTTP',
        'response.5030001' => 'Legacy business',
        'enums.'.HttpResponse::HTTP_SERVICE_UNAVAILABLE => 'Numeric HTTP',
        'enums.5030001' => 'Numeric business',
    ], 'zh_CN');

    expect(Response::fail(code: HttpResponse::HTTP_SERVICE_UNAVAILABLE)->getData()->message)->toBe('Service Unavailable')
        ->and(Response::fail(code: ResponseEnum::UNAVAILABLE)->getData()->message)->toBe('Service Unavailable');
});

test('explicit messages and bodyless HTTP responses skip translation', function () {
    Lang::shouldReceive('has')->never();

    expect(Response::fail('Explicit', HttpResponse::HTTP_NOT_FOUND)->getData()->message)->toBe('Explicit')
        ->and(Response::localize(HttpResponse::HTTP_NO_CONTENT)->getContent())->toBe('')
        ->and(Response::localize(HttpResponse::HTTP_RESET_CONTENT)->getContent())->toBe('');
});
