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
use Jiannei\Response\Laravel\Http\JsonResponse;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Tests\Models\User;
use Jiannei\Response\Laravel\Tests\Resources\UserCollection;
use Jiannei\Response\Laravel\Tests\Resources\UserResource;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

uses(RefreshDatabase::class);

test('success', function () {
    $response = Response::success();

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpResponse::HTTP_OK,
            'message' => '操作成功',
            'data' => [],
            'error' => [],
        ]);
});

test('success and ok use the supplied enum without changing the default HTTP status', function (string $method): void {
    $response = Response::$method(code: ResponseEnum::SERVICE_LOGIN_SUCCESS);

    expect($response->status())->toBe(200)
        ->and($response->getData(true))->toMatchArray(['status' => 'success', 'code' => 200102, 'message' => '登录成功'])
        ->and(Response::success(code: ResponseEnum::SERVICE_LOGIN_SUCCESS, httpStatus: 200)->getData(true))->toBe($response->getData(true))
        ->and(Response::$method(code: null)->getData()->code)->toBe(200);
})->with(['success', 'ok']);

test('accepted', function () {
    $response = Response::accepted();

    expect($response->status())->toEqual(HttpResponse::HTTP_ACCEPTED)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpResponse::HTTP_ACCEPTED,
            'message' => 'Accepted',
            'data' => [],
            'error' => [],
        ]);
});

test('created', function () {
    $response = Response::created();

    expect($response->status())->toEqual(HttpResponse::HTTP_CREATED)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpResponse::HTTP_CREATED,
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

test('creation shortcuts accept a code after Location without changing the status or data', function (string $method, int $status, ResponseEnum $code, string $message): void {
    $response = Response::$method(['id' => 1], '', '/items/1', $code);
    $withoutLocation = Response::$method(message: '0', code: $code);

    expect($response->status())->toBe($status)
        ->and($response->originalStatus)->toBe($status)
        ->and($response->businessCode)->toBe($code)
        ->and($response->headers->get('Location'))->toBe('/items/1')
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => $code->value,
            'message' => $message,
            'data' => ['id' => 1],
        ])
        ->and($withoutLocation->headers->has('Location'))->toBeFalse()
        ->and($withoutLocation->getData()->message)->toBe('0')
        ->and($withoutLocation->getData()->code)->toBe($code->value);
})->with([
    'created' => ['created', 201, ResponseEnum::SERVICE_REGISTER_SUCCESS, '注册成功'],
    'accepted' => ['accepted', 202, ResponseEnum::ZERO, 'Accepted'],
]);

test('no content', function () {
    $response = Response::noContent();

    expect($response)->toBeInstanceOf(JsonResponse::class)
        ->and($response->originalStatus)->toBe(HttpResponse::HTTP_NO_CONTENT)
        ->and($response->businessCode)->toBeNull()
        ->and($response->status())->toBe(HttpResponse::HTTP_NO_CONTENT)
        ->and($response->getContent())->toBe('');
});

test('success with array data', function () {
    $data = [
        'name' => 'Jiannei',
        'email' => 'longjian.huang@foxmail.com',
    ];
    $response = Response::success($data);

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpResponse::HTTP_OK,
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

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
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

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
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

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true)['data']['data'])->toHaveCount(15)
        ->and($response->getData(true)['data']['meta']['cursor'])->toHaveKeys([
            'current', 'prev', 'next', 'count',
        ])
        ->and($response->getData(true)['data']['meta']['cursor']['count'])->toEqual(15);
});

test('success with resource data', function () {
    $user = User::factory()->make();

    $response = Response::success(new UserResource($user));

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true)['data'])->toMatchArray([
            'nickname' => $user->name,
            'email' => $user->email,
        ]);
});

test('success with collection data', function () {
    User::factory()->count(3)->create();
    $users = User::all();

    $response = Response::success(new UserCollection($users));

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true)['data']['data'])->toHaveCount(3)
        ->and($response->getData(true)['data']['data'][0])->toHaveKeys(['nickname', 'email']);
});

test('success with paginated data', function () {
    User::factory()->count(20)->create();
    $users = User::query()->paginate();

    $response = Response::success(new UserCollection($users));

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true)['data']['data'])->toHaveCount(15)
        ->and($response->getData(true)['data']['meta']['pagination']['total'])->toEqual(20);
});

test('success with message', function () {
    $response = Response::success(message: '成功');

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpResponse::HTTP_OK,
            'message' => '成功',
            'data' => [],
            'error' => [],
        ]);
});

test('created accepts a resource', function () {
    $user = User::factory()->make();
    $response = Response::created(new UserResource($user));

    expect($response->status())->toBe(HttpResponse::HTTP_CREATED)
        ->and($response->getData(true)['data'])->toMatchArray([
            'nickname' => $user->name,
            'email' => $user->email,
        ]);
});

test('success alias ok', function () {
    $response = Response::ok('成功');

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpResponse::HTTP_OK,
            'message' => '成功',
            'data' => [],
            'error' => [],
        ]);
});

test('explicit HTTP 200 uses the same translation and code as the default', function () {
    $response = Response::success(httpStatus: HttpResponse::HTTP_OK);

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => HttpResponse::HTTP_OK,
            'message' => '操作成功',
            'data' => [],
            'error' => [],
        ]);
});

test('ok translates the enum even when its value starts with a failure status', function () {
    config(['response.exceptions' => [400 => ['http_status' => 409, 'code' => ResponseEnum::CLIENT_CREATED_ERROR]]]);
    $response = Response::ok('', ResponseEnum::CLIENT_PARAMETER_ERROR);

    expect($response->status())->toBe(HttpResponse::HTTP_OK)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => 400001,
            'message' => '参数错误',
            'data' => [],
            'error' => [],
        ]);
});

test('success accepts explicit data, message, business code and HTTP status independently', function () {
    $response = Response::success(['id' => 1], '0', ResponseEnum::VALIDATION_FAILED, 202);

    expect($response->status())->toBe(202)
        ->and($response->getData(true))->toMatchArray([
            'status' => 'success',
            'code' => 422001,
            'message' => '0',
            'data' => ['id' => 1],
            'error' => [],
        ]);
});

test('success and ok produce the same envelope', function () {
    expect(Response::success()->getData(true))
        ->toEqual(Response::ok()->getData(true));
});
