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
    - [自定义格式化器](#自定义格式化器)
  - [通过枚举配置异常消息](#通过枚举配置异常消息)
- [使用](#使用)
  - [成功响应](#成功响应)
  - [快捷方法](#快捷方法)
  - [失败响应](#失败响应)
  - [异常响应](#异常响应)
  - [验证错误](#验证错误)
  - [自定义业务码](#自定义业务码)
  - [本地化业务码描述](#本地化业务码描述)
- [相关链接](#相关链接)
- [赞助与鸣谢](#赞助与鸣谢)
- [协议](#协议)

## 快速开始

v7 需要 PHP `^8.3` 和 Laravel `^13.46`。其他 Laravel 版本见[安装与版本](#安装与版本)。

```shell
composer require jiannei/laravel-response "^7.0"
```

在控制器中使用 `Response` 门面。

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

默认响应（HTTP 200）

```json
{"status": "success", "code": 200, "message": "OK", "data": {"name": "Jiannei"}, "error": {}}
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
| `error` | 显示验证消息或主动传入的错误数据。异常调试详情仅在调试模式下生成 |

## 安装与版本

| Laravel | 安装命令 |
| --- | --- |
| `^13.46` | `composer require jiannei/laravel-response "^7.0"` |
| 11.x / 12.x | `composer require jiannei/laravel-response "^6.0"` |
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
| `error_code` | `false` | 保留业务码对应的 HTTP 状态码，或设为整数 `200`、`500` 统一[失败响应](#失败响应)的 HTTP 状态码 |
| `exception_handler` | `true` | 设为 `false` 保留应用的异常处理器，仍可使用 `Response` 门面 |
| `exceptions` | `[]` | 将具体异常类或 4xx、5xx 状态码映射到业务错误枚举或 HTTP 错误状态码。单条规则设为 `false` 时使用 Laravel 原生响应 |
| `format` | 原字段名，全部显示 | 配置顶层字段 `status`、`code`、`message`、`data`、`error` |
| `format.data.fields` | 原字段名，全部显示 | 配置资源集合和分页器的内层字段 `data`、`meta` |

### 字段显隐与别名

`alias` 设置输出字段名，`show` 控制显隐。两项可以单独设置，隐藏字段会保留别名。别名不能为空，不能是数字字符串，也不能包含 `.`。同一层级的可见字段不能重名。

```php
return [
    'format' => [
        'status' => ['show' => false],
        'message' => ['alias' => 'msg', 'show' => true],
        'data' => [
            'alias' => 'payload',
            'fields' => [
                'data' => ['alias' => 'items'],
                'meta' => ['alias' => 'info', 'show' => false],
            ],
        ],
    ],
];
```

上例隐藏 `status`，将 `message` 改名为 `msg`，将外层 `data` 改名为 `payload`。对于资源集合和分页器，列表位于 `payload.items`，元数据默认隐藏。普通业务数据中的同名字段不受 `fields` 影响。

运行时使用原字段名修改配置。下面的设置会重新显示元数据，路径为 `payload.info`。

```php
config(['response.format.data.fields.meta.show' => true]);
```

### 自定义格式化器

让 `CustomFormat` 继承 [`Format`](src/Support/Format.php)，并在 `AppServiceProvider::register()` 中绑定。普通 JSON 响应和扩展包接管的 JSON 错误响应会共用该格式化器。

```php
$this->app->singleton(
    \Jiannei\Response\Laravel\Support\Format::class,
    \App\Support\CustomFormat::class,
);
```

用 [`Format::resolveCode($code)`](src/Support/Format.php) 获取整数业务码、HTTP 状态码和响应状态。

覆写 `protected function localizedMessage(int $code): ?string` 可自定义整数码的消息。它接收完整的整数码，业务枚举则按类名和成员名[查找译文](#本地化业务码描述)。

### 通过枚举配置异常消息

在 `config/response.php` 中将异常映射到[业务码枚举](#自定义业务码)，消息取自[语言文件](#本地化业务码描述)。

```php
use App\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return [
    'exceptions' => [
        NotFoundHttpException::class => ResponseEnum::MODEL_NOT_FOUND,
        HttpResponse::HTTP_UNPROCESSABLE_ENTITY => ResponseEnum::VALIDATION_FAILED,
    ],
];
```

扩展包按 Laravel 转换后的异常匹配。例如，模型和路由未找到都会匹配 `NotFoundHttpException`。需要区分业务原因时，可以在应用中定义异常并将其映射到业务码。

先精确匹配异常类，再匹配 HTTP 状态码。父类和接口不会匹配子类。未命中时保留有效的原始状态码，超出 100–599 的状态码回退到 500。示例中的 422 规则不会影响自定义的 409 验证响应。

**规则设为 `false` 时，Laravel 直接渲染响应。** 这会跳过后续规则和扩展包的异常信息隐藏逻辑。即使关闭调试，响应也可能包含模型名、记录 ID 或 HTTP 异常原文。

## 使用

### 成功响应

```php
use App\Http\Resources\UserResource;
use App\Models\User;
use Jiannei\Response\Laravel\Support\Facades\Response;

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

`created()` 和 `accepted()` 可通过 `location` 参数设置 `Location` 响应头。HTTP 204 和 205 的响应体为空。

### 失败响应

`Response::fail()` 默认返回 HTTP 500。传入整数或[业务码枚举](#自定义业务码)时，前三位必须是 4xx 或 5xx。默认情况下，`4220001` 返回 HTTP 422，`5030001` 返回 HTTP 503。

```php
use App\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::fail('User not found', ResponseEnum::MODEL_NOT_FOUND);
```

```json
{"status": "error", "code": 404001, "message": "User not found", "data": {}, "error": {}}
```

在 `config/response.php` 中将 `error_code` 设为 `200` 或 `500`，上例的 HTTP 状态码就会从 404 改为指定值，JSON 内容保持不变。设为 `200` 时，客户端应根据响应体中的 `status` 或 `code` 判断是否成功。

该配置适用于默认格式化器生成的失败响应，包括 `fail()`、错误快捷方法和扩展包处理的 JSON 异常。成功响应和交给 Laravel 原生处理的异常不受影响。

`Response::fail()` 省略 `errors` 或传入 `null`、空数组时，`error` 为 `{}`。传入对象时保留其序列化结果，例如空的 `MessageBag` 或 `Collection` 会返回 `[]`。

### 异常响应

扩展包默认注册 [Handler](src/Http/Exceptions/Handler.php)。请求可携带 `Accept: application/json`，应用也可通过 `shouldRenderJsonWhen()` 指定哪些请求返回 JSON。Laravel 的 `render()`、`respond()` 回调和预设响应仍然有效。

在 API 中需要立即中断执行时，可以把 `Response::fail()` 传给 Laravel 的 `abort()`。预先构造的 JSON 响应会跳过扩展包的异常映射。

```php
use App\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Support\Facades\Response;

abort(Response::fail(code: ResponseEnum::MODEL_NOT_FOUND, errors: ['resource' => 'user']));
```

关闭调试时，内置 JSON 异常处理器会隐藏映射前或映射后为 5xx 的异常原文和详情。对 HTTP 异常，映射前或映射后为 404 时也会隐藏。处理器在应用 `error_code` 之前完成判断，响应体保留完整业务码和公开译文。

生产环境默认保留 `error` 字段。传入 `Response::fail(errors: ...)` 的数据会直接返回给客户端，请只传入可公开的内容。可为 [`HttpResponse::HTTP_SERVICE_UNAVAILABLE`](#本地化业务码描述) 配置 503 提示。

### 验证错误

验证失败时，顶层 `error` 默认按字段列出全部消息，关闭调试后也会显示。`format.error.show` 和 `format.error.alias` 对验证消息、业务错误和异常详情统一生效。未配置映射时，`message` 使用首条验证消息。配置 `422` 映射后，`code` 和 `message` 使用对应的业务码和译文。

```json
{
    "status": "error",
    "code": 422,
    "message": "Invalid email.",
    "data": {},
    "error": {
        "email": ["Invalid email.", "Too long."]
    }
}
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
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::fail(code: ResponseEnum::MODEL_NOT_FOUND);
```

### 本地化业务码描述

业务枚举和 Symfony HTTP 状态码共用 Laravel 的 `lang/{locale}/enums.php`。语言由 `app.locale` 和 `app.fallback_locale` 控制，也可以在请求中用 `app()->setLocale('en')` 切换。

在 `lang/zh_CN/enums.php` 中，业务枚举按类名分组，用 `->name` 作键。HTTP 译文放在 `HttpResponse::class` 下，直接用 Symfony 的整数常量作键。

```php
<?php

use App\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

return [
    ResponseEnum::class => [
        ResponseEnum::MODEL_NOT_FOUND->name => '数据未找到',
        ResponseEnum::VALIDATION_FAILED->name => '验证失败',
    ],
    HttpResponse::class => [
        HttpResponse::HTTP_NOT_FOUND => '未找到资源',
        HttpResponse::HTTP_SERVICE_UNAVAILABLE => '服务暂不可用',
    ],
];
```

快捷方法和未映射的 HTTP 异常在没有显式消息时按状态码共用译文。业务枚举即使与 HTTP 状态码同值，也使用自己的翻译键。

| 调用 | `code` | `message`（`zh_CN`） |
| --- | --- | --- |
| `Response::fail(code: ResponseEnum::MODEL_NOT_FOUND)` | 404001 | 数据未找到 |
| `Response::errorNotFound()` | 404 | 未找到资源 |
| `Response::localize(HttpResponse::HTTP_SERVICE_UNAVAILABLE)` | 503 | 服务暂不可用 |

显式传入的非空消息优先。当前语言和回退语言都缺少译文时，使用 HTTP 状态描述。如果 Symfony 也没有对应的描述，`message` 为空字符串。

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
