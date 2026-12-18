<h1 align="center">laravel-response</h1>

<p align="center">为 Laravel API 项目提供一个规范统一的响应数据格式。</p>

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

`laravel-response` 让控制器和异常处理器返回相同格式的 JSON。你可以直接使用 HTTP 状态码，也可以用 PHP 枚举定义业务码。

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

当前开发分支需要 PHP `^8.3` 和 Laravel `^13.46`。其他版本请参阅[安装与版本](#安装与版本)。

```shell
composer require jiannei/laravel-response
```

在控制器中导入扩展包的 `Response` 门面。

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

使用默认配置、关闭调试且未设置译文时，返回 HTTP 200。

```json
{"status": "success", "code": 200, "message": "OK", "data": {"name": "Jiannei"}}
```

## 特性

- 返回 Laravel 原生 `JsonResponse`，可链式调用 `header()`。
- 支持 Eloquent 模型、集合、Resource 和分页器。
- 可重命名或隐藏字段，将异常映射到业务码，并按语言返回消息。

## 响应格式

| 字段 | 说明 |
| --- | --- |
| `status` | 成功为 `success`，4xx 为 `error`，5xx 为 `fail` |
| `code` | HTTP 状态码或完整业务码 |
| `message` | 优先使用传入的消息，其次是译文，最后是 HTTP 状态描述 |
| `data` | 业务数据。省略或传入 `null` 时为 `{}`，空数组保留为 `[]` |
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

使用 Laravel 13.0–13.44.0 的项目，请先升级到 13.44.1 或更高的 13.x 版本，再安装扩展包 7.x。

## 配置

默认配置开箱即用。需要自定义时，运行以下命令发布 [config/response.php](config/response.php)。

```shell
php artisan vendor:publish --tag=response
```

### 配置项一览

| 配置项 | 默认值 | 用途 |
| --- | --- | --- |
| `error_code` | `false` | 设为 `200` 或 `500` 可统一失败响应的 HTTP 状态码 |
| `locale` | `'response'` | 数字码翻译键前缀。枚举优先使用 `enums` 分组 |
| `exception_handler` | `true` | 设为 `false` 可保留应用原有的异常处理器 |
| `exception` | `[]` | 将异常类映射到业务码枚举或 `false`，后者交给 Laravel 处理 |
| `format` | `['error' => (bool) env('APP_DEBUG', false)]` | 控制字段显隐和别名 |

### 字段显隐与别名

`true` 保留原名，`false` 隐藏字段，字符串指定新名称。下例隐藏 `status`，将 `message` 改为 `msg`，分页列表改为 `data.items`。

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

用 `UserResource` 控制每条记录的输出字段。需要在分页链接中保留查询参数时，先对分页器调用 `withQueryString()`，再创建 Resource 集合。

配置 `format.list.data = 'items'` 后，Resource 集合与分页器的记录位于 `data.items`，默认位置为 `data.data`。空集合返回 `items: []` 和 `meta: {}`。直接传入普通空数组时仍为 `data: []`。

| 分页方法 | 元数据位置 | 字段 |
| --- | --- | --- |
| `paginate()` | `data.meta.pagination` | `count`、`per_page`、`current_page`、`total`、`total_pages`、`links` |
| `simplePaginate()` | `data.meta.pagination` | `count`、`per_page`、`current_page`、`links` |
| `cursorPaginate()` | `data.meta.cursor` | `current`、`prev`、`next`、`count` |

`count` 表示当前页记录数。没有上一页和下一页时，`links` 为 `{}`。

#### 游标分页

```php
$users = User::orderBy('id')->cursorPaginate(15);

return Response::success(UserResource::collection($users));
```

将 `data.meta.cursor.next` 的值作为下一次请求的 `cursor` 参数。

#### JSON:API

`JsonApiResource` 及其集合沿用 Laravel 的 JSON:API 格式，无需额外包装。

### 自定义格式化器

实现 `ResponseFormatter` 接口，在 `AppServiceProvider::register()` 中绑定自定义类。门面和异常处理器共用该实现。

```php
$this->app->singleton(
    \Jiannei\Response\Laravel\Contracts\ResponseFormatter::class,
    \App\Support\CustomFormat::class,
);
```

### 通过枚举配置异常消息

在 `config/response.php` 中将异常映射到[业务码枚举](#自定义业务码)。消息取自[语言文件](#本地化业务码描述)。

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

以下示例沿用[快速开始](#快速开始)中的门面，除特别说明外均使用默认配置。

### 成功响应

```php
use App\Http\Resources\UserResource;
use App\Models\User;

$users = User::paginate(15)->withQueryString();

return Response::success(UserResource::collection($users));
```

| 场景 | 传给 `Response::success()` 的数据 | 读取位置 |
| --- | --- | --- |
| 返回全部数据 | `UserResource::collection(User::all())` | `data.data` |
| 返回分页数据 | `UserResource::collection($users)` | `data.data`、`data.meta.pagination` |
| 返回单条数据 | `new UserResource(User::findOrFail($id))` | `data` |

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

`Response::fail()` 默认返回 HTTP 500。可以传入消息和业务码，例如 `404001` 的前三位决定 HTTP 状态码，响应体保留完整业务码。

```php
return Response::fail('User not found', 404001);
```

```json
{"status": "error", "code": 404001, "message": "User not found", "data": {}}
```

### 异常响应

客户端发送 `Accept: application/json` 即可请求 JSON 异常响应。

- **表单验证失败**时，默认返回 HTTP 422，`message` 为第一条验证错误。
- **模型不存在**时，`User::findOrFail($id)` 会抛出异常。配置[异常映射](#通过枚举配置异常消息)后，响应为 HTTP 404，业务码为 `404001`。
- **在控制器外终止请求**时，直接传入响应对象，例如 `abort(Response::errorForbidden())`。

**关闭调试时的 5xx 消息**　内置 JSON 异常处理器会隐藏 HTTP 5xx 异常原文。即使开启或重命名 `error`，详情也只返回 `{}`。普通异常映射前后只要有一方为 5xx，就会应用这项保护。`Retry-After` 等协议头会保留。

如果曾用 `abort(503, '...')` 向客户端传递消息，请改用 `response.503` 译文、[枚举映射](#通过枚举配置异常消息)或 `abort(Response::fail('Service unavailable', 503))`。显式响应、应用自定义渲染和交回 Laravel 处理的异常由应用负责控制公开内容。

### 按接口版本返回验证错误

`response.exception` 的映射对所有路由生效。如果只希望 V1 返回完整的 `data.errors`，可在 `bootstrap/app.php` 顶部导入以下类型，将回调放入现有的 `withExceptions` 闭包中。示例使用下文的 [ResponseEnum](#自定义业务码)，无需开启 `format.error`。

```php
use App\Enums\ResponseEnum;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;

$exceptions->shouldRenderJsonWhen(
    fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson()
);

$exceptions->render(function (ValidationException $e, Request $request) {
    if (! $request->is('api/v1', 'api/v1/*') || $e->response !== null || $e->status !== 422) {
        return null;
    }

    return app(ResponseFormatter::class)->make(
        data: ['errors' => $e->errors()],
        code: ResponseEnum::VALIDATION_FAILED,
    );
});
```

这里同时匹配 `/api` 和子路径，即使请求没有 `Accept` 或请求 HTML，也返回 JSON 异常响应。V1 的常规验证失败返回 HTTP 422 和业务码 `4220001`，`data.errors` 按字段保留全部提示。请确保这些提示适合公开。

回调返回 `null` 时继续原有流程，保留旧接口、自定义验证状态和预构建响应。同样可以在 `AuthenticationException` 回调中仅对 V1 返回 `Response::fail(code: 4010001)`，旧接口继续返回 `401`。

### 自定义业务码

用 PHP 枚举定义业务码，供控制器和异常处理器共用。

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

传入枚举项时，默认格式化器按 `enums.<完整类名>.<枚举项名称>` 查找译文，与 `jiannei/laravel-enum` 的默认 `description()` 共用 `lang/zh_CN/enums.php`。原生 `BackedEnum` 也适用，无需安装额外依赖或登记枚举类。

```php
use App\Enums\ResponseEnum;

return [
    ResponseEnum::class => [
        'MODEL_NOT_FOUND' => '数据未找到',
        'VALIDATION_FAILED' => '验证失败',
    ],
];
```

语言为 `zh_CN` 时，`Response::fail(code: ResponseEnum::MODEL_NOT_FOUND)` 和上面的模型异常映射都返回「数据未找到」。如果只使用枚举，维护这份译文即可。

直接传入 `404001` 或整数枚举的 `->value` 时，只查数字键。默认在 `lang/zh_CN/response.php` 中以完整业务码为键添加译文。

```php
return [
    404001 => '资源不存在',
];
```

显式非空消息优先。传入枚举时，先按 Laravel 的当前语言和回退语言查找枚举键，再尝试数字键。找不到译文时使用 HTTP 状态描述。上例中两种调用的 HTTP 状态均为 404，响应体的 `code` 均为整数 `404001`。

从 7.2 升级时，若两处译文不同，请确认枚举译文适合对外展示。仍要沿用数字译文时可传入整数码。格式化器直接读取语言键，不调用自定义 `description()` 方法。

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
