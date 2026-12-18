<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;

test('fail', function () {
    // Controller 中直接返回失败
    $response = Response::fail();

    expect($response->status())->toEqual(500)
        ->and($response->getData(true))->toEqual([
            'status' => 'fail',
            'code' => 500,
            'message' => 'Internal Server Error',
            'data' => [],
            'error' => [],
        ]);
});

test('fail with message', function () {
    // Controller 中返回指定的 Message
    $response = Response::fail('操作失败');

    expect($response->status())->toEqual(500)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'fail',
            'code' => 500,
            'message' => '操作失败',
            'data' => [],
            'error' => [],
        ]);
});

test('fail with custom code and message', function () {
    // Controller 中返回预先定义的业务错误码和错误描述
    $response = Response::fail(code: ResponseEnum::SERVICE_LOGIN_ERROR);

    expect($response->status())->toEqual(500)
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
            'status' => $code === 500 ? 'fail' : 'error',
            'code' => $code,
            'message' => $expected,
            'data' => [],
            'error' => [],
        ]);
})->with([
    ['errorBadRequest', 400, '非法请求', '非法请求'],
    ['errorUnauthorized', 401, '', '授权失败'],
    ['errorForbidden', 403, '', 'Forbidden'],
    ['errorNotFound', 404, '', 'Not Found'],
    ['errorMethodNotAllowed', 405, '', 'Method Not Allowed'],
    ['errorInternal', 500, '', 'Internal Server Error'],
]);

test('the failure override changes only the HTTP status of failed responses', function (int $override) {
    $this->useResponseConfig(['error_code' => $override, 'locale' => 'untranslated']);

    $response = Response::fail(code: 422001);
    expect($response->status())->toBe($override)
        ->and($response->getData(true))->toMatchArray(['status' => 'error', 'code' => 422001, 'message' => 'Unprocessable Content'])
        ->and(Response::fail()->status())->toBe($override)
        ->and(Response::created()->status())->toBe(201);
})->with([200, 500]);

test('fail carries the error payload', function () {
    $errors = [
        'email' => ['The email field is required.'],
    ];

    $response = Response::fail('Validation failed', 422, $errors);

    expect($response->status())->toEqual(422)
        ->and($response->getData(true)['error'])->toEqual($errors);
});

test('fail rejects scalar error details', function () {
    Response::fail(errors: 'invalid');
})->throws(TypeError::class);
