<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Illuminate\Support\MessageBag;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

test('fail', function () {
    // Controller 中直接返回失败
    $response = Response::fail();

    expect($response->status())->toEqual(HttpResponse::HTTP_INTERNAL_SERVER_ERROR)
        ->and($response->getData(true))->toEqual([
            'status' => 'fail',
            'code' => HttpResponse::HTTP_INTERNAL_SERVER_ERROR,
            'message' => 'Internal Server Error',
            'data' => [],
            'error' => [],
        ]);
});

test('fail with message', function () {
    // Controller 中返回指定的 Message
    $response = Response::fail('操作失败');

    expect($response->status())->toEqual(HttpResponse::HTTP_INTERNAL_SERVER_ERROR)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'fail',
            'code' => HttpResponse::HTTP_INTERNAL_SERVER_ERROR,
            'message' => '操作失败',
            'data' => [],
            'error' => [],
        ]);
});

test('fail with custom code and message', function () {
    // Controller 中返回预先定义的业务错误码和错误描述
    $response = Response::fail(code: ResponseEnum::SERVICE_LOGIN_ERROR);

    expect($response->status())->toEqual(HttpResponse::HTTP_INTERNAL_SERVER_ERROR)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'fail',
            'code' => 500102, // 预期返回指定的业务错误码
            'message' => '登录失败', // 预期根据业务码取相应的错误描述
            'data' => [],
            'error' => [],
        ]);
});

test('failure shortcuts preserve their HTTP status with or without an enum', function (string $method, int $status, string $input, string $expected): void {
    $response = Response::$method($input);
    $custom = Response::$method('', ResponseEnum::CLIENT_PARAMETER_ERROR);
    $type = $status >= 500 ? 'fail' : 'error';

    expect($response->status())->toBe($status)
        ->and($response->getData(true))->toBe([
            'status' => $type,
            'code' => $status,
            'message' => $expected,
            'data' => [],
            'error' => [],
        ])
        ->and($custom->status())->toBe($status)
        ->and($custom->getData(true))->toBe([
            'status' => $type,
            'code' => 400001,
            'message' => '参数错误',
            'data' => [],
            'error' => [],
        ]);
})->with([
    ['errorBadRequest', HttpResponse::HTTP_BAD_REQUEST, '', 'Bad Request'],
    ['errorBadRequest', HttpResponse::HTTP_BAD_REQUEST, '非法请求', '非法请求'],
    ['errorUnauthorized', HttpResponse::HTTP_UNAUTHORIZED, '', '授权失败'],
    ['errorForbidden', HttpResponse::HTTP_FORBIDDEN, '', 'Forbidden'],
    ['errorNotFound', HttpResponse::HTTP_NOT_FOUND, '', 'Not Found'],
    ['errorMethodNotAllowed', HttpResponse::HTTP_METHOD_NOT_ALLOWED, '', 'Method Not Allowed'],
    ['errorConflict', HttpResponse::HTTP_CONFLICT, '', 'Conflict'],
    ['errorUnprocessableEntity', HttpResponse::HTTP_UNPROCESSABLE_ENTITY, '', 'Unprocessable Content'],
    ['errorTooManyRequests', HttpResponse::HTTP_TOO_MANY_REQUESTS, '', 'Too Many Requests'],
    ['errorInternal', HttpResponse::HTTP_INTERNAL_SERVER_ERROR, '', 'Internal Server Error'],
    ['errorServiceUnavailable', HttpResponse::HTTP_SERVICE_UNAVAILABLE, '', 'Service Unavailable'],
]);

test('fail uses the explicit HTTP status for the category and fallback message', function (ResponseEnum $code, int $status, string $type, string $message): void {
    app()->setLocale('en');

    $response = Response::fail(code: $code, httpStatus: $status);

    expect($response->status())->toBe($status)
        ->and($response->getData(true))->toMatchArray(['status' => $type, 'code' => $code->value, 'message' => $message]);
})->with([
    [ResponseEnum::UNAVAILABLE, 422, 'error', 'Unprocessable Content'],
    [ResponseEnum::VALIDATION_FAILED, 503, 'fail', 'Service Unavailable'],
]);

test('exception rules never override default or explicit facade codes and messages', function (string $method, int $status, string $default, ResponseEnum $code, string $message): void {
    config(['response.exceptions' => [$status => ['http_status' => 409, 'code' => ResponseEnum::CLIENT_CREATED_ERROR]]]);
    $response = Response::$method();
    $custom = Response::$method(code: $code);

    expect($response->status())->toBe($status)
        ->and($response->getData()->code)->toBe($status)
        ->and($response->getData()->message)->toBe($default)
        ->and($custom->status())->toBe($status)
        ->and($custom->getData()->code)->toBe($code->value)
        ->and($custom->getData()->message)->toBe($message)
        ->and(Response::$method('0', $code)->getData()->message)->toBe('0');
})->with([
    'unauthorized' => ['errorUnauthorized', 401, '授权失败', ResponseEnum::UNAUTHENTICATED, '请先登录'],
    'internal' => ['errorInternal', 500, 'Internal Server Error', ResponseEnum::SYSTEM_ERROR, '服务器错误'],
    'default failure' => ['fail', 500, 'Internal Server Error', ResponseEnum::SERVICE_LOGIN_SUCCESS, '登录成功'],
]);

