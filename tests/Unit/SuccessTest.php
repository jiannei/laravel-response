<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Jiannei\Response\Laravel\Enums\HttpStatus;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Tests\Models\User;
use Jiannei\Response\Laravel\Tests\Resources\UserCollection;
use Jiannei\Response\Laravel\Tests\Resources\UserResource;

uses(RefreshDatabase::class);

test('success', function () {
    $response = Response::success();

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpStatus::HTTP_OK->value,
            'message' => '操作成功',
            'data' => [],
            'error' => [],
        ]);
});

test('accepted', function () {
    $response = Response::accepted();

    expect($response->status())->toEqual(HttpStatus::HTTP_ACCEPTED->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpStatus::HTTP_ACCEPTED->value,
            'message' => 'Accepted',
            'data' => [],
            'error' => [],
        ]);
});

test('created', function () {
    $response = Response::created();

    expect($response->status())->toEqual(HttpStatus::HTTP_CREATED->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpStatus::HTTP_CREATED->value,
            'message' => 'Created',
            'data' => [],
            'error' => [],
        ]);
});

test('accepted and created set Location only when supplied', function () {
    expect(Response::accepted(location: '/next')->headers->get('Location'))->toBe('/next')
        ->and(Response::created(location: '/created')->headers->get('Location'))->toBe('/created')
        ->and(Response::created()->headers->has('Location'))->toBeFalse();
});

test('no content', function () {
    $response = Response::noContent();

    expect($response->status())->toBe(HttpStatus::HTTP_NO_CONTENT->value)
        ->and($response->getContent())->toBe('');
});

test('success with array data', function () {
    $data = [
        'name' => 'Jiannei',
        'email' => 'longjian.huang@foxmail.com',
    ];
    $response = Response::success($data);

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpStatus::HTTP_OK->value,
            'message' => '操作成功',
            'data' => $data,
            'error' => [],
        ]);
});

test('length aware paginator', function () {
    User::factory()->count(20)->create();
    $users = User::query()->paginate();

    $response = Response::success($users);
    $pagination = $response->getData(true)['data']['meta']['pagination'];

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true)['data']['data'])->toHaveCount(15)
        ->and($pagination)->toHaveKeys([
            'count', 'per_page', 'current_page', 'total', 'total_pages', 'links',
        ])
        ->and($pagination['count'])->toEqual(15)
        ->and($pagination['per_page'])->toEqual(15)
        ->and($pagination['current_page'])->toEqual(1)
        ->and($pagination['total'])->toEqual(20)
        ->and($pagination['total_pages'])->toEqual(2);
});

test('simple paginator', function () {
    User::factory()->count(20)->create();
    $users = User::query()->simplePaginate();

    $response = Response::success($users);
    $pagination = $response->getData(true)['data']['meta']['pagination'];

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true)['data']['data'])->toHaveCount(15)
        ->and($pagination)->toHaveKeys(['count', 'per_page', 'current_page', 'links'])
        ->and($pagination['count'])->toEqual(15)
        ->and($pagination['per_page'])->toEqual(15)
        ->and($pagination['current_page'])->toEqual(1);
});

test('cursor paginator', function () {
    User::factory()->count(20)->create();
    $users = User::query()->cursorPaginate();

    $response = Response::success($users);

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true)['data']['data'])->toHaveCount(15)
        ->and($response->getData(true)['data']['meta']['cursor'])->toHaveKeys([
            'current', 'prev', 'next', 'count',
        ])
        ->and($response->getData(true)['data']['meta']['cursor']['count'])->toEqual(15);
});

test('success with resource data', function () {
    $user = User::factory()->make();

    $response = Response::success(new UserResource($user));

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true)['data'])->toMatchArray([
            'nickname' => $user->name,
            'email' => $user->email,
        ]);
});

test('success with collection data', function () {
    User::factory()->count(3)->create();
    $users = User::all();

    $response = Response::success(new UserCollection($users));

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true)['data']['data'])->toHaveCount(3)
        ->and($response->getData(true)['data']['data'][0])->toHaveKeys(['nickname', 'email']);
});

test('success with paginated data', function () {
    User::factory()->count(20)->create();
    $users = User::query()->paginate();

    $response = Response::success(new UserCollection($users));

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true)['data']['data'])->toHaveCount(15)
        ->and($response->getData(true)['data']['meta']['pagination']['total'])->toEqual(20);
});

test('success with message', function () {
    $response = Response::success(message: '成功');

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpStatus::HTTP_OK->value,
            'message' => '成功',
            'data' => [],
            'error' => [],
        ]);
});

test('created accepts a resource', function () {
    $user = User::factory()->make();
    $response = Response::created(new UserResource($user));

    expect($response->status())->toBe(HttpStatus::HTTP_CREATED->value)
        ->and($response->getData(true)['data'])->toMatchArray([
            'nickname' => $user->name,
            'email' => $user->email,
        ]);
});

test('success alias ok', function () {
    $response = Response::ok('成功');

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpStatus::HTTP_OK->value,
            'message' => '成功',
            'data' => [],
            'error' => [],
        ]);
});

test('localize', function () {
    $response = Response::localize(HttpStatus::HTTP_OK);

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpStatus::HTTP_OK->value,
            'message' => '操作成功',
            'data' => [],
            'error' => [],
        ]);
});

test('localize and biz code', function () {
    $response = Response::localize(ResponseEnum::CLIENT_PARAMETER_ERROR);

    expect($response->status())->toEqual(HttpStatus::HTTP_BAD_REQUEST->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'error',
            'code' => 400001,
            'message' => '参数错误',
            'data' => [],
            'error' => [],
        ]);
});

test('success with custom message and code', function () {
    $response = Response::success(code: ResponseEnum::SERVICE_LOGIN_SUCCESS);

    expect($response->status())->toEqual(HttpStatus::HTTP_OK->value)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => 200102,
            'message' => '登录成功',
            'data' => [],
            'error' => [],
        ]);
});

test('success and ok produce the same envelope', function () {
    expect(Response::success()->getData(true))
        ->toEqual(Response::ok()->getData(true));
});
