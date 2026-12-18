<h1 align="center">laravel-response</h1>

<p align="center">统一 Laravel API 的 JSON 响应格式。</p>

<p align="center">
  <a href="README.md">简体中文</a> | <a href="README-EN.md">English</a>
</p>

<div align="center">

![Test](https://github.com/Jiannei/laravel-response/workflows/Test/badge.svg)
[![Pest](https://img.shields.io/badge/Tests-Pest-green?style=flat)](https://pestphp.com)
[![PHPStan](https://img.shields.io/badge/PHPStan-Level%208-brightgreen?style=flat)](https://phpstan.org)
[![Coverage report](https://img.shields.io/badge/Coverage-CI%20report-blue?style=flat)](https://github.com/Jiannei/laravel-response/actions/workflows/test.yml)
[![Pint](https://img.shields.io/badge/Code%20Style-Pint-orange?style=flat)](https://laravel.com/docs/pint)
[![Latest Stable Version](https://poser.pugx.org/jiannei/laravel-response/v)](https://packagist.org/packages/jiannei/laravel-response)
[![Total Downloads](https://poser.pugx.org/jiannei/laravel-response/downloads)](https://packagist.org/packages/jiannei/laravel-response)
[![Monthly Downloads](https://poser.pugx.org/jiannei/laravel-response/d/monthly)](https://packagist.org/packages/jiannei/laravel-response)
[![License](https://poser.pugx.org/jiannei/laravel-response/license)](https://packagist.org/packages/jiannei/laravel-response)

</div>

## 简介

统一控制器和异常处理器的 JSON 响应格式。

## 目录

- [快速开始](#快速开始)
- [特性](#特性)
- [响应格式](#响应格式)
- [安装与版本](#安装与版本)
- [配置](#配置)
  - [字段显隐与别名](#字段显隐与别名)
  - [Laravel Resource](#laravel-resource)
  - [游标分页](#游标分页)
  - [自定义格式化器](#自定义格式化器)
  - [通过枚举配置异常消息](#通过枚举配置异常消息)
- [使用](#使用)
  - [成功响应](#成功响应)
  - [快捷方法](#快捷方法)
  - [失败响应](#失败响应)
  - [异常响应](#异常响应)
  - [按接口版本返回验证错误](#按接口版本返回验证错误)
  - [自定义业务码](#自定义业务码)
  - [本地化业务码描述](#本地化业务码描述)
- [相关链接](#相关链接)
- [赞助与鸣谢](#赞助与鸣谢)
- [协议](#协议)

## 快速开始

开发分支需 PHP `^8.3` 和 Laravel `^13.46`。其他版本见[安装与版本](#安装与版本)。

```shell
composer require jiannei/laravel-response
```

在控制器中使用 `Response` 门面。

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

默认响应（HTTP 200）

```json
{"status": "success", "code": 200, "message": "OK", "data": {"name": "Jiannei"}}
```

## 特性

- 用 `header()` 设置响应头。
- 直接传入模型、集合、Resource 或分页器。
- 自定义字段、异常映射和多语言消息。

## 响应格式

| 字段 | 说明 |
| --- | --- |
| `status` | 成功为 `success`，4xx 为 `error`，5xx 为 `fail` |
| `code` | HTTP 状态码或完整业务码 |
| `message` | 响应消息，支持[本地化](#本地化业务码描述) |
| `data` | 省略或传 `null` 返回 `{}`，传空数组返回 `[]` |
| `error` | 错误详情，默认仅在 `APP_DEBUG=true` 时显示 |

## 安装与版本

| Laravel | 安装命令 |
| --- | --- |
| `^13.44.1` | `composer require jiannei/laravel-response "^7.0"` |
| `^12.74` | `composer require jiannei/laravel-response "^7.0"` |
| 11.x / 12.0.x–12.73.x | `composer require jiannei/laravel-response "^6.0"` |
| 9.x / 10.x | `composer require jiannei/laravel-response "^5.0"` |
| 8.x | `composer require jiannei/laravel-response "^4.0"` |
| 7.x | `composer require jiannei/laravel-response "^3.0"` |
| 6.x | `composer require jiannei/laravel-response "^2.0"` |
| 5.5.x | `composer require jiannei/laravel-response "~1.8"` |

## 配置

按需发布 [config/response.php](config/response.php)。

```shell
php artisan vendor:publish --tag=response
```

### 配置项一览

| 配置项 | 默认值 | 用途 |
| --- | --- | --- |
| `error_code` | `false` | 将失败响应的 HTTP 状态码统一设为 `200` 或 `500` |
| `locale` | `'enums'` | 业务码和 HTTP 状态码共用的[翻译组](#本地化业务码描述) |
| `exception_handler` | `true` | 设为 `false` 保留原异常处理器 |
| `exception` | `[]` | 将异常映射到枚举，或用 `false` 交给 Laravel 处理 |
| `format` | `['error' => (bool) env('APP_DEBUG', false)]` | 控制字段显隐和别名 |

### 字段显隐与别名

`true` 保留字段名，`false` 隐藏字段，字符串指定别名。

```php
return [
    'format' => [
        'status' => false,
        'message' => 'msg',
        'list' => ['data' => 'items'],
    ],
];
```

### Laravel Resource

上例将列表从 `data.data` 改为 `data.items`。用 `withQueryString()` 在分页链接中保留查询参数。

| 分页方法 | 元数据位置 | 字段 |
| --- | --- | --- |
| `paginate()` | `data.meta.pagination` | `count`、`per_page`、`current_page`、`total`、`total_pages`、`links` |
| `simplePaginate()` | `data.meta.pagination` | `count`、`per_page`、`current_page`、`links` |
| `cursorPaginate()` | `data.meta.cursor` | `current`、`prev`、`next`、`count` |

#### 游标分页

```php
$users = User::orderBy('id')->cursorPaginate(15);

return Response::success(UserResource::collection($users));
```

请求下一页时，将 `data.meta.cursor.next` 传给 `cursor`。

#### JSON:API

传入 `JsonApiResource` 或其集合即可保留 JSON:API 格式。

### 自定义格式化器

让 `CustomFormat` 实现 `ResponseFormatter`，并在 `AppServiceProvider::register()` 中绑定。

```php
$this->app->singleton(
    \Jiannei\Response\Laravel\Contracts\ResponseFormatter::class,
    \App\Support\CustomFormat::class,
);
```

默认响应和快捷方法会向格式化器传入 `HttpStatus` 枚举项。用 [`ResponseCode::resolve($code)`](src/Support/ResponseCode.php) 获取整数业务码、HTTP 状态码和响应状态。

继承 [`Format`](src/Support/Format.php) 时，可覆写 `protected function localizedMessage(int $code): ?string`。整数和内置 `HttpStatus` 共用此方法，参数为完整整数码。业务枚举即使与 HTTP 状态码同值，也单独按类名和成员名查找译文，缺译时直接使用 HTTP 状态描述。

### 通过枚举配置异常消息

在 `config/response.php` 中将异常映射到[业务码枚举](#自定义业务码)，消息取自[语言文件](#本地化业务码描述)。

```php
use App\Enums\ResponseEnum;
use Illuminate\Database\Eloquent\ModelNotFoundException;

return [
    'exception' => [
        ModelNotFoundException::class => ResponseEnum::MODEL_NOT_FOUND,
    ],
];
```

## 使用

### 成功响应

```php
use App\Http\Resources\UserResource;
use App\Models\User;

$users = User::paginate(15)->withQueryString();

return Response::success(UserResource::collection($users));
```

| 场景 | `Response::success()` 参数 | 读取位置 |
| --- | --- | --- |
| 全部 | `UserResource::collection(User::all())` | `data.data` |
| 分页 | `UserResource::collection($users)` | `data.data`、`data.meta.pagination` |
| 单条 | `new UserResource(User::findOrFail($id))` | `data` |

### 快捷方法

| 方法 | 默认 HTTP 状态码 |
| --- | --- |
| `Response::ok()` | 200 |
| `Response::localize($code)` | 由业务码决定 |
| `Response::created($data)` | 201 |
| `Response::accepted($data)` | 202 |
| `Response::noContent()` | 204，响应体为空 |
| `Response::errorBadRequest()` / `errorUnauthorized()` / `errorForbidden()` | 400 / 401 / 403 |
| `Response::errorNotFound()` / `errorMethodNotAllowed()` / `errorInternal()` | 404 / 405 / 500 |

### 失败响应

`Response::fail()` 默认返回 HTTP 500。传入[业务码枚举](#自定义业务码)时，前三位决定 HTTP 状态码。

```php
use App\Enums\ResponseEnum;

return Response::fail('User not found', ResponseEnum::MODEL_NOT_FOUND);
```

```json
{"status": "error", "code": 404001, "message": "User not found", "data": {}}
```

### 异常响应

请求头加上 `Accept: application/json`。

- 验证失败返回 HTTP 422，`message` 显示首条错误。
- [配置异常映射](#通过枚举配置异常消息)后，`User::findOrFail($id)` 找不到记录时返回 HTTP 404 和业务码 `404001`。
- 在控制器外用 `abort(Response::errorForbidden())` 返回 HTTP 403。

关闭调试时，内置 JSON 异常处理器会隐藏映射前或映射后为 5xx 的异常原文和详情。对 HTTP 异常，映射前或映射后为 404 时也会隐藏。处理器在应用 `error_code` 覆盖之前判断，保留完整业务码和公开译文。

对于这些异常，默认格式化器在 `format.error` 为 `false` 时省略详情字段，为 `true` 或别名时返回空对象，例如 `"error": {}` 或 `"details": {}`。可为 [`HttpStatus::HTTP_SERVICE_UNAVAILABLE`](#本地化业务码描述) 配置 503 提示。

### 按接口版本返回验证错误

仅为 V1 的 422 验证错误返回 `data.errors`。在 `bootstrap/app.php` 顶部导入以下类，在 `withExceptions` 中注册回调。

```php
use App\Enums\ResponseEnum;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Enums\HttpStatus;

$exceptions->shouldRenderJsonWhen(
    fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson()
);

$exceptions->render(function (ValidationException $e, Request $request) {
    if (
        ! $request->is('api/v1', 'api/v1/*')
        || $e->response !== null
        || $e->status !== HttpStatus::HTTP_UNPROCESSABLE_ENTITY->value
    ) {
        return null;
    }

    return app(ResponseFormatter::class)->make(
        data: ['errors' => $e->errors()],
        code: ResponseEnum::VALIDATION_FAILED,
    );
});
```

### 自定义业务码

```php
<?php
// app/Enums/ResponseEnum.php
namespace App\Enums;

enum ResponseEnum: int
{
    case MODEL_NOT_FOUND = 404001;
    case VALIDATION_FAILED = 4220001;
}
```

```php
use App\Enums\ResponseEnum;

return Response::fail(code: ResponseEnum::MODEL_NOT_FOUND);
```

### 本地化业务码描述

业务码和内置的 [`HttpStatus`](src/Enums/HttpStatus.php) 共用 `lang/zh_CN/enums.php`。按枚举类分组，用 `->name` 作键，与 `jiannei/laravel-enum` 的默认译文格式一致。

```php
<?php

use App\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Enums\HttpStatus;

return [
    ResponseEnum::class => [
        ResponseEnum::MODEL_NOT_FOUND->name => '数据未找到',
        ResponseEnum::VALIDATION_FAILED->name => '验证失败',
    ],
    HttpStatus::class => [
        HttpStatus::HTTP_NOT_FOUND->name => '未找到资源',
        HttpStatus::HTTP_SERVICE_UNAVAILABLE->name => '服务暂不可用',
    ],
];
```

调用时直接传枚举项。快捷方法使用对应的 `HttpStatus`，未映射的 HTTP 异常按状态码匹配该枚举。

| 调用 | `code` | `message`（`zh_CN`） |
| --- | --- | --- |
| `Response::fail(code: ResponseEnum::MODEL_NOT_FOUND)` | 404001 | 数据未找到 |
| `Response::errorNotFound()` | 404 | 未找到资源 |
| `Response::localize(HttpStatus::HTTP_SERVICE_UNAVAILABLE)` | 503 | 服务暂不可用 |

显式传入的非空消息优先。Laravel 在当前语言和回退语言中都找不到对应的枚举译文时，使用 HTTP 状态描述。

## 相关链接

- [laravel-api-starter 模板项目](https://github.com/Jiannei/laravel-api-starter)

### 社区讨论文章

- [是时候使用 Lumen 8 + API Resource 开发项目了！](https://learnku.com/articles/45311)
- [教你更优雅地写 API 之「路由设计」](https://learnku.com/articles/45526)
- [教你更优雅地写 API 之「规范响应数据」](https://learnku.com/articles/52784)
- [教你更优雅地写 API 之「枚举使用」](https://learnku.com/articles/53015)
- [教你更优雅地写 API 之「记录日志」](https://learnku.com/articles/53669)
- [教你更优雅地写 API 之「灵活地任务调度」](https://learnku.com/articles/58403)

## 赞助与鸣谢

感谢 JetBrains 提供开源项目许可。

[![](https://resources.jetbrains.com/storage/products/company/brand/logos/jb_beam.svg)](https://www.jetbrains.com/?from=https://github.com/jiannei)

### Contributors ✨

<!-- ALL-CONTRIBUTORS-LIST:START - Do not remove or modify this section -->
<!-- prettier-ignore-start -->
<!-- markdownlint-disable -->
<table>
  <tr>
    <td align="center"><a href="https://github.com/vanthao03596"><img src="https://avatars.githubusercontent.com/u/34786441?v=4?s=100" width="100px;" alt=""/><br /><sub><b>Pham Thao</b></sub></a><br /><a href="#design-vanthao03596" title="Design">🎨</a></td>
    <td align="center"><a href="https://www.guanguans.cn"><img src="https://avatars.githubusercontent.com/u/22309277?v=4?s=100" width="100px;" alt=""/><br /><sub><b>guanguans</b></sub></a><br /><a href="https://github.com/jiannei/laravel-response/issues?q=author%3Aguanguans" title="Bug reports">🐛</a></td>
  </tr>
</table>

<!-- markdownlint-restore -->
<!-- prettier-ignore-end -->

<!-- ALL-CONTRIBUTORS-LIST:END -->

### Stargazers over time

[![Stargazers over time](https://starchart.cc/jiannei/laravel-response.svg)](https://starchart.cc/jiannei/laravel-response)

## 协议

MIT 许可证（MIT）。有关更多信息，请参见[协议文件](LICENSE)。
