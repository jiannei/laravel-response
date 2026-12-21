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

test('failure shortcuts preserve status, code and message', function (string $method, int $code, string $input, string $expected) {
    $response = Response::$method($input);

    expect($response->status())->toBe($code)
        ->and($response->getData(true))->toBe([
            'status' => $code === HttpResponse::HTTP_INTERNAL_SERVER_ERROR ? 'fail' : 'error',
            'code' => $code,
            'message' => $expected,
            'data' => [],
            'error' => [],
        ]);
})->with([
    ['errorBadRequest', HttpResponse::HTTP_BAD_REQUEST, '非法请求', '非法请求'],
    ['errorUnauthorized', HttpResponse::HTTP_UNAUTHORIZED, '', '授权失败'],
    ['errorForbidden', HttpResponse::HTTP_FORBIDDEN, '', 'Forbidden'],
    ['errorNotFound', HttpResponse::HTTP_NOT_FOUND, '', 'Not Found'],
    ['errorMethodNotAllowed', HttpResponse::HTTP_METHOD_NOT_ALLOWED, '', 'Method Not Allowed'],
    ['errorInternal', HttpResponse::HTTP_INTERNAL_SERVER_ERROR, '', 'Internal Server Error'],
]);

test('fail uses the HTTP status and fallback message of the business code', function (int $code, int $status, string $type, string $message): void {
    app()->setLocale('en');

    $response = Response::fail(code: $code);

    expect($response->status())->toBe($status)
        ->and($response->getData(true))->toMatchArray(['status' => $type, 'code' => $code, 'message' => $message]);
})->with([
    [422001, 422, 'error', 'Unprocessable Content'],
    [5030001, 503, 'fail', 'Service Unavailable'],
]);

test('error_code preserves failure bodies and successful HTTP statuses', function (int $override) {
    $original = Response::fail(code: 422001, errors: ['email' => 'Invalid']);
    config(['response.error_code' => $override]);
    $response = Response::fail(code: 422001, errors: ['email' => 'Invalid']);

    expect($original->status())->toBe(422)
        ->and($response->status())->toBe($override)
        ->and($response->getContent())->toBe($original->getContent())
        ->and(Response::errorForbidden()->status())->toBe($override)
        ->and(Response::fail()->status())->toBe($override)
        ->and(Response::ok()->status())->toBe(200)
        ->and(Response::created()->status())->toBe(201)
        ->and(Response::accepted()->status())->toBe(202)
        ->and(Response::noContent()->status())->toBe(204);
})->with([200, 500]);

test('invalid runtime error_code values keep the original status', function () {
    config(['response.error_code' => 201]);
    expect(Response::errorForbidden()->status())->toBe(403);
});

test('fail carries the error payload', function () {
    $errors = [
        'email' => ['The email field is required.'],
    ];

    $response = Response::fail('Validation failed', HttpResponse::HTTP_UNPROCESSABLE_ENTITY, $errors);

    expect($response->status())->toEqual(HttpResponse::HTTP_UNPROCESSABLE_ENTITY)
        ->and($response->getData(true)['error'])->toEqual($errors);
});

test('fail rejects scalar error details', function () {
    Response::fail(errors: 'invalid');
})->throws(TypeError::class);

test('empty error arrays default to an object while message bags keep their JSON shape', function () {
    expect(Response::fail(errors: [])->getData()->error)->toBeInstanceOf(stdClass::class)
        ->and(Response::fail(errors: new MessageBag)->getData()->error)->toBe([]);
});

test('a manually supplied message bag respects hidden failure details', function (): void {
    config(['response.format.error.show' => false]);

    $response = Response::fail(errors: new MessageBag(['internal' => ['private_marker']]));

    expect($response->getData(true))->not->toHaveKey('error');
});