test('error_http_status changes only the HTTP status, not the original category, code or description', function (int $status, ?ResponseEnum $code, string $type, string $message, int $override): void {
    $original = Response::fail(code: $code, httpStatus: $status);

    expect($original->status())->toBe($status)
        ->and($original->getData(true))->toMatchArray(['status' => $type, 'code' => $code?->value ?? $status, 'message' => $message]);

    config(['response.error_http_status' => $override]);
    $response = Response::fail(code: $code, httpStatus: $status);

    expect($response->status())->toBe($override)
        ->and($response->originalStatus)->toBe($status)
        ->and($response->businessCode)->toBe($code)
        ->and($response->getContent())->toBe($original->getContent());

    config(['response.error_http_status' => false]);
    expect(Response::fail(code: $code, httpStatus: $status)->status())->toBe($status);
})->with([
    'no enum' => [401, null, 'error', '授权失败', 200],
    'zero code with HTTP translation' => [401, ResponseEnum::ZERO, 'error', '授权失败', 200],
    'client error sent as HTTP 500' => [418, ResponseEnum::CUSTOM, 'error', "I'm a teapot", 500],
    'server failure sent as HTTP 200' => [507, ResponseEnum::NEGATIVE, 'fail', 'Insufficient Storage', 200],
]);

test('an HTTP-valued enum does not replace the failure status or its translation', function (): void {
    app('translator')->addLines([
        'enums.'.HttpResponse::class.'.204' => '无内容',
        'enums.'.HttpResponse::class.'.401' => '授权失败',
    ], 'zh_CN');

    $response = Response::fail(code: ResponseEnum::NO_CONTENT, httpStatus: 401);

    expect($response->status())->toBe(401)
        ->and($response->getData(true))->toMatchArray(['status' => 'error', 'code' => 204, 'message' => '授权失败']);
});

test('error_http_status preserves failure bodies and successful HTTP statuses', function (int $override): void {
    $code = ResponseEnum::VALIDATION_FAILED;
    $errors = ['email' => 'Invalid'];
    $original = Response::fail(code: $code, errors: $errors, httpStatus: 422);
    config(['response.error_http_status' => $override]);
    $response = Response::fail(code: $code, errors: $errors, httpStatus: 422);
    $shortcut = Response::errorUnprocessableEntity(code: $code, errors: $errors);

    expect($original->status())->toBe(422)
        ->and($original->getData(true))->toMatchArray(['status' => 'error', 'code' => 422001, 'message' => '验证失败', 'error' => $errors])
        ->and($response->status())->toBe($override)
        ->and($response->getContent())->toBe($original->getContent())
        ->and($shortcut->status())->toBe($override)
        ->and($shortcut->getContent())->toBe($original->getContent())
        ->and(Response::errorForbidden()->status())->toBe($override)
        ->and(Response::fail()->status())->toBe($override)
        ->and(Response::ok()->status())->toBe(200)
        ->and(Response::success(code: ResponseEnum::SYSTEM_ERROR, httpStatus: 206)->status())->toBe(206)
        ->and(Response::created()->status())->toBe(201)
        ->and(Response::accepted()->status())->toBe(202)
        ->and(Response::noContent()->status())->toBe(204);
})->with([200, 500]);

test('invalid runtime error_http_status values keep the original status', function (): void {
    config(['response.error_http_status' => 201]);
    expect(Response::errorForbidden()->status())->toBe(403);
});

test('fail and the 422 shortcut accept error details after the business code', function () {
    $errors = [
        'email' => ['The email field is required.'],
    ];

    $response = Response::fail('Validation failed', ResponseEnum::VALIDATION_FAILED, $errors, 422);
    $shortcut = Response::errorUnprocessableEntity('Validation failed', ResponseEnum::VALIDATION_FAILED, $errors);

    expect($response->status())->toBe(HttpResponse::HTTP_UNPROCESSABLE_ENTITY)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'error',
            'code' => 422001,
            'message' => 'Validation failed',
            'error' => $errors,
        ])
        ->and($shortcut->status())->toBe(422)
        ->and($shortcut->getContent())->toBe($response->getContent())
        ->and(Response::errorUnprocessableEntity(errors: new MessageBag($errors))->getData(true)['error'])->toBe($errors);
});

test('failure methods reject scalar error details', function (string $method): void {
    Response::$method(errors: 'invalid');
})->with(['fail', 'errorUnprocessableEntity'])->throws(TypeError::class);

test('empty error arrays default to an object while message bags keep their JSON shape', function () {
    expect(Response::fail(errors: [])->getData()->error)->toBeInstanceOf(stdClass::class)
        ->and(Response::fail(errors: new MessageBag)->getData()->error)->toBe([]);
});

test('a manually supplied message bag respects hidden failure details', function (): void {
    config(['response.format.error.show' => false]);

    $response = Response::fail(errors: new MessageBag(['internal' => ['private_marker']]));

    expect($response->getData(true))->not->toHaveKey('error');
});
