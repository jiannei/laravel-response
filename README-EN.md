<h1 align="center">laravel-response</h1>

<p align="center">Provide a standardized and unified response data format for Laravel API projects.</p>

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

> **🎉 Now supports Laravel 13!** Supports Laravel 5.5 ~ 13.x and PHP 7.0 ~ 8.5 (see the version notes below for current branch requirements).

## Introduction

`laravel-response` unifies the response data format for "success", "failure" and "exception" cases in Laravel API development.

It is a lightweight wrapper around Laravel's native `\Illuminate\Http\JsonResponse`, with no extra mental overhead: return easy-to-understand HTTP status codes, and optionally define descriptive business codes via a `ResponseEnum`.

## Table of Contents

- [Quick Start](#quick-start)
- [Features](#features)
- [Response Format](#response-format)
- [Installation & Versions](#installation--versions)
- [Configuration](#configuration)
- [Usage](#usage)
  - [Successful Response](#successful-response)
  - [Shortcuts](#shortcuts)
  - [Failure Response](#failure-response)
  - [Exception Response](#exception-response)
  - [Custom Business Codes](#custom-business-codes)
  - [Localized Code Descriptions](#localized-code-descriptions)
- [Related Links](#related-links)
- [Sponsorship & Credits](#sponsorship--credits)
- [License](#license)

## Quick Start

**Requirements**: PHP `^8.2`, Laravel `^12.74` or `^13.44.1` (see [Installation & Versions](#installation--versions) for older versions).

```shell
# 1. Install the package (use ^7.0 for Laravel 13, ^6.0 for Laravel 12)
composer require jiannei/laravel-response "^7.0" -vvv

# 2. Publish the config file (optional, needed only for customization)
php artisan vendor:publish --provider="Jiannei\Response\Laravel\Providers\LaravelServiceProvider"
```

To define custom business codes and localized descriptions, also install `jiannei/laravel-enum`:

```shell
composer require jiannei/laravel-enum "^4.0" -vvv
```

Laravel 11+ ships with improved exception handling, so you can skip the exception handler setup; Laravel 5.5 ~ 10 must use `ExceptionTrait` in `app/Exceptions/Handler.php` (see [Configuration](#configuration)).

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

## Features

- **Unified response format**: always includes `code`, `status`, `message` and `data`, plus an `error` field that defaults to being returned only in development (`APP_DEBUG=true`) (format inspired by [RESTful service best practices](https://www.cnblogs.com/jaxu/p/7908111.html#a_8_2)).
- **Full JsonResponse compatibility**: chain any public method of `JsonResponse`, e.g. `Response::success()->header('X-foo', 'bar')`.
- **Sensible HTTP status codes**: uses strict RESTful mode by default, and can be configured to return 200 for all failed responses (common in many projects).
- **Supports many data types**: formats Laravel's `Api Resource`, `Api Resource Collection`, `Paginator`, `LengthAwarePaginator`, `Eloquent\Model`, `Eloquent\Collection`, as well as plain `array` and `string` values.
- **Complete exception handling**: returns exception and validation details according to the debug flag, and lets you override the status code or message of specific exceptions (e.g. change `No query results for model` to `Data not found`).
- **Flexible field configuration**: control field visibility and aliases, e.g. rename `message` to `msg`, or rename the inner pagination `data` to `list` (`res.data.data` → `res.data.list`).
- **Consistent with `league/fractal`**: formatted pagination output matches `league/fractal` transformers (used by DingoApi), making migration smooth.
- **Business codes & localization (optional)**: includes standard HTTP status codes, supports extending `ResponseEnum` for business codes, and provides localized descriptions (requires `jiannei/laravel-enum`).

## Response Format

| Field | Type | Description |
| --- | --- | --- |
| `status` | string | Response status: `success`, `fail` or `error` |
| `code` | int | Response code: standard HTTP status code or custom business code |
| `message` | string | Response description, supports localization |
| `data` | mixed | Response payload; `{}` when there is no data |
| `error` | mixed | Error details; by default returned only when `APP_DEBUG=true` |

## Installation & Versions

Custom business operation codes depend on [jiannei/laravel-enum](https://github.com/Jiannei/laravel-enum); install it first if needed.

> **The current development branch requires Laravel ≥ 12.74 or ≥ 13.44.1** (Laravel 11 is EOL; use a historical release instead).

| Laravel Version | response Version | enum Version | PHP Version |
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
<summary>Show install commands by Laravel version</summary>

```shell
# Laravel 5.5
composer require jiannei/laravel-response "~1.8" -vvv
composer require jiannei/laravel-enum "~1.4" -vvv # optional

# Laravel 6.x
composer require jiannei/laravel-response "^2.0" -vvv
composer require jiannei/laravel-enum "~1.4" -vvv # optional

# Laravel 7.x
composer require jiannei/laravel-response "^3.0" -vvv
composer require jiannei/laravel-enum "^2.0" -vvv # optional

# Laravel 8.x
composer require jiannei/laravel-response "^4.0" -vvv
composer require jiannei/laravel-enum "^3.0" -vvv # optional

# Laravel 9.x - 10.x
composer require jiannei/laravel-response "^5.0" -vvv
composer require jiannei/laravel-enum "^3.0" -vvv # optional

# Laravel 11.x - 12.x
composer require jiannei/laravel-response "^6.0" -vvv
composer require jiannei/laravel-enum "^4.0" -vvv # optional

# Laravel 13.x
composer require jiannei/laravel-response "^7.0" -vvv
composer require jiannei/laravel-enum "^4.0" -vvv # optional
```

</details>

> **Version Notes**
> - Laravel 11+ ships with better exception handling, so manual exception handler configuration can be skipped.
> - Lumen is no longer maintained; this package no longer provides a Lumen adapter.
> - Using the latest version is recommended for better performance and security.

## Configuration

### Publish the Config File

```shell
php artisan vendor:publish --provider="Jiannei\Response\Laravel\Providers\LaravelServiceProvider"
```

### Format Exception Responses (skip on Laravel 11+)

With `ExceptionTrait` applied, exceptions from API requests are formatted into the unified response. Requests must include `Accept: application/json` (`/json` or `+json`), or be AJAX requests with `X-Requested-With: XMLHttpRequest`.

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

### Configuration Reference

| Key | Default | Description |
| --- | --- | --- |
| `error_code` | `false` | Override the HTTP status code for failed responses: `false` keeps real status codes (404/401/500, etc.), `200` returns 200 for all failures, `500` returns 500 for all failures |
| `encoding_options` | `JSON_UNESCAPED_UNICODE \| JSON_UNESCAPED_SLASHES` | Global JSON encoding options; can be overridden per exception rule via `options` |
| `locale` | `'enums'` | Localization namespace, corresponding to `lang/{locale}/enums.php` |
| `exception` | see below | Per exception FQCN rules supporting `code` / `message` / `error` / `header` / `options`; set to `false` to fall back to Laravel's default handling |
| `format.class` | `Format::class` | Custom formatter class; must extend `Jiannei\Response\Laravel\Support\Format`, and its constructor receives the config array |
| `format.config.{key}.alias` | field name | Field alias, e.g. rename `message` to `msg` or `data.data` to `list` |
| `format.config.{key}.show` | `true` | Whether to output the field; `error.show` defaults to `APP_DEBUG` (returned in development, omitted in production) |

> For projects with a previously published config, set `format.config.error.show` to `(bool) env('APP_DEBUG', false)` manually if you want the `error` field to follow `APP_DEBUG` automatically.

Default `exception` rules:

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

Custom exception rule example:

```php
'exception' => [
    \Illuminate\Database\Eloquent\ModelNotFoundException::class => [
        'code' => 404,
        'message' => 'Data not found',
    ],
    \Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class => false, // fall back to Laravel's default handling
],
```

Custom field aliases and visibility:

```php
'format' => [
    'config' => [
        'message' => ['alias' => 'msg', 'show' => true],
        'data.data' => ['alias' => 'list', 'show' => true],
        'error' => ['alias' => 'error', 'show' => (bool) env('APP_DEBUG', false)],
    ],
],
```

## Usage

The package ships with comprehensive unit tests; see [tests](https://github.com/Jiannei/laravel-response/tree/main/tests) for more usage examples, or check the template project [laravel-api-starter](https://github.com/Jiannei/laravel-api-starter).

> The response examples below are generated with `APP_DEBUG=true`, so they include the `error` field; production environments omit it by default.

### Successful Response

#### Example Code

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

// All rows
public function index()
{
    $users = User::all();

    return Response::success(new UserCollection($users));
}

// Paginator
public function paginate()
{
    $users = User::paginate(5);

    return Response::success(new UserCollection($users));
}

// Simple paginator
public function simplePaginate()
{
    $users = User::simplePaginate(5);

    return Response::success(new UserCollection($users));
}

// Single item
public function item()
{
    $user = User::first();

    return Response::success(new UserResource($user));
}

// Plain array + custom business code
public function array()
{
    return Response::success([
        'name' => 'Jiannei',
        'email' => 'longjian.huang@foxmail.com',
    ], '', ResponseEnum::SERVICE_REGISTER_SUCCESS);
}
```

#### Return All Rows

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

#### Return Paginated Data

A regular paginator includes `total` and `total_pages` in `meta.pagination`; a simple paginator only includes `count`, `per_page`, `current_page` and `links`.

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
<summary>Show simplePaginate response example</summary>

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

> The inner `data` field of paginated and list responses supports custom names such as `rows` or `list`: set `format.config.data.data.alias` to `list` to get `res.data.list`.

#### Return a Single Item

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

### Shortcuts

**Success shortcuts**

| Method | HTTP Status | Description |
| --- | --- | --- |
| `Response::success($data, $message, $code)` | 200 | Generic success response |
| `Response::ok($message, $code)` | 200 | Returns `message` only, without `data` |
| `Response::localize($code)` | 200 | Reads the description from language files based on the code |
| `Response::created($data, $message, $location)` | 201 | Resource created, with optional `Location` header |
| `Response::accepted($data, $message, $location)` | 202 | Request accepted, with optional `Location` header |
| `Response::noContent()` | 204 | Returns an empty response body |

**Failure shortcuts**

| Method | HTTP Status | Description |
| --- | --- | --- |
| `Response::fail($message, $code, $errors)` | 500 | Generic failure response with custom `message`, code and error details |
| `Response::errorBadRequest($message)` | 400 | Bad request |
| `Response::errorUnauthorized($message)` | 401 | Unauthorized |
| `Response::errorForbidden($message)` | 403 | Forbidden |
| `Response::errorNotFound($message)` | 404 | Not found |
| `Response::errorMethodNotAllowed($message)` | 405 | Method not allowed |
| `Response::errorInternal($message)` | 500 | Internal server error |

### Failure Response

#### Without a Message

```php
public function fail()
{
    return Response::fail();
}
```

When localization is not configured:

```json
{
    "status": "fail",
    "code": 500,
    "message": "Http internal server error",
    "data": {},
    "error": {}
}
```

When localization is configured:

```json
{
    "status": "fail",
    "code": 500,
    "message": "操作失败",
    "data": {},
    "error": {}
}
```

#### With a Message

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

#### With a Code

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

### Exception Response

#### Validation Exception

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

#### Exception Thrown Outside a Controller

Use the `abort` helper to throw an `HttpException`:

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

#### Other Exceptions

With debug enabled (`APP_DEBUG=true`):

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

With debug disabled (`APP_DEBUG=false`, the `error` field is omitted by default):

```json
{
    "status": "error",
    "code": 404,
    "message": "Http not found",
    "data": {}
}
```

### Custom Business Codes

```php
<?php

namespace App\Enums;

use Jiannei\Enum\Laravel\Support\Traits\EnumEnhance;

enum ResponseEnum: int
{
    use EnumEnhance;

    // Success codes: start with 1xx, 2xx or 3xx followed by 3 digits
    // e.g. 200 + 001 => 200001, giving 001 ~ 999 success scenarios
    // You may group by business: 001 ~ 099 system, 100 ~ 199 auth, 200 ~ 299 user...
    case SERVICE_REGISTER_SUCCESS = 200101;
    case SERVICE_LOGIN_SUCCESS = 200102;

    // Business operation error codes
    case SERVICE_REGISTER_ERROR = 500101;
    case SERVICE_LOGIN_ERROR = 500102;

    // Client error codes: start with 400 ~ 499 followed by 3 digits
    case CLIENT_PARAMETER_ERROR = 400001;
    case CLIENT_CREATED_ERROR = 400002;
    case CLIENT_DELETED_ERROR = 400003;

    // Server error codes: start with 500 ~ 599 followed by 3 digits
    case SYSTEM_ERROR = 500001;
    case SYSTEM_UNAVAILABLE = 500002;
    case SYSTEM_CACHE_CONFIG_ERROR = 500003;
    case SYSTEM_CACHE_MISSED_ERROR = 500004;
    case SYSTEM_CONFIG_ERROR = 500005;
}
```

### Localized Code Descriptions

```php
<?php

// lang/zh_CN/enums.php

use App\Enums\ResponseEnum;
use Jiannei\Enum\Laravel\Support\Enums\HttpStatusCode;

return [
    // Response status codes
    ResponseEnum::class => [
        // Standard HTTP status codes
        HttpStatusCode::HTTP_OK->value => '操作成功',
        HttpStatusCode::HTTP_UNAUTHORIZED->value => '授权失败',

        // Business success
        ResponseEnum::SERVICE_REGISTER_SUCCESS->value => '注册成功',
        ResponseEnum::SERVICE_LOGIN_SUCCESS->value => '登录成功',

        // Business failure
        ResponseEnum::SERVICE_REGISTER_ERROR->value => '注册失败',
        ResponseEnum::SERVICE_LOGIN_ERROR->value => '登录失败',

        // Client errors
        ResponseEnum::CLIENT_PARAMETER_ERROR->value => '参数错误',
        ResponseEnum::CLIENT_CREATED_ERROR->value => '数据已存在',
        ResponseEnum::CLIENT_DELETED_ERROR->value => '数据不存在',

        // Server errors
        ResponseEnum::SYSTEM_ERROR->value => '服务器错误',
        ResponseEnum::SYSTEM_UNAVAILABLE->value => '服务器正在维护，暂不可用',
        ResponseEnum::SYSTEM_CACHE_CONFIG_ERROR->value => '缓存配置错误',
        ResponseEnum::SYSTEM_CACHE_MISSED_ERROR->value => '缓存未命中',
        ResponseEnum::SYSTEM_CONFIG_ERROR->value => '系统配置错误',
    ],
];
```

## Related Links

- [laravel-api-starter template project](https://github.com/Jiannei/laravel-api-starter)
- [jiannei/laravel-enum](https://github.com/Jiannei/laravel-enum)

### Community Articles

- [是时候使用 Lumen 8 + API Resource 开发项目了！](https://learnku.com/articles/45311)
- [教你更优雅地写 API 之「路由设计」](https://learnku.com/articles/45526)
- [教你更优雅地写 API 之「规范响应数据」](https://learnku.com/articles/52784)
- [教你更优雅地写 API 之「枚举使用」](https://learnku.com/articles/53015)
- [教你更优雅地写 API 之「记录日志」](https://learnku.com/articles/53669)
- [教你更优雅地写 API 之「灵活地任务调度」](https://learnku.com/articles/58403)

## Sponsorship & Credits

Many thanks to JetBrains for kindly providing an open-source license for me to work on this and other open-source projects.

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

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.
