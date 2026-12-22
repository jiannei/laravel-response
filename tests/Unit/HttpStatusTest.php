<?php

use Illuminate\Support\Facades\Lang;
use Jiannei\Response\Laravel\Http\JsonResponse;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Support\Format;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

enum LoginError: int
{
    case Expired = HttpResponse::HTTP_UNAUTHORIZED;
}

test('Symfony HTTP constants are used as explicit statuses, never normalized to 200', function (): void {
    $constants = (new ReflectionClass(HttpResponse::class))->getConstants(ReflectionClassConstant::IS_PUBLIC);

    foreach ($constants as $name => $status) {
        if (! str_starts_with($name, 'HTTP_')) {
            continue;
        }

        if ($status < 200 || ($status >= 300 && $status < 400)) {
            expect(fn () => Response::success(httpStatus: $status))->toThrow(InvalidArgumentException::class)
                ->and(fn () => Response::fail(httpStatus: $status))->toThrow(InvalidArgumentException::class);

            continue;
        }

        $response = $status < 300 ? Response::success(httpStatus: $status) : Response::fail(httpStatus: $status);
        expect($response->status())->toBe($status);

        if (in_array($status, [HttpResponse::HTTP_NO_CONTENT, HttpResponse::HTTP_RESET_CONTENT], true)) {
            expect($response->getContent())->toBe('');
        } else {
            expect($response->getData()->code)->toBe($status)
                ->and($response->getData()->status)->toBe($status < 300 ? 'success' : ($status < 500 ? 'error' : 'fail'));
        }
    }
});

test('the upper bound of each valid HTTP status range is inclusive', function (string $method, int $status, string $type): void {
    $response = Response::$method(httpStatus: $status);

    expect($response->status())->toBe($status)
        ->and($response->getData(true))->toMatchArray(['status' => $type, 'code' => $status]);
})->with([
    ['success', 299, 'success'],
    ['fail', 499, 'error'],
    ['fail', 599, 'fail'],
]);

test('success and fail reject incompatible HTTP statuses even with a business code', function (string $method, int $status): void {
    expect(fn () => Response::$method(code: ResponseEnum::CUSTOM, httpStatus: $status))->toThrow(InvalidArgumentException::class);
})->with([
    ['success', 0],
    ['success', 199],
    ['success', 300],
    ['success', 400],
    ['success', 500],
    ['success', 200102],
    ['fail', 200],
    ['fail', 204],
    ['fail', 399],
    ['fail', 600],
    ['fail', 422001],
]);

test('defaults and shortcuts pass the HTTP status and optional enum separately to the formatter', function (string $method, int $status, ?ResponseEnum $code): void {
    $this->mock(Format::class)->shouldReceive('format')
        ->once()
        ->withArgs(fn (int $httpStatus, ?BackedEnum $businessCode = null): bool => $httpStatus === $status && $businessCode === $code)
        ->andReturn(new JsonResponse(status: $status, businessCode: $code));

    $response = $code === null ? Response::$method() : Response::$method(code: $code);
    expect($response->status())->toBe($status)
        ->and($response->businessCode)->toBe($code);
})->with([
    ['success', HttpResponse::HTTP_OK],
    ['ok', HttpResponse::HTTP_OK],
    ['fail', HttpResponse::HTTP_INTERNAL_SERVER_ERROR],
    ['created', HttpResponse::HTTP_CREATED],
    ['accepted', HttpResponse::HTTP_ACCEPTED],
    ['errorBadRequest', HttpResponse::HTTP_BAD_REQUEST],
    ['errorUnauthorized', HttpResponse::HTTP_UNAUTHORIZED],
    ['errorForbidden', HttpResponse::HTTP_FORBIDDEN],
    ['errorNotFound', HttpResponse::HTTP_NOT_FOUND],
    ['errorMethodNotAllowed', HttpResponse::HTTP_METHOD_NOT_ALLOWED],
    ['errorConflict', HttpResponse::HTTP_CONFLICT],
    ['errorUnprocessableEntity', HttpResponse::HTTP_UNPROCESSABLE_ENTITY],
    ['errorTooManyRequests', HttpResponse::HTTP_TOO_MANY_REQUESTS],
    ['errorInternal', HttpResponse::HTTP_INTERNAL_SERVER_ERROR],
    ['errorServiceUnavailable', HttpResponse::HTTP_SERVICE_UNAVAILABLE],
])->with(['default' => [null], 'explicit enum' => [ResponseEnum::ZERO]]);

test('a Symfony constant, its numeric value and its shortcut use the same translation', function () {
    $response = Response::fail(httpStatus: HttpResponse::HTTP_UNAUTHORIZED);

    expect($response->status())->toBe(HttpResponse::HTTP_UNAUTHORIZED)
        ->and($response->getData()->code)->toBe(HttpResponse::HTTP_UNAUTHORIZED)
        ->and($response->getData()->message)->toBe('授权失败')
        ->and(Response::fail(httpStatus: 401)->getData()->message)->toBe('授权失败')
        ->and(Response::errorUnauthorized()->getData()->message)->toBe('授权失败')
        ->and(Response::errorUnauthorized(code: ResponseEnum::UNAUTHENTICATED)->getData()->message)->toBe('请先登录');
});

