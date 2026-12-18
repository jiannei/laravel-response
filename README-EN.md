<h1 align="center">laravel-response</h1>

<p align="center">Provide a standardized and unified response data format for Laravel API projects.</p>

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

`laravel-response` gives controllers and exception handlers a common JSON response format. Use HTTP status codes directly or define business codes with PHP enums.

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

The development branch requires PHP `^8.3` and Laravel `^13.46`. For other versions, see [Installation and Versions](#installation-and-versions).

```shell
composer require jiannei/laravel-response
```

Import the package’s `Response` facade in your controller.

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

With the default settings, debugging off and no translations, the response is HTTP 200.

```json
{"status": "success", "code": 200, "message": "OK", "data": {"name": "Jiannei"}}
```

## Features

- Set headers directly on Laravel’s native `JsonResponse` with `header()`.
- Pass Eloquent models, collections, resources and paginators directly.
- Rename or hide fields, map exceptions to business codes and localize messages.

## Response Format

| Field | Meaning |
| --- | --- |
| `status` | `success` for success, `error` for 4xx and `fail` for 5xx |
| `code` | HTTP status code or full business code |
| `message` | Explicit message, then translation, then HTTP status text |
| `data` | Response data. Omitted or `null` values become `{}`. Empty arrays stay `[]` |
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

For Laravel 13.0–13.44.0, upgrade to 13.44.1 or a later 13.x release before installing version 7.x of the package.

## Configuration

The defaults work out of the box. To customize them, publish [config/response.php](config/response.php).

```shell
php artisan vendor:publish --tag=response
```

### Configuration Reference

| Option | Default | Purpose |
| --- | --- | --- |
| `error_code` | `false` | Set to `200` or `500` to override the HTTP status for failures |
| `locale` | `'response'` | Numeric translation key prefix. Enum cases use the `enums` group first |
| `exception_handler` | `true` | Set to `false` to keep your application’s exception handler |
| `exception` | `[]` | Map each exception to an enum case or to `false` for Laravel’s default handling |
| `format` | `['error' => (bool) env('APP_DEBUG', false)]` | Control field visibility and aliases |

### Field Visibility and Aliases

Use `true` to keep a field, `false` to hide it or a string to rename it. This hides `status`, renames `message` to `msg` and puts paginated records in `data.items`.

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

Use `UserResource` to select the fields each record exposes. To keep query parameters in pagination links, call `withQueryString()` on the paginator before creating the resource collection.

Set `format.list.data = 'items'` to place records from resource collections and paginators in `data.items`. The default location is `data.data`. With the alias, an empty resource collection has `items: []` and `meta: {}`. Passing an empty array directly still gives `data: []`.

| Method | Metadata location | Fields |
| --- | --- | --- |
| `paginate()` | `data.meta.pagination` | `count`, `per_page`, `current_page`, `total`, `total_pages`, `links` |
| `simplePaginate()` | `data.meta.pagination` | `count`, `per_page`, `current_page`, `links` |
| `cursorPaginate()` | `data.meta.cursor` | `current`, `prev`, `next`, `count` |

`count` is the number of records on the current page. When there is no previous or next page, `links` is `{}`.

#### Cursor Pagination

```php
$users = User::orderBy('id')->cursorPaginate(15);

return Response::success(UserResource::collection($users));
```

Pass `data.meta.cursor.next` as the `cursor` parameter on the next request.

#### JSON:API

Laravel handles `JsonApiResource` and its collections directly, preserving the JSON:API document format.

### Custom Formatters

Implement `ResponseFormatter` and bind it in `AppServiceProvider::register()`. The facade and exception handler share this implementation.

```php
$this->app->singleton(
    \Jiannei\Response\Laravel\Contracts\ResponseFormatter::class,
    \App\Support\CustomFormat::class,
);
```

### Configure Exception Messages with Enums

Map exceptions to [business codes](#custom-business-codes) in `config/response.php`. The handler looks up the message in the [language file](#localized-code-descriptions).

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

These examples use the facade from [Quick Start](#quick-start) and the default settings unless stated otherwise.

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
| Paginated records | `UserResource::collection($users)` | `data.data`, `data.meta.pagination` |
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

`Response::fail()` defaults to HTTP 500. Pass a message and a business code to customize the response. For `404001`, the first three digits set the HTTP status and the body keeps the full code.

```php
return Response::fail('User not found', 404001);
```

```json
{"status": "error", "code": 404001, "message": "User not found", "data": {}}
```

### Exception Response

Send `Accept: application/json` to request JSON error responses.

- **Validation failures** default to HTTP 422 with the first validation error in `message`.
- **Missing models** trigger HTTP 404 with business code `404001` when `User::findOrFail($id)` fails under the [mapping above](#configure-exception-messages-with-enums).
- **Outside a controller**, stop the request with a response object, for example `abort(Response::errorForbidden())`.

**5xx messages with debugging off**

The built-in JSON exception handler hides the original HTTP 5xx exception message. Even if you enable or rename `error`, the details contain only `{}`. For general exceptions, this protection applies if either the original or the mapped status is 5xx. Protocol headers such as `Retry-After` are preserved.

If you used `abort(503, '...')` for client-facing messages, use a `response.503` translation, an [enum mapping](#configure-exception-messages-with-enums) or `abort(Response::fail('Service unavailable', 503))`. Your application controls the content of explicit responses, custom render callbacks and exceptions delegated to Laravel.

### Versioned Validation Errors

`response.exception` mappings apply to every route. To return all field errors in `data.errors` only for V1, import these types at the top of `bootstrap/app.php` and put the callbacks inside the existing `withExceptions` closure. This example uses [ResponseEnum](#custom-business-codes) below and works with `format.error` disabled.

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

Matching both `/api` and its subpaths ensures JSON error responses even when the client omits `Accept` or requests HTML. Ordinary V1 validation failures return HTTP 422 with business code `4220001`. Each field in `data.errors` includes all of its messages. Check that these messages are suitable for clients.

Returning `null` lets normal handling continue for legacy routes, custom validation statuses and prebuilt responses. Similarly, an `AuthenticationException` callback can return `Response::fail(code: 4010001)` only for V1 and leave legacy routes on `401`.

### Custom Business Codes

Define business codes in a PHP enum to share them between controllers and the exception handler.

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

For enum cases, the default formatter looks up `enums.<fully qualified class name>.<case name>`. This shares the translations in `lang/zh_CN/enums.php` with the default `description()` in `jiannei/laravel-enum`. Native `BackedEnum` cases work without extra dependencies or registration.

```php
use App\Enums\ResponseEnum;

return [
    ResponseEnum::class => [
        'MODEL_NOT_FOUND' => '数据未找到',
        'VALIDATION_FAILED' => '验证失败',
    ],
];
```

With `zh_CN` active, both `Response::fail(code: ResponseEnum::MODEL_NOT_FOUND)` and the mapped model exception return “数据未找到”. If you always pass enum cases, this is the only translation you need.

Passing `404001` or the `->value` of an integer-backed enum looks up only the numeric key. By default, add translations keyed by the full business code in `lang/zh_CN/response.php`.

```php
return [
    404001 => '资源不存在',
];
```

An explicit non-empty message takes precedence. For an enum case, Laravel checks the current and fallback languages for the enum key before trying the numeric key. Missing translations fall back to the HTTP status text. The examples above both return HTTP 404 and the integer `404001` in `code`.

When upgrading from 7.2, review any enum translations that differ from numeric messages before exposing them to clients. Pass an integer to keep the numeric translation. The formatter reads translation keys directly and never calls a custom `description()` method.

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
