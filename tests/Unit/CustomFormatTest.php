<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Illuminate\Pagination\LengthAwarePaginator;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Tests\Support\Format as CustomFormat;

uses()->beforeEach(function () {
    $this->useResponseConfig([
        'format' => ['status' => false, 'code' => true, 'message' => 'msg', 'error' => false],
    ]);
    $this->app->singleton(ResponseFormatter::class, CustomFormat::class);
})->in(__FILE__);

test('custom formatter can add fields only to the outer envelope', function () {
    $response = Response::success(new LengthAwarePaginator([1], 1, 15, 1));

    expect($response->status())->toEqual(200)
        ->and($response->getData(true))->toHaveKey('extra')
        ->and($response->getData(true)['extra'])->toHaveKey('time')
        ->and($response->getData(true)['data'])->not->toHaveKey('extra');
});

test('custom formatter can hide and alias fields', function () {
    $data = Response::success()->getData(true);

    expect($data)->toMatchArray([
        'code' => 200,
        'data' => [],
        'msg' => '操作成功',
    ])->not->toHaveKey('status')
        ->not->toHaveKey('error');
});