test('an application enum falls back to the HTTP translation until its own key exists', function (): void {
    expect(Response::errorUnauthorized(code: LoginError::Expired)->getData()->message)->toBe('授权失败');

    app('translator')->addLines(['enums.'.LoginError::class.'.Expired' => '登录已过期'], 'zh_CN');

    expect(Response::fail(code: LoginError::Expired, httpStatus: 401)->getData()->message)->toBe('登录已过期')
        ->and(Response::fail(httpStatus: HttpResponse::HTTP_UNAUTHORIZED)->getData()->message)->toBe('授权失败');
});

test('exception rules do not apply to the facade status or an HTTP-valued enum', function (?BackedEnum $code, int $expected, string $message): void {
    config(['response.exceptions' => [
        401 => ['code' => ResponseEnum::UNAUTHENTICATED],
        403 => ['http_status' => 409, 'code' => ResponseEnum::CLIENT_CREATED_ERROR],
    ]]);

    $response = Response::fail(code: $code, httpStatus: 403);

    expect($response->status())->toBe(403)
        ->and($response->getData()->code)->toBe($expected)
        ->and($response->getData()->message)->toBe($message);
})->with([
    'no enum' => [null, 403, 'Forbidden'],
    'HTTP-valued enum' => [LoginError::Expired, 401, 'Forbidden'],
    'extended enum' => [ResponseEnum::UNAUTHENTICATED, 401001, '请先登录'],
]);

test('exception rules apply to the exception class or original HTTP status only', function (array $rules, int $status, int $code, string $message): void {
    config(['app.debug' => false, 'response.exceptions' => $rules]);

    $this->getJson('/missing')->assertStatus($status)->assertJsonPath('status', 'error')
        ->assertJsonPath('code', $code)->assertJsonPath('message', $message);

    $direct = Response::errorNotFound();
    expect($direct->status())->toBe(404)
        ->and($direct->getData(true))->toMatchArray(['status' => 'error', 'code' => 404, 'message' => 'Not Found']);
})->with([
    'code only' => [[404 => ['code' => ResponseEnum::MODEL_NOT_FOUND]], 404, 404001, '数据未找到'],
    'status only, no second lookup' => [[404 => ['http_status' => 409], 409 => ['code' => ResponseEnum::CLIENT_CREATED_ERROR]], 409, 409, 'Conflict'],
    'class with both overrides' => [[NotFoundHttpException::class => ['http_status' => 409, 'code' => ResponseEnum::CLIENT_CREATED_ERROR]], 409, 400002, '数据已存在'],
]);

test('a false runtime rule cannot bypass the exception envelope or expose a route', function (int|string $key): void {
    config(['app.debug' => false, 'response.exceptions' => [$key => false]]);

    $this->getJson('/private_route')->assertNotFound()->assertJsonPath('code', 404)
        ->assertJsonPath('message', 'Not Found')->assertDontSee('private_route');
})->with([404, NotFoundHttpException::class]);

test('translations ignore numeric keys outside the Symfony response class', function () {
    app('translator')->addLines([
        'response.'.HttpResponse::HTTP_SERVICE_UNAVAILABLE => 'Legacy HTTP',
        'response.5030001' => 'Legacy business',
        'enums.'.HttpResponse::HTTP_SERVICE_UNAVAILABLE => 'Numeric HTTP',
        'enums.5030001' => 'Numeric business',
    ], 'zh_CN');

    expect(Response::fail(httpStatus: HttpResponse::HTTP_SERVICE_UNAVAILABLE)->getData()->message)->toBe('Service Unavailable')
        ->and(Response::errorServiceUnavailable(code: ResponseEnum::UNAVAILABLE)->getData()->message)->toBe('Service Unavailable');
});

test('only the HTTP status makes a response bodyless, never the enum value or prefix', function (int $status, ResponseEnum $code): void {
    $data = ['id' => 1];
    $bodyless = Response::success($data, code: ResponseEnum::SERVICE_LOGIN_SUCCESS, httpStatus: $status);
    $withBody = Response::success($data, code: $code);

    expect($bodyless->status())->toBe($status)
        ->and($bodyless->getContent())->toBe('')
        ->and($withBody->status())->toBe(200)
        ->and($withBody->getData(true))->toMatchArray(['status' => 'success', 'code' => $code->value, 'data' => $data]);
})->with([
    'no content' => [204, ResponseEnum::NO_CONTENT],
    'reset content' => [205, ResponseEnum::RESET_CONTENT],
    'extended no content' => [204, ResponseEnum::EXTENDED_NO_CONTENT],
    'extended reset content' => [205, ResponseEnum::EXTENDED_RESET_CONTENT],
]);

test('explicit messages and bodyless HTTP responses skip translation', function () {
    Lang::shouldReceive('has')->never();

    expect(Response::fail('Explicit', httpStatus: 404)->getData()->message)->toBe('Explicit')
        ->and(Response::errorNotFound('0', ResponseEnum::MODEL_NOT_FOUND)->getData()->message)->toBe('0')
        ->and(Response::success(httpStatus: HttpResponse::HTTP_NO_CONTENT)->getContent())->toBe('')
        ->and(Response::success(code: ResponseEnum::ZERO, httpStatus: HttpResponse::HTTP_RESET_CONTENT)->getContent())->toBe('');
});
