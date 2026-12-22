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

## Overview

`laravel-response` uses the same JSON structure for [successful responses](#successful-responses), [failures](#failure-responses) and [exceptions](#exception-responses). By default, each response includes `status`, `code`, `message`, `data` and `error`.

- `status` is `success` for 2xx, `error` for 4xx and `fail` for 5xx.
- `code` is the [business code enum](#custom-business-codes) value or, if omitted, the default or explicitly selected HTTP status. The enum never changes the HTTP status.
- `message` supports [translations](#localized-messages).
- The `Response` facade returns a `Jiannei\Response\Laravel\Http\JsonResponse`, which extends `Illuminate\Http\JsonResponse` and supports chaining methods such as `header()`.

## Installation

v7 requires PHP `^8.3` and Laravel `^13.46`.

```shell
composer require jiannei/laravel-response "^7.0"
```

<details>
<summary>Install commands for other Laravel versions</summary>

| Laravel | Install command |
| --- | --- |
| 11.x / 12.x | `composer require jiannei/laravel-response "^6.0"` |
| 9.x / 10.x | `composer require jiannei/laravel-response "^5.0"` |
| 8.x | `composer require jiannei/laravel-response "^4.0"` |
| 7.x | `composer require jiannei/laravel-response "^3.0"` |
| 6.x | `composer require jiannei/laravel-response "^2.0"` |
| 5.5.x | `composer require jiannei/laravel-response "~1.8"` |

</details>

## Usage

No configuration is required after installation. These examples use the defaults. See [advanced configuration](#advanced-configuration) and the [tests](tests) for more examples.

### Successful Responses

Import the `Response` facade in your controller. `success()` takes `data`, `message`, `code` and `httpStatus` (2xx only, defaults to 200), in that order:

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

This returns HTTP 200:

```json
{
    "status": "success",
    "code": 200,
    "message": "OK",
    "data": {"name": "Jiannei"},
    "error": {}
}
```

`success()` also accepts models, collections, resources and paginators. For example, to return a paginated list of users:

```php
use App\Http\Resources\UserResource;
use App\Models\User;
use Jiannei\Response\Laravel\Support\Facades\Response;

$users = User::paginate(15)->withQueryString();

return Response::success(UserResource::collection($users));
```

Read the list at `data.data` and pagination details at `data.meta.pagination`. For a single record, pass `new UserResource($user)` and read the result at `data`.

JSON:API has its own document structure. Return Laravel's `JsonApiResource` or its collection directly from the controller instead of wrapping it in `Response`.

`ok()` accepts an optional `message` and `code`. `created()` and `accepted()` take `data`, `message`, `location` and `code`, in that order. Use `location` to set the `Location` header.

```php
Response::ok('Saved');                          // 200
Response::created($user, location: '/users/1'); // 201
Response::accepted();                           // 202
Response::noContent();                          // 204, empty body
```

### Failure Responses

`fail()` takes `message`, `code`, `errors` (an array, object or `null`) and `httpStatus` (4xx or 5xx only), in that order. The HTTP status defaults to 500 even when you pass a [business code enum](#custom-business-codes).

```php
use App\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::fail('User not found', ResponseEnum::MODEL_NOT_FOUND, httpStatus: 404);
```

This explicitly sets HTTP 404. The JSON `code` is the enum value `-1`:

```json
{
    "status": "error",
    "code": -1,
    "message": "User not found",
    "data": {},
    "error": {}
}
```

Error shortcuts accept an optional `message` and `code`. `errorUnprocessableEntity()` also accepts `errors` as its third argument.

```php
Response::errorBadRequest();           // 400
Response::errorUnauthorized();         // 401
Response::errorForbidden();            // 403
Response::errorNotFound();             // 404
Response::errorMethodNotAllowed();     // 405
Response::errorConflict();             // 409
Response::errorUnprocessableEntity();  // 422
Response::errorTooManyRequests();      // 429
Response::errorInternal();             // 500
Response::errorServiceUnavailable();   // 503
```

### Exception Responses

By default, the package formats Laravel exceptions for requests with `Accept: application/json`. For example, a failed form validation returns HTTP 422 with the first error in `message` and all errors grouped by field in `error`:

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

To stop execution and return a business error, pass the response to Laravel's `abort()`:

```php
abort(Response::errorUnprocessableEntity('Invalid email.', ResponseEnum::VALIDATION_FAILED, [
    'email' => ['Invalid email.'],
]));
```

> With debugging off, the built-in handler hides the original message and details if the status is 5xx before or after mapping, or 404 for an HTTP exception. Clients still receive validation messages and explicit `errors` by default, so keep sensitive data out of both.

## Advanced Configuration

### Custom Business Codes

`code` accepts only an `int`-backed enum case, not a raw integer. The enum value can be any integer, including `0` and negative numbers:

```php
<?php
// app/Enums/ResponseEnum.php
namespace App\Enums;

enum ResponseEnum: int
{
    case SAVED = 0;
    case MODEL_NOT_FOUND = -1;
    case CONFLICT = -2;
    case VALIDATION_FAILED = -3;
}
```

```php
use App\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Support\Facades\Response;

Response::ok(code: ResponseEnum::SAVED);                      // HTTP 200, code 0
Response::fail(code: ResponseEnum::MODEL_NOT_FOUND);          // HTTP 500, code -1
Response::errorNotFound(code: ResponseEnum::MODEL_NOT_FOUND); // HTTP 404, code -1
```

### Localized Messages

Define translations for business codes and HTTP statuses in Laravel's `lang/{locale}/enums.php`. For example:

```php
<?php
// lang/zh_CN/enums.php
use App\Enums\ResponseEnum;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

return [
    ResponseEnum::class => [
        ResponseEnum::MODEL_NOT_FOUND->name => '数据未找到',
        ResponseEnum::VALIDATION_FAILED->name => '验证失败',
    ],
    HttpResponse::class => [
        HttpResponse::HTTP_NOT_FOUND => '未找到资源',
    ],
];
```

With the locale set to `zh_CN`, `Response::errorNotFound(code: ResponseEnum::MODEL_NOT_FOUND)` uses “数据未找到” and `Response::errorNotFound()` uses “未找到资源”.

An explicit non-empty message takes precedence. Otherwise, the package tries the enum translation (`enums.{class}.{case}` using the fully qualified class name and case name), then the HTTP status translation, then Symfony's HTTP status text.

### HTTP Status for Failures

To change the defaults, publish [config/response.php](config/response.php) and configure only the options you need:

```shell
php artisan vendor:publish --tag=response
```

`error_http_status` defaults to `false`, preserving the original HTTP status. If your client expects HTTP 200 even for failures, set:

```php
return ['error_http_status' => 200];
```

Now `Response::errorNotFound()` sends HTTP 200, but the JSON `status` remains `error` and `code` remains `404`. You can also set the option to the integer `500`. It changes only the final HTTP status of failures, not the JSON body or successful responses.

Responses from the `Response` facade and `Format::format()` have two read-only properties that are not part of the JSON body:

- `$response->originalStatus`: the HTTP status after exception mapping but before the `error_http_status` override. Use `$response->getStatusCode()` for the current HTTP status.
- `$response->businessCode`: the enum case supplied by the caller or exception mapping, or `null` if omitted. It is never inferred from the JSON `code` field.

### Exception Mapping

`exception_handler` defaults to `true`. The package formats only JSON exception responses. Web requests keep Laravel's default behavior, and application `render()` callbacks and prebuilt responses still work. Set it to `false` to keep your application's exception handler and skip validation of `exceptions`. The package still validates formatter settings and provides the `Response` facade.

`exceptions` maps exceptions only, not responses created directly with `Response`. For example:

```php
use App\Enums\ResponseEnum;

return [
    'exceptions' => [
        DomainException::class => ['http_status' => 409, 'code' => ResponseEnum::CONFLICT],
        422 => ['code' => ResponseEnum::VALIDATION_FAILED],
    ],
];
```

- Throwing `DomainException` changes the HTTP status from 500 to 409 and sets the business code to `-2`.
- A form validation failure keeps HTTP 422 and the field errors but changes the business code to `-3`.

Each rule must specify `http_status` (an integer from 400 to 599), `code` (an integer-backed enum case), or both. Omit the former to keep the original error status or the latter to use the target HTTP status as the business code. A matching rule replaces the original exception message with the enum or target HTTP status translation in `message`.

The handler checks the exact class of the exception Laravel prepares, then the original HTTP error status. It stops at the first match without checking the target status again.

HTTP 204, 205 and 304 skip mapping and return no body. A 304 response preserves cache headers such as `ETag`. If the original status falls outside 100–599, the handler skips all rules and formats the response as HTTP 500.

### Field Visibility and Aliases

`format` defaults to an empty array. All fields are visible under their original names. Use `show` to hide fields and `alias` to rename them. Visible names must be unique at each level. Configure nested fields for resource collections and paginators in `format.data.fields`.

```php
return [
    'format' => [
        'status' => ['show' => false],
        'message' => ['alias' => 'msg'],
        'data' => ['fields' => ['data' => ['alias' => 'items']]],
    ],
];
```

### Custom Formatter

To add a request ID or change pagination metadata, extend `Format` and bind your implementation in `AppServiceProvider::register()`. The facade and built-in exception handler share the formatter.

If you only need to change output fields, override `formatFields()` and let the parent handle response metadata. If you override `format()`, you must return a `Jiannei\Response\Laravel\Http\JsonResponse` or a subclass.

```php
$this->app->singleton(
    \Jiannei\Response\Laravel\Support\Format::class,
    \App\Support\CustomFormat::class,
);
```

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
