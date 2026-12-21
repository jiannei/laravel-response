<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Jiannei\Response\Laravel\Tests\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

return [
    HttpResponse::class => [
        HttpResponse::HTTP_OK => '操作成功',
        HttpResponse::HTTP_UNAUTHORIZED => '授权失败',
    ],

    ResponseEnum::class => [
        ResponseEnum::SERVICE_REGISTER_SUCCESS->name => '注册成功',
        ResponseEnum::SERVICE_LOGIN_SUCCESS->name => '登录成功',
        ResponseEnum::SERVICE_REGISTER_ERROR->name => '注册失败',
        ResponseEnum::SERVICE_LOGIN_ERROR->name => '登录失败',
        ResponseEnum::CLIENT_PARAMETER_ERROR->name => '参数错误',
        ResponseEnum::CLIENT_CREATED_ERROR->name => '数据已存在',
        ResponseEnum::CLIENT_DELETED_ERROR->name => '数据不存在',
        ResponseEnum::UNAUTHENTICATED->name => '请先登录',
        ResponseEnum::MODEL_NOT_FOUND->name => '数据未找到',
        ResponseEnum::VALIDATION_FAILED->name => '验证失败',
        ResponseEnum::SYSTEM_ERROR->name => '服务器错误',
        ResponseEnum::SYSTEM_UNAVAILABLE->name => '服务器正在维护，暂不可用',
        ResponseEnum::SYSTEM_CACHE_CONFIG_ERROR->name => '缓存配置错误',
        ResponseEnum::SYSTEM_CACHE_MISSED_ERROR->name => '缓存未命中',
        ResponseEnum::SYSTEM_CONFIG_ERROR->name => '系统配置错误',
    ],
];
