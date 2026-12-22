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
use Jiannei\Response\Laravel\Support\Facades\Response;
use Jiannei\Response\Laravel\Support\Format;
use Jiannei\Response\Laravel\Tests\Support\Format as CustomFormat;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

uses()->beforeEach(function () {
    $this->useResponseConfig([
        'format' => [
            'status' => ['show' => false],
            'code' => ['show' => true],
            'message' => ['alias' => 'msg'],
            'error' => ['show' => false],
        ],
    ]);
    $this->app->singleton(Format::class, CustomFormat::class);
})->in(__FILE__);

test('custom formatter can add fields only to the outer envelope', function () {
    $response = Response::success(new LengthAwarePaginator([1], 1, 15, 1));

    expect($response->status())->toEqual(HttpResponse::HTTP_OK)
        ->and($response->getData(true))->toHaveKey('extra')
        ->and($response->getData(true)['extra'])->toHaveKey('time')
        ->and($response->getData(true)['data'])->not->toHaveKey('extra');
});

test('custom formatter can hide and alias fields', function () {
    $data = Response::success()->getData(true);

    expect($data)->toMatchArray([
        'code' => HttpResponse::HTTP_OK,
        'data' => [],
        'msg' => '操作成功',
    ])->not->toHaveKey('status')
        ->not->toHaveKey('error');
});

enum CatalogError: int
{
    case Missing = HttpResponse::HTTP_NOT_FOUND;
}

test('custom localization uses the HTTP status for null codes and delegates enums to the parent', function () {
    $this->app->instance(Format::class, new class extends Format
    {
        #[Override]
        protected function resolveMessage(?BackedEnum $code, int $httpStatus): string
        {
            return $code === null ? "custom-{$httpStatus}" : parent::resolveMessage($code, $httpStatus);
        }
    });

    expect(Response::ok()->getData()->msg)->toBe('custom-200')
        ->and(Response::success(httpStatus: 200)->getData()->msg)->toBe('custom-200')
        ->and(Response::success(httpStatus: 206)->getData()->msg)->toBe('custom-206')
        ->and(Response::created()->getData()->msg)->toBe('custom-201')
        ->and(Response::fail()->getData()->msg)->toBe('custom-500')
        ->and(Response::errorNotFound()->getData()->msg)->toBe('custom-404')
        ->and(Response::fail(httpStatus: 404)->getData()->msg)->toBe('custom-404')
        ->and(Response::errorConflict()->getData()->msg)->toBe('custom-409')
        ->and(Response::errorNotFound('0')->getData()->msg)->toBe('0');
    $this->getJson('/missing')->assertNotFound()->assertJsonPath('msg', 'custom-404');

    config(['response.exceptions' => [404 => ['http_status' => 409]]]);
    $this->getJson('/missing')->assertConflict()->assertJsonPath('code', 409)->assertJsonPath('msg', 'custom-409');
    expect(Response::errorNotFound()->getData()->msg)->toBe('custom-404')
        ->and(Response::errorNotFound(code: CatalogError::Missing)->getData()->msg)->toBe('Not Found')
        ->and(Response::fail(code: CatalogError::Missing)->getData()->msg)->toBe('Internal Server Error');

    app('translator')->addLines(['enums.'.HttpResponse::class.'.404' => '未找到'], 'zh_CN');
    expect(Response::fail(code: CatalogError::Missing, httpStatus: 404)->getData()->msg)->toBe('未找到');

    app('translator')->addLines(['enums.'.CatalogError::class.'.Missing' => '商品不存在'], 'zh_CN');
    expect(Response::fail(code: CatalogError::Missing)->getData()->msg)->toBe('商品不存在')
        ->and(Response::errorNotFound(code: CatalogError::Missing)->getData()->msg)->toBe('商品不存在');
});
