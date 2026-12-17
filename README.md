<h1 align="center">laravel-response</h1>

<p align="center">为 Laravel API 项目提供一个规范统一的响应数据格式。</p>

<p align="center">
  <a href="README.md">简体中文</a> | <a href="README-EN.md">English</a>
</p>

<div align="center">

![Test](https://github.com/Jiannei/laravel-response/workflows/Test/badge.svg)
[![Pest](https://img.shields.io/badge/Tests-Pest-green?style=flat)](https://pestphp.com)
[![PHPStan](https://img.shields.io/badge/PHPStan-Level%208-brightgreen?style=flat)](https://phpstan.org)
[![Code Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen?style=flat)](https://github.com/Jiannei/laravel-response)
[![Pint](https://img.shields.io/badge/Code%20Style-Pint-orange?style=flat)](https://laravel.com/docs/pint)
[![Latest Stable Version](https://poser.pugx.org/jiannei/laravel-response/v)](https://packagist.org/packages/jiannei/laravel-response)
[![Total Downloads](https://poser.pugx.org/jiannei/laravel-response/downloads)](https://packagist.org/packages/jiannei/laravel-response)
[![Monthly Downloads](https://poser.pugx.org/jiannei/laravel-response/d/monthly)](https://packagist.org/packages/jiannei/laravel-response)
[![License](https://poser.pugx.org/jiannei/laravel-response/license)](https://packagist.org/packages/jiannei/laravel-response)

</div>

> **🎉 现已支持 Laravel 13！** 支持 Laravel 5.5 ~ 13.x，PHP 7.0 ~ 8.5（当前分支要求见下方版本说明）。

## 简介

`laravel-response` 用于统一 API 开发过程中「成功」「失败」「异常」三种情况的响应数据格式。

它在 Laravel 原生 `\Illuminate\Http\JsonResponse` 之上做了轻量封装，使用时没有额外的心理负担：既可以返回易于理解的 HTTP 状态码，也可以通过 `ResponseEnum` 定义描述性的业务操作码。

## 目录

- [快速开始](#快速开始)
- [特性](#特性)
- [响应格式](#响应格式)
- [安装与版本](#安装与版本)
- [配置](#配置)
- [使用](#使用)
  - [成功响应](#成功响应)
  - [快捷方法](#快捷方法)
  - [失败响应](#失败响应)
  - [异常响应](#异常响应)
  - [自定义业务码](#自定义业务码)
  - [本地化业务码描述](#本地化业务码描述)
- [相关链接](#相关链接)
- [赞助与鸣谢](#赞助与鸣谢)
- [协议](#协议)

## 快速开始

**环境要求**：PHP `^8.2`，Laravel `^12.74` 或 `^13.44.1`（历史版本见[安装与版本](#安装与版本)）。

```shell
# 1. 安装扩展包（Laravel 13 使用 ^7.0，Laravel 12 使用 ^6.0）
composer require jiannei/laravel-response "^7.0" -vvv

# 2. 发布配置文件（可选，需要自定义字段或异常规则时）
php artisan vendor:publish --provider="Jiannei\Response\Laravel\Providers\LaravelServiceProvider"
```

如需自定义业务码与多语言描述，再安装 `jiannei/laravel-enum`：

```shell
composer require jiannei/laravel-enum "^4.0" -vvv
```

Laravel 11+ 已内置更好的异常处理机制，可跳过异常处理配置；Laravel 5.5 ~ 10 需在 `app/Exceptions/Handler.php` 中使用 `ExceptionTrait`（见[配置](#配置)）。

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

## 特性

- **统一响应格式**：固定包含 `code`、`status`、`message`、`data`，以及仅在开发环境（`APP_DEBUG=true`）默认返回的 `error` 字段（格式设计参考：[RESTful 服务最佳实践](https://www.cnblogs.com/jaxu/p/7908111.html#a_8_2)）。
- **完全兼容 JsonResponse**：可继续链式调用 `JsonResponse` 的所有 public 方法，例如 `Response::success()->header('X-foo', 'bar')`。
- **合理的 HTTP 状态码**：默认使用 RESTful 严格模式，也可配置异常时统一返回 200（多数项目的做法）。
- **支持多种数据类型**：格式化 Laravel 的 `Api Resource`、`Api Resource Collection`、`Paginator`（简单分页）、`LengthAwarePaginator`（普通分页）、`Eloquent\Model`、`Eloquent\Collection`，以及普通 `array`、`string` 等。
- **完善的异常处理**：根据 debug 开关返回异常信息、验证异常信息，并支持修改特定异常的 HTTP 状态码或提示信息（如将 `No query results for model` 改为 `数据未找到`）。
- **灵活的字段配置**：可控制字段显隐及别名，例如将 `message` 改为 `msg`，或将分页数据内层 `data` 改为 `list`（`res.data.data` → `res.data.list`）。
- **与 `league/fractal` 格式一致**：分页数据格式化结果与 `league/fractal` transformer（DingoApi 使用该扩展）保持一致，便于平滑迁移。
- **业务码与本地化（可选）**：内置 HTTP 标准状态码，同时支持通过 `ResponseEnum` 扩展业务响应码，并支持多语言描述（需安装 `jiannei/laravel-enum`）。

## 响应格式

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `status` | string | 响应状态：`success`、`fail` 或 `error` |
| `code` | int | 响应码：标准 HTTP 状态码或自定义业务码 |
| `message` | string | 响应描述，支持多语言 |
| `data` | mixed | 业务数据，无数据时为空对象 `{}` |
| `error` | mixed | 错误详情，默认仅在 `APP_DEBUG=true` 时返回 |

## 安装与版本

自定义业务操作码部分依赖 [jiannei/laravel-enum](https://github.com/Jiannei/laravel-enum)，需要时请先安装。

> **当前开发分支要求 Laravel ≥ 12.74 或 ≥ 13.44.1**（Laravel 11 已 EOL，请使用对应历史版本）。

| Laravel 版本 | response 版本 | enum 版本 | PHP 版本要求 |
| --- | --- | --- | --- |
| 5.5.* | ~1.8 | ~1.4 | ^7.0 |
| 6.* | ^2.0 | ~1.4 | ^7.2 |
| 7.* | ^3.0 | ^2.0 | ^7.2.5 |
| 8.* | ^4.0 | ^3.0 | ^7.3 |
| 9.* - 10.* | ^5.0 | ^3.0 | ^8.0 |
| 11.* | ^6.0 | ^4.0 | ^8.2 |
| 12.* | ^6.0 | ^4.0 | ^8.2 |
| 13.* | ^7.0 | ^4.0 | ^8.3 |

<details>
<summary>按 Laravel 版本查看安装命令</summary>

```shell
# Laravel 5.5
composer require jiannei/laravel-response "~1.8" -vvv
composer require jiannei/laravel-enum "~1.4" -vvv # 可选

# Laravel 6.x
composer require jiannei/laravel-response "^2.0" -vvv
composer require jiannei/laravel-enum "~1.4" -vvv # 可选

# Laravel 7.x
composer require jiannei/laravel-response "^3.0" -vvv
composer require jiannei/laravel-enum "^2.0" -vvv # 可选

# Laravel 8.x
composer require jiannei/laravel-response "^4.0" -vvv
composer require jiannei/laravel-enum "^3.0" -vvv # 可选

# Laravel 9.x - 10.x
composer require jiannei/laravel-response "^5.0" -vvv
composer require jiannei/laravel-enum "^3.0" -vvv # 可选

# Laravel 11.x - 12.x
composer require jiannei/laravel-response "^6.0" -vvv
composer require jiannei/laravel-enum "^4.0" -vvv # 可选

# Laravel 13.x
composer require jiannei/laravel-response "^7.0" -vvv
composer require jiannei/laravel-enum "^4.0" -vvv # 可选
```

</details>

> **版本说明**
> - Laravel 11+ 内置了更好的异常处理机制，可省略手动配置异常处理的步骤。
> - Lumen 已停止维护，本包不再提供 Lumen 适配器。
> - 推荐使用最新版本以获得更好的性能与安全性。

## 配置

### 发布配置文件

```shell
php artisan vendor:publish --provider="Jiannei\Response\Laravel\Providers\LaravelServiceProvider"
```

### 格式化异常响应（Laravel 11+ 可省略）

引入 `ExceptionTrait` 后，API 请求产生的异常都会被格式化为统一响应。要求请求头包含 `Accept: application/json`（`/json` 或 `+json`），或是带有 `X-Requested-With: XMLHttpRequest` 的 AJAX 请求。

```php
<?php

// app/Exceptions/Handler.php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Jiannei\Response\Laravel\Support\Traits\ExceptionTrait;
use Throwable;

class Handler extends ExceptionHandler
{
    use ExceptionTrait;
    // ...
}
```

### 配置项一览

| 配置键 | 默认值 | 说明 |
| --- | --- | --- |
| `error_code` | `false` | 失败响应统一覆盖 HTTP 状态码：`false` 不覆盖（返回 404/401/500 等真实状态码）、`200` 全部返回 200、`500` 全部返回 500 |
| `encoding_options` | `JSON_UNESCAPED_UNICODE \| JSON_UNESCAPED_SLASHES` | 全局 JSON 编码选项；异常规则中的 `options` 可单独覆盖 |
| `locale` | `'enums'` | 多语言文件命名空间，对应 `lang/{locale}/enums.php` |
| `exception` | 见下方说明 | 按异常类全名（FQCN）配置 `code` / `message` / `error` / `header` / `options`；设为 `false` 时回退 Laravel 默认处理 |
| `format.class` | `Format::class` | 自定义格式化类，必须继承 `Jiannei\Response\Laravel\Support\Format`，构造器接收配置数组 |
| `format.config.{key}.alias` | 字段原名 | 字段别名，如将 `message` 改为 `msg`、`data.data` 改为 `list` |
| `format.config.{key}.show` | `true` | 是否输出该字段；`error.show` 默认跟随 `APP_DEBUG`（开发环境返回，生产环境不输出） |

> 已发布过配置的项目，如需 `error` 字段自动跟随 `APP_DEBUG`，请手动将 `format.config.error.show` 改为 `(bool) env('APP_DEBUG', false)`。

默认的 `exception` 规则：

```php
'exception' => [
    ValidationException::class => [
        'code' => 422,
    ],
    AuthenticationException::class => [
    ],
    NotFoundHttpException::class => [
        'message' => '',
    ],
    ModelNotFoundException::class => [
        'message' => '',
    ],
],
```

自定义异常规则示例：

```php
'exception' => [
    \Illuminate\Database\Eloquent\ModelNotFoundException::class => [
        'code' => 404,
        'message' => '数据未找到',
    ],
    \Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class => false, // 回退 Laravel 默认处理
],
```

自定义字段别名与显隐：

```php
'format' => [
    'config' => [
        'message' => ['alias' => 'msg', 'show' => true],
        'data.data' => ['alias' => 'list', 'show' => true],
        'error' => ['alias' => 'error', 'show' => (bool) env('APP_DEBUG', false)],
    ],
],
```

## 使用

扩展包内置了完整的单元测试用例，也可以直接查阅 [tests](https://github.com/Jiannei/laravel-response/tree/main/tests) 了解各种用法；或参考模板项目 [laravel-api-starter](https://github.com/Jiannei/laravel-api-starter)。

> 以下响应示例均在开发环境（`APP_DEBUG=true`）下输出，因此包含 `error` 字段；生产环境默认不返回该字段。

### 成功响应

#### 示例代码

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

// 全部数据
public function index()
{
    $users = User::all();

    return Response::success(new UserCollection($users));
}

// 普通分页
public function paginate()
{
    $users = User::paginate(5);

    return Response::success(new UserCollection($users));
}

// 简单分页
public function simplePaginate()
{
    $users = User::simplePaginate(5);

    return Response::success(new UserCollection($users));
}

// 单条数据
public function item()
{
    $user = User::first();

    return Response::success(new UserResource($user));
}

// 普通数组 + 自定义业务码
public function array()
{
    return Response::success([
        'name' => 'Jiannei',
        'email' => 'longjian.huang@foxmail.com',
    ], '', ResponseEnum::SERVICE_REGISTER_SUCCESS);
}
```

#### 返回全部数据

```json
{
    "status": "success",
    "code": 200,
    "message": "操作成功",
    "data": {
        "data": [
            {
                "nickname": "Joaquin Ondricka",
                "email": "lowe.chaim@example.org"
            },
            {
                "nickname": "Jermain D'Amore",
                "email": "reanna.marks@example.com"
            }
        ]
    },
    "error": {}
}
```

#### 返回分页数据

普通分页在 `meta.pagination` 中包含 `total` 与 `total_pages`；简单分页只有 `count`、`per_page`、`current_page` 与 `links`。

```json
{
    "status": "success",
    "code": 200,
    "message": "操作成功",
    "data": {
        "data": [
            {
                "nickname": "Joaquin Ondricka",
                "email": "lowe.chaim@example.org"
            },
            {
                "nickname": "Jermain D'Amore",
                "email": "reanna.marks@example.com"
            }
        ],
        "meta": {
            "pagination": {
                "count": 2,
                "per_page": 5,
                "current_page": 1,
                "total": 12,
                "total_pages": 3,
                "links": {
                    "previous": null,
                    "next": "http://laravel-api.test/api/users/paginate?page=2"
                }
            }
        }
    },
    "error": {}
}
```

<details>
<summary>查看简单分页（simplePaginate）返回示例</summary>

```json
{
    "status": "success",
    "code": 200,
    "message": "操作成功",
    "data": {
        "data": [
            {
                "nickname": "Joaquin Ondricka",
                "email": "lowe.chaim@example.org"
            },
            {
                "nickname": "Jermain D'Amore",
                "email": "reanna.marks@example.com"
            }
        ],
        "meta": {
            "pagination": {
                "count": 2,
                "per_page": 5,
                "current_page": 1,
                "links": {
                    "previous": null,
                    "next": "http://laravel-api.test/api/users/simple-paginate?page=2"
                }
            }
        }
    },
    "error": {}
}
```

</details>

> 分页与列表内层的 `data` 字段支持自定义名称，例如 `rows`、`list`：将 `format.config.data.data.alias` 设为 `list`，即可得到 `res.data.list`。

#### 返回单条数据

```json
{
    "status": "success",
    "code": 200,
    "message": "操作成功",
    "data": {
        "nickname": "Joaquin Ondricka",
        "email": "lowe.chaim@example.org"
    },
    "error": {}
}
```

### 快捷方法

**成功类**

| 方法 | HTTP 状态码 | 说明 |
| --- | --- | --- |
| `Response::success($data, $message, $code)` | 200 | 通用成功响应 |
| `Response::ok($message, $code)` | 200 | 无需返回 `data`，只返回 `message` |
| `Response::localize($code)` | 200 | 无需指定 `data` 与 `message`，根据响应码从语言包读取描述 |
| `Response::created($data, $message, $location)` | 201 | 创建成功，可选返回 `Location` 响应头 |
| `Response::accepted($data, $message, $location)` | 202 | 已接受请求，可选返回 `Location` 响应头 |
| `Response::noContent()` | 204 | 返回空响应体 |

**失败类**

| 方法 | HTTP 状态码 | 说明 |
| --- | --- | --- |
| `Response::fail($message, $code, $errors)` | 500 | 通用失败响应，可自定义 `message`、业务码与错误详情 |
| `Response::errorBadRequest($message)` | 400 | 错误请求 |
| `Response::errorUnauthorized($message)` | 401 | 未授权 |
| `Response::errorForbidden($message)` | 403 | 禁止访问 |
| `Response::errorNotFound($message)` | 404 | 资源不存在 |
| `Response::errorMethodNotAllowed($message)` | 405 | 请求方法不允许 |
| `Response::errorInternal($message)` | 500 | 服务器内部错误 |

### 失败响应

#### 不指定 message

```php
public function fail()
{
    return Response::fail();
}
```

未配置多语言响应描述时：

```json
{
    "status": "fail",
    "code": 500,
    "message": "Http internal server error",
    "data": {},
    "error": {}
}
```

配置多语言描述后：

```json
{
    "status": "fail",
    "code": 500,
    "message": "操作失败",
    "data": {},
    "error": {}
}
```

#### 指定 message

```php
public function fail()
{
    return Response::fail('error');
}
```

```json
{
    "status": "fail",
    "code": 500,
    "message": "error",
    "data": {},
    "error": {}
}
```

#### 指定 code

```php
public function fail()
{
    return Response::fail('', ResponseEnum::SERVICE_LOGIN_ERROR);
}
```

```json
{
    "status": "fail",
    "code": 500102,
    "message": "登录失败",
    "data": {},
    "error": {}
}
```

### 异常响应

#### 表单验证异常

```json
{
    "status": "error",
    "code": 422,
    "message": "验证失败",
    "data": {},
    "error": {
        "email": [
            "The email field is required."
        ]
    }
}
```

#### Controller 以外抛出异常

可以使用 `abort` 辅助函数抛出 `HttpException`：

```php
abort(500102, '登录失败');
```

```json
{
    "status": "fail",
    "code": 500102,
    "message": "登录失败",
    "data": {},
    "error": {}
}
```

#### 其他异常

开启 debug（`APP_DEBUG=true`）：

```json
{
    "status": "error",
    "code": 404,
    "message": "Http not found",
    "data": {},
    "error": {
        "message": "",
        "exception": "Symfony\\Component\\HttpKernel\\Exception\\NotFoundHttpException",
        "file": "/home/vagrant/code/laravel-api-starter/vendor/laravel/framework/src/Illuminate/Routing/AbstractRouteCollection.php",
        "line": 43,
        "trace": [
            {
                "file": "/home/vagrant/code/laravel-api-starter/vendor/laravel/framework/src/Illuminate/Routing/RouteCollection.php",
                "line": 162,
                "function": "handleMatchedRoute",
                "class": "Illuminate\\Routing\\AbstractRouteCollection",
                "type": "->"
            }
        ]
    }
}
```

关闭 debug（`APP_DEBUG=false`，默认不返回 `error` 字段）：

```json
{
    "status": "error",
    "code": 404,
    "message": "Http not found",
    "data": {}
}
```

### 自定义业务码

```php
<?php

namespace App\Enums;

use Jiannei\Enum\Laravel\Support\Traits\EnumEnhance;

enum ResponseEnum: int
{
    use EnumEnhance;

    // 成功码：以 1xx、2xx、3xx 开头，后拼接 3 位
    // 例如 200 + 001 => 200001，可表示 001 ~ 999 种成功场景
    // 也可按业务划分：001 ~ 099 系统状态，100 ~ 199 授权业务，200 ~ 299 用户业务...
    case SERVICE_REGISTER_SUCCESS = 200101;
    case SERVICE_LOGIN_SUCCESS = 200102;

    // 业务操作错误码
    case SERVICE_REGISTER_ERROR = 500101;
    case SERVICE_LOGIN_ERROR = 500102;

    // 客户端错误码：400 ~ 499 开头，后拼接 3 位
    case CLIENT_PARAMETER_ERROR = 400001;
    case CLIENT_CREATED_ERROR = 400002;
    case CLIENT_DELETED_ERROR = 400003;

    // 服务端错误码：500 ~ 599 开头，后拼接 3 位
    case SYSTEM_ERROR = 500001;
    case SYSTEM_UNAVAILABLE = 500002;
    case SYSTEM_CACHE_CONFIG_ERROR = 500003;
    case SYSTEM_CACHE_MISSED_ERROR = 500004;
    case SYSTEM_CONFIG_ERROR = 500005;
}
```

### 本地化业务码描述

```php
<?php

// lang/zh_CN/enums.php

use App\Enums\ResponseEnum;
use Jiannei\Enum\Laravel\Support\Enums\HttpStatusCode;

return [
    // 响应状态码
    ResponseEnum::class => [
        // 标准 HTTP 状态码
        HttpStatusCode::HTTP_OK->value => '操作成功',
        HttpStatusCode::HTTP_UNAUTHORIZED->value => '授权失败',

        // 业务操作成功
        ResponseEnum::SERVICE_REGISTER_SUCCESS->value => '注册成功',
        ResponseEnum::SERVICE_LOGIN_SUCCESS->value => '登录成功',

        // 业务操作失败
        ResponseEnum::SERVICE_REGISTER_ERROR->value => '注册失败',
        ResponseEnum::SERVICE_LOGIN_ERROR->value => '登录失败',

        // 客户端错误
        ResponseEnum::CLIENT_PARAMETER_ERROR->value => '参数错误',
        ResponseEnum::CLIENT_CREATED_ERROR->value => '数据已存在',
        ResponseEnum::CLIENT_DELETED_ERROR->value => '数据不存在',

        // 服务端错误
        ResponseEnum::SYSTEM_ERROR->value => '服务器错误',
        ResponseEnum::SYSTEM_UNAVAILABLE->value => '服务器正在维护，暂不可用',
        ResponseEnum::SYSTEM_CACHE_CONFIG_ERROR->value => '缓存配置错误',
        ResponseEnum::SYSTEM_CACHE_MISSED_ERROR->value => '缓存未命中',
        ResponseEnum::SYSTEM_CONFIG_ERROR->value => '系统配置错误',
    ],
];
```

## 相关链接

- [laravel-api-starter 模板项目](https://github.com/Jiannei/laravel-api-starter)
- [jiannei/laravel-enum](https://github.com/Jiannei/laravel-enum)

### 社区讨论文章

- [是时候使用 Lumen 8 + API Resource 开发项目了！](https://learnku.com/articles/45311)
- [教你更优雅地写 API 之「路由设计」](https://learnku.com/articles/45526)
- [教你更优雅地写 API 之「规范响应数据」](https://learnku.com/articles/52784)
- [教你更优雅地写 API 之「枚举使用」](https://learnku.com/articles/53015)
- [教你更优雅地写 API 之「记录日志」](https://learnku.com/articles/53669)
- [教你更优雅地写 API 之「灵活地任务调度」](https://learnku.com/articles/58403)

## 赞助与鸣谢

非常感谢 JetBrains 为我提供的 IDE 开源许可，让我完成此项目和其他开源项目上的开发工作。

[![](https://resources.jetbrains.com/storage/products/company/brand/logos/jb_beam.svg)](https://www.jetbrains.com/?from=https://github.com/jiannei)

### Contributors ✨

Thanks goes to these wonderful people ([emoji key](https://allcontributors.org/docs/en/emoji-key)):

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

This project follows the [all-contributors](https://github.com/all-contributors/all-contributors) specification. Contributions of any kind welcome!

### Stargazers over time

[![Stargazers over time](https://starchart.cc/jiannei/laravel-response.svg)](https://starchart.cc/jiannei/laravel-response)

## 协议

MIT 许可证（MIT）。有关更多信息，请参见[协议文件](LICENSE)。
