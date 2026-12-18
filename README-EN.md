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

Use the same JSON format for controller responses and exceptions.

## Table of Contents

- [Quick Start](#quick-start)
- [Features](#features)
- [Response Format](#response-format)
- [Installation and Versions](#installation-and-versions)
- [Configuration](#configuration)
  - [Field Visibility and Aliases](#field-visibility-and-aliases)
  - [Laravel Resources](#laravel-resources)
  - [Cursor Pagination](#cursor-pagination)
  - [Custom Formatters](#custom-formatters)
  - [Configure Exception Messages with Enums](#configure-exception-messages-with-enums)
- [Usage](#usage)
  - [Successful Response](#successful-response)
  - [Shortcuts](#shortcuts)
  - [Failure Response](#failure-response)
  - [Exception Response](#exception-response)
  - [Versioned Validation Errors](#versioned-validation-errors)
  - [Custom Business Codes](#custom-business-codes)
  - [Localized Code Descriptions](#localized-code-descriptions)
- [Related Links](#related-links)
- [Sponsorship & Credits](#sponsorship--credits)
- [License](#license)

## Quick Start

The development branch requires PHP `^8.3` and Laravel `^13.46`. See [other versions](#installation-and-versions).

```shell
composer require jiannei/laravel-response
```

Use the `Response` facade in your controller.

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

Default response (HTTP 200)

```json
{"status": "success", "code": 200, "message": "OK", "data": {"name": "Jiannei"}}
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
| `error` | Error details, shown by default only when `APP_DEBUG=true` |

## Installation and Versions

| Laravel | Install command |
| --- | --- |
| `^13.44.1` | `composer require jiannei/laravel-response "^7.0"` |
| `^12.74` | `composer require jiannei/laravel-response "^7.0"` |
| 11.x / 12.0.x–12.73.x | `composer require jiannei/laravel-response "^6.0"` |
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
| `error_code` | `false` | Force HTTP `200` or `500` for failures |
| `locale` | `'enums'` | [Translation group](#localized-code-descriptions) shared by business codes and HTTP statuses |
| `exception_handler` | `true` | Set to `false` to keep your exception handler |
| `exception` | `[]` | Map exceptions to enum cases or use `false` to delegate to Laravel |
| `format` | `['error' => (bool) env('APP_DEBUG', false)]` | Control field visibility and aliases |

### Field Visibility and Aliases

Use `true` to keep a field, `false` to hide it or a string to rename it.

```php
return [
    'format' => [
        'status' => false,
        'message' => 'msg',
        'list' => ['data' => 'items'],
    ],
];
```

### Laravel Resources

The alias above moves lists from `data.data` to `data.items`. Use `withQueryString()` to keep query parameters in pagination links.

| Method | Metadata location | Fields |
| --- | --- | --- |
| `paginate()` | `data.meta.pagination` | `count`, `per_page`, `current_page`, `total`, `total_pages`, `links` |
| `simplePaginate()` | `data.meta.pagination` | `count`, `per_page`, `current_page`, `links` |
| `cursorPaginate()` | `data.meta.cursor` | `current`, `prev`, `next`, `count` |

#### Cursor Pagination

```php
$users = User::orderBy('id')->cursorPaginate(15);

return Response::success(UserResource::collection($users));
```

Pass `data.meta.cursor.next` as `cursor` to fetch the next page.

#### JSON:API

Pass a `JsonApiResource` or a collection of these resources to keep the JSON:API format.

### Custom Formatters

Implement `ResponseFormatter` in `CustomFormat` and bind it in `AppServiceProvider::register()`.

```php
$this->app->singleton(
    \Jiannei\Response\Laravel\Contracts\ResponseFormatter::class,
    \App\Support\CustomFormat::class,
);
```

Default responses and shortcuts pass an `HttpStatus` case to the formatter. Use [`ResponseCode::resolve($code)`](src/Support/ResponseCode.php) to get the integer business code, HTTP status code and response status.

When extending [`Format`](src/Support/Format.php), you can override `protected function localizedMessage(int $code): ?string`. Both integers and built-in `HttpStatus` cases pass the full integer code to this method. Business enums use their own class and case names for translation, even when their values match HTTP statuses. Missing translations fall back directly to the HTTP status text.

### Configure Exception Messages with Enums

Map exceptions to [enum cases](#custom-business-codes) in `config/response.php` and define messages in the [language file](#localized-code-descriptions).

```php
use App\Enums\ResponseEnum;
use Illuminate\Database\Eloquent\ModelNotFoundException;

return [
    'exception' => [
        ModelNotFoundException::class => ResponseEnum::MODEL_NOT_FOUND,
    ],
];
```

## Usage

### Successful Response

```php
use App\Http\Resources\UserResource;
use App\Models\User;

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

### Failure Response

`Response::fail()` defaults to HTTP 500. The first three digits of a [business code](#custom-business-codes) set the HTTP status.

```php
use App\Enums\ResponseEnum;

return Response::fail('User not found', ResponseEnum::MODEL_NOT_FOUND);
```

```json
{"status": "error", "code": 404001, "message": "User not found", "data": {}}
```

### Exception Response

Send the `Accept: application/json` header.

- Validation failures return HTTP 422 with the first error in `message`.
- With the [exception mapping above](#configure-exception-messages-with-enums), a failed `User::findOrFail($id)` returns HTTP 404 and code `404001`.
- Outside a controller, use `abort(Response::errorForbidden())` to return HTTP 403.

With debugging off, the built-in JSON exception handler hides the original message and details if the status is 5xx before or after mapping. For HTTP exceptions, the same rule applies to 404 before or after mapping. The handler checks both statuses before applying `error_code` and keeps the full business code and public translation.

For these exceptions, the default formatter omits the details field when `format.error` is `false`. With `true` or an alias, it returns an empty object, such as `"error": {}` or `"details": {}`. Translate [`HttpStatus::HTTP_SERVICE_UNAVAILABLE`](#localized-code-descriptions) to customize the 503 message.

### Versioned Validation Errors

To include `data.errors` only for V1 validation failures (HTTP 422), add these imports at the top of `bootstrap/app.php` and register the callbacks in `withExceptions`.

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

return Response::fail(code: ResponseEnum::MODEL_NOT_FOUND);
```

### Localized Code Descriptions

Business codes and the built-in [`HttpStatus`](src/Enums/HttpStatus.php) enum share `lang/zh_CN/enums.php`. Group translations by enum class and use `->name` as the key. This matches the default format of `jiannei/laravel-enum`.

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

Pass the enum case directly. Shortcuts use the corresponding `HttpStatus` case. Unmapped HTTP exceptions select the case by status code.

| Call | `code` | `message` (`zh_CN`) |
| --- | --- | --- |
| `Response::fail(code: ResponseEnum::MODEL_NOT_FOUND)` | 404001 | 数据未找到 |
| `Response::errorNotFound()` | 404 | 未找到资源 |
| `Response::localize(HttpStatus::HTTP_SERVICE_UNAVAILABLE)` | 503 | 服务暂不可用 |

An explicit non-empty message takes precedence. If Laravel cannot find the enum translation in the current or fallback language, the response uses the HTTP status text.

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
