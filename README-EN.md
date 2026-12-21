<h1 align="center">laravel-response</h1>

<p align="center">Consistent JSON responses for Laravel APIs.</p>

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

## Introduction

Use the same JSON format for responses from controllers and exception handlers.

## Table of Contents

- [Quick Start](#quick-start)
- [Features](#features)
- [Response Format](#response-format)
- [Installation and Versions](#installation-and-versions)
- [Configuration](#configuration)
  - [Field Visibility and Aliases](#field-visibility-and-aliases)
  - [Custom Formatters](#custom-formatters)
  - [Configure Exception Messages with Enums](#configure-exception-messages-with-enums)
- [Usage](#usage)
  - [Successful Response](#successful-response)
  - [Shortcuts](#shortcuts)
  - [Failure Response](#failure-response)
  - [Exception Response](#exception-response)
  - [Validation Errors](#validation-errors)
  - [Custom Business Codes](#custom-business-codes)
  - [Localized Code Descriptions](#localized-code-descriptions)
- [Related Links](#related-links)
- [Sponsorship & Credits](#sponsorship--credits)
- [License](#license)

## Quick Start

v7 requires PHP `^8.3` and Laravel `^13.46`. For other Laravel versions, see [Installation and Versions](#installation-and-versions).

```shell
composer require jiannei/laravel-response "^7.0"
```

Use the `Response` facade in your controller.

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

Default response (HTTP 200)

```json
{"status": "success", "code": 200, "message": "OK", "data": {"name": "Jiannei"}, "error": {}}
```

## Features

- Set response headers with `header()`.
- Pass models, collections, resources or paginators directly.
- Customize fields, map exceptions and translate messages.

## Response Format

| Field | Meaning |
| --- | --- |
| `status` | `success` for success, `error` for 4xx and `fail` for 5xx |
| `code` | HTTP status code or full business code |
| `message` | Response message with optional [translations](#localized-code-descriptions) |
| `data` | `{}` for omitted or `null` data, `[]` for an empty array |
| `error` | Validation messages or explicit error data. Exception diagnostics require debug mode |

## Installation and Versions

| Laravel | Install command |
| --- | --- |
| `^13.46` | `composer require jiannei/laravel-response "^7.0"` |
| 11.x / 12.x | `composer require jiannei/laravel-response "^6.0"` |
| 9.x / 10.x | `composer require jiannei/laravel-response "^5.0"` |
| 8.x | `composer require jiannei/laravel-response "^4.0"` |
| 7.x | `composer require jiannei/laravel-response "^3.0"` |
| 6.x | `composer require jiannei/laravel-response "^2.0"` |
| 5.5.x | `composer require jiannei/laravel-response "~1.8"` |

## Configuration

To customize the defaults, publish [config/response.php](config/response.php).

```shell
php artisan vendor:publish --tag=response
```

### Configuration Reference

| Option | Default | Purpose |
| --- | --- | --- |
| `error_code` | `false` | Keep the HTTP status derived from the business code or set an integer (`200` or `500`) for all [failure responses](#failure-response) |
| `exception_handler` | `true` | Set to `false` to keep the application's exception handler while using the `Response` facade |
| `exceptions` | `[]` | Map an exact exception class or a 4xx/5xx status to a business error enum or an HTTP error status. Set an individual rule to `false` to delegate to Laravel |
| `format` | Original names, all visible | Configure the top-level fields `status`, `code`, `message`, `data` and `error` |
| `format.data.fields` | Original names, all visible | Configure the nested `data` and `meta` fields for resource collections and paginators |

### Field Visibility and Aliases

Set `alias` to rename a field and `show` to control its visibility. You can set either option independently. Hiding a field keeps its alias. Aliases must be non-empty, non-numeric and free of dots. Visible names must be unique at each level.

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

This example hides `status` and renames `message` to `msg` and the outer `data` field to `payload`. For resource collections and paginators, the list appears at `payload.items` with metadata hidden. The `fields` settings leave keys in ordinary application data untouched.

Use the original field names when updating the configuration at runtime. The following setting restores the metadata at `payload.info`.

```php
config(['response.format.data.fields.meta.show' => true]);
```

### Custom Formatters

Extend [`Format`](src/Support/Format.php) in `CustomFormat` and bind it in `AppServiceProvider::register()`. Regular JSON responses and JSON errors handled by the package share this formatter.

```php
$this->app->singleton(
    \Jiannei\Response\Laravel\Support\Format::class,
    \App\Support\CustomFormat::class,
);
```

Use [`Format::resolveCode($code)`](src/Support/Format.php) to get the integer business code, HTTP status code and response status.

Override `protected function localizedMessage(int $code): ?string` to customize messages for integer codes. It receives the full integer code. Business enums use their class and case names to [look up translations](#localized-code-descriptions).

### Configure Exception Messages with Enums

Map exceptions to [enum cases](#custom-business-codes) in `config/response.php` and define messages in the [language file](#localized-code-descriptions).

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

Rules match the exception Laravel prepares. Missing models and missing routes both match `NotFoundHttpException`. To distinguish domain failures, map your own exception classes to business codes.

The handler checks the exact exception class first, then the HTTP status. It skips parent classes and interfaces. Unmatched exceptions keep their original status unless it falls outside 100–599, in which case the handler returns 500. The 422 rule leaves custom 409 validation responses intact.

**A rule of `false` delegates rendering to Laravel.** This skips subsequent rules and the package's filtering of exception details. Even with debugging off, responses may include model names, record IDs or the original HTTP exception message.

## Usage

### Successful Response

```php
use App\Http\Resources\UserResource;
use App\Models\User;
use Jiannei\Response\Laravel\Support\Facades\Response;

$users = User::paginate(15)->withQueryString();

return Response::success(UserResource::collection($users));
```

| Scenario | Argument to `Response::success()` | Response fields |
| --- | --- | --- |
| All records | `UserResource::collection(User::all())` | `data.data` |
| Page | `UserResource::collection($users)` | `data.data`, `data.meta.pagination` |
| Single record | `new UserResource(User::findOrFail($id))` | `data` |

### Shortcuts

| Method | Default HTTP status |
| --- | --- |
| `Response::ok()` | 200 |
| `Response::localize($code)` | Derived from the business code |
| `Response::created($data)` | 201 |
| `Response::accepted($data)` | 202 |
| `Response::noContent()` | 204, empty body |
| `Response::errorBadRequest()` / `errorUnauthorized()` / `errorForbidden()` | 400 / 401 / 403 |
| `Response::errorNotFound()` / `errorMethodNotAllowed()` / `errorInternal()` | 404 / 405 / 500 |

Pass `location` to `created()` or `accepted()` to set the `Location` header. HTTP 204 and 205 responses have an empty body.

### Failure Response

`Response::fail()` defaults to HTTP 500. Pass an integer or a [business code enum](#custom-business-codes) whose first three digits are a 4xx or 5xx HTTP status. By default, `4220001` returns HTTP 422 and `5030001` returns HTTP 503.

```php
use App\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::fail('User not found', ResponseEnum::MODEL_NOT_FOUND);
```

```json
{"status": "error", "code": 404001, "message": "User not found", "data": {}, "error": {}}
```

Set `error_code` to `200` or `500` in `config/response.php` to change the HTTP status in this example from 404 to the selected value. The JSON body stays the same. With `200`, clients should check `status` or `code` in the body to determine whether the request succeeded.

This setting applies to failures produced by the default formatter, including `fail()`, error shortcuts and JSON exceptions handled by the package. Successful responses and exceptions delegated to Laravel keep their original HTTP status.

`Response::fail()` returns `{}` in `error` when you omit `errors` or pass `null` or an empty array. Objects keep their serialized shape. For example, an empty `MessageBag` or `Collection` produces `[]`.

### Exception Response

The package registers its [Handler](src/Http/Exceptions/Handler.php) by default. Send `Accept: application/json` or use `shouldRenderJsonWhen()` to specify which requests receive JSON. Laravel's `render()` and `respond()` callbacks and prebuilt responses still work.

To stop execution in an API endpoint, pass `Response::fail()` to Laravel's `abort()`. The prebuilt JSON response bypasses the package's exception mappings.

```php
use App\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Support\Facades\Response;

abort(Response::fail(code: ResponseEnum::MODEL_NOT_FOUND, errors: ['resource' => 'user']));
```

With debugging off, the built-in JSON exception handler hides the original message and details if the status is 5xx before or after mapping. For HTTP exceptions, the same rule applies to 404 before or after mapping. The handler checks these statuses before applying `error_code`. The response body keeps the full business code and its public translation.

Production responses include `error` by default. Only pass public data to `Response::fail(errors: ...)` because the client receives it directly. Translate [`HttpResponse::HTTP_SERVICE_UNAVAILABLE`](#localized-code-descriptions) to customize the 503 message.

### Validation Errors

By default, the top-level `error` object lists validation messages by field even with debugging disabled. Both `format.error.show` and `format.error.alias` apply to validation messages, explicit errors and exception details. Unmapped failures use the first validation message. A `422` mapping supplies the business code and its translation.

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

### Custom Business Codes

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

### Localized Code Descriptions

Business enums and Symfony HTTP status codes share Laravel's `lang/{locale}/enums.php`. Laravel uses `app.locale` and `app.fallback_locale`. Call `app()->setLocale('en')` to switch languages for a request.

In `lang/zh_CN/enums.php`, group business translations by enum class and use `->name` as the key. Group HTTP translations under `HttpResponse::class` and use Symfony’s integer constants as keys.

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

Shortcuts and unmapped HTTP exceptions share translations by status code when no message is supplied. Business enums use their own translation keys even when their values match HTTP statuses.

| Call | `code` | `message` (`zh_CN`) |
| --- | --- | --- |
| `Response::fail(code: ResponseEnum::MODEL_NOT_FOUND)` | 404001 | 数据未找到 |
| `Response::errorNotFound()` | 404 | 未找到资源 |
| `Response::localize(HttpResponse::HTTP_SERVICE_UNAVAILABLE)` | 503 | 服务暂不可用 |

An explicit non-empty message takes precedence. If neither the current nor the fallback locale has a translation, the formatter uses the HTTP status text. If Symfony has no text for that status, `message` is an empty string.

## Related Links

- [laravel-api-starter template project](https://github.com/Jiannei/laravel-api-starter)

### Community Articles

- [是时候使用 Lumen 8 + API Resource 开发项目了！](https://learnku.com/articles/45311)
- [教你更优雅地写 API 之「路由设计」](https://learnku.com/articles/45526)
- [教你更优雅地写 API 之「规范响应数据」](https://learnku.com/articles/52784)
- [教你更优雅地写 API 之「枚举使用」](https://learnku.com/articles/53015)
- [教你更优雅地写 API 之「记录日志」](https://learnku.com/articles/53669)
- [教你更优雅地写 API 之「灵活地任务调度」](https://learnku.com/articles/58403)

## Sponsorship & Credits

Thanks to JetBrains for providing an open-source license.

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

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.
