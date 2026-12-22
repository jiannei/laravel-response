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

## 概览

`laravel-response` 让[成功响应](#成功响应)、[失败响应](#失败响应)和[异常响应](#异常响应)使用相同的 JSON 结构，默认包含 `status`、`code`、`message`、`data` 和 `error`。

- `status`：2xx 为 `success`，4xx 为 `error`，5xx 为 `fail`。
- `code` 取[业务码枚举](#自定义业务码)的值，未传枚举时使用默认或显式指定的 HTTP 状态码。枚举不会改变 HTTP 状态码。
- `message` 支持[多语言消息](#本地化业务码描述)。
- `Response` 门面返回 `Jiannei\Response\Laravel\Http\JsonResponse`，它继承自 `Illuminate\Http\JsonResponse`，支持链式调用 `header()` 等方法。

## 安装

v7 需要 PHP `^8.3` 和 Laravel `^13.46`。

```shell
composer require jiannei/laravel-response "^7.0"
```

<details>
<summary>其他 Laravel 版本的安装命令</summary>

| Laravel | 安装命令 |
| --- | --- |
| 11.x / 12.x | `composer require jiannei/laravel-response "^6.0"` |
| 9.x / 10.x | `composer require jiannei/laravel-response "^5.0"` |
| 8.x | `composer require jiannei/laravel-response "^4.0"` |
| 7.x | `composer require jiannei/laravel-response "^3.0"` |
| 6.x | `composer require jiannei/laravel-response "^2.0"` |
| 5.5.x | `composer require jiannei/laravel-response "~1.8"` |

</details>

## 使用

安装后即可使用，无需发布配置。以下示例使用默认配置。更多用法见[进阶配置](#进阶配置)和[测试用例](tests)。

### 成功响应

在控制器中引入 `Response` 门面。`success()` 依次接收 `data`、`message`、`code` 和 `httpStatus`（仅限 2xx，默认 200）：

```php
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::success(['name' => 'Jiannei']);
```

返回 HTTP 200：

```json
{
    "status": "success",
    "code": 200,
    "message": "OK",
    "data": {"name": "Jiannei"},
    "error": {}
}
```

`success()` 也可以直接接收模型、集合、Resource 或分页器。例如，返回分页的用户列表：

```php
use App\Http\Resources\UserResource;
use App\Models\User;
use Jiannei\Response\Laravel\Support\Facades\Response;

$users = User::paginate(15)->withQueryString();

return Response::success(UserResource::collection($users));
```

列表在 `data.data`，分页信息在 `data.meta.pagination`。返回单条数据时，直接传入 `new UserResource($user)`，结果在 `data`。

JSON:API 有独立的文档结构。请从控制器直接返回 Laravel 的 `JsonApiResource` 或其集合，不要用 `Response` 包装。

`ok()` 接收可选的 `message` 和 `code`。`created()` 和 `accepted()` 依次接收 `data`、`message`、`location` 和 `code`，其中 `location` 用于设置 `Location` 响应头。

```php
Response::ok('Saved');                          // 200
Response::created($user, location: '/users/1'); // 201
Response::accepted();                           // 202
Response::noContent();                          // 204，无响应体
```

### 失败响应

`fail()` 依次接收 `message`、`code`、`errors`（数组、对象或 `null`）和 `httpStatus`（仅限 4xx 或 5xx）。即使传入[业务码枚举](#自定义业务码)，HTTP 状态码仍默认为 500。

```php
use App\Enums\ResponseEnum;
use Jiannei\Response\Laravel\Support\Facades\Response;

return Response::fail('User not found', ResponseEnum::MODEL_NOT_FOUND, httpStatus: 404);
```

这里显式指定 HTTP 404，JSON 中的 `code` 为枚举值 `-1`：

```json
{
    "status": "error",
    "code": -1,
    "message": "User not found",
    "data": {},
    "error": {}
}
```

错误快捷方法接收可选的 `message` 和 `code`。`errorUnprocessableEntity()` 还支持第三个参数 `errors`。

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

### 异常响应

请求携带 `Accept: application/json` 时，扩展包默认会格式化 Laravel 的异常响应。例如，表单验证失败时返回 HTTP 422，`message` 显示首条错误，`error` 按字段列出全部错误：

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

需要立即中断执行并返回业务错误时，将响应传给 Laravel 的 `abort()`：

```php
abort(Response::errorUnprocessableEntity('Invalid email.', ResponseEnum::VALIDATION_FAILED, [
    'email' => ['Invalid email.'],
]));
```

> 关闭调试后，若映射前或映射后为 5xx，或 HTTP 异常的状态码为 404，内置处理器会隐藏异常原文及详情。验证消息和主动传入的 `errors` 默认仍会返回给客户端，请勿包含敏感信息。

## 进阶配置

### 自定义业务码

`code` 只接受以 `int` 为底层类型的枚举成员，不能直接传整数。枚举值可以是任意整数，包括 `0` 和负数：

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

### 本地化业务码描述

在 Laravel 的 `lang/{locale}/enums.php` 中配置业务码和 HTTP 状态码的译文。例如：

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

语言为 `zh_CN` 时，`Response::errorNotFound(code: ResponseEnum::MODEL_NOT_FOUND)` 的消息为“数据未找到”，`Response::errorNotFound()` 的消息为“未找到资源”。

显式传入的非空消息优先。否则依次查找枚举译文（`enums.{class}.{case}`，使用完整类名和成员名）、HTTP 状态码译文和 Symfony 的 HTTP 状态描述。

### 失败响应的 HTTP 状态码

如需修改默认行为，发布 [config/response.php](config/response.php)，只配置需要修改的选项：

```shell
php artisan vendor:publish --tag=response
```

`error_http_status` 默认为 `false`，保留原 HTTP 状态码。如果客户端要求失败时也返回 HTTP 200，可设置：

```php
return ['error_http_status' => 200];
```

此时 `Response::errorNotFound()` 发送 HTTP 200，但 JSON 中的 `status` 仍是 `error`，`code` 仍是 `404`。也可以设为整数 `500`。该选项只改变失败响应最终发送的 HTTP 状态码，不影响 JSON 内容或成功响应。

`Response` 门面和 `Format::format()` 返回的响应都有以下只读属性，它们不会写入 JSON 响应体：

- `$response->originalStatus`：异常映射之后、`error_http_status` 覆盖之前的 HTTP 状态码。用 `$response->getStatusCode()` 获取当前 HTTP 状态码。
- `$response->businessCode`：调用方或异常映射指定的业务枚举成员，未指定时为 `null`，不会从 JSON 的 `code` 字段推断。

### 异常映射

`exception_handler` 默认为 `true`，扩展包只格式化 JSON 异常响应。Web 请求沿用 Laravel 的默认行为，应用的 `render()` 回调和预先构造的响应仍然有效。设为 `false` 时，扩展包保留应用的异常处理器，跳过 `exceptions` 的校验，仍会校验格式化配置并提供 `Response` 门面。

`exceptions` 只映射异常，不影响主动调用 `Response` 生成的响应。例如：

```php
use App\Enums\ResponseEnum;

return [
    'exceptions' => [
        DomainException::class => ['http_status' => 409, 'code' => ResponseEnum::CONFLICT],
        422 => ['code' => ResponseEnum::VALIDATION_FAILED],
    ],
];
```

- 抛出 `DomainException` 时，HTTP 状态码从 500 改为 409，业务码为 `-2`。
- 表单验证失败时，保留 HTTP 422 和字段错误，业务码改为 `-3`。

每条规则至少指定一项：`http_status`（400–599 的整数）或 `code`（整数枚举成员）。省略前者保留原错误状态码，省略后者使用目标 HTTP 状态码作为业务码。命中规则后，`message` 使用枚举或目标 HTTP 状态码的译文，不再使用异常原文。

先精确匹配 Laravel 预处理后的异常类，再匹配原始 HTTP 错误状态码。只匹配一次，不按目标状态码再次查找。

HTTP 204、205 和 304 跳过映射，不返回响应体。304 会保留 `ETag` 等缓存头。原始状态码超出 100–599 时跳过映射，按 HTTP 500 格式化。

### 字段显隐与别名

`format` 默认为空数组，所有字段按原名显示。用 `show` 隐藏字段，用 `alias` 设置别名。同一层的可见字段不能重名。资源集合和分页器的内层字段通过 `format.data.fields` 配置。

```php
return [
    'format' => [
        'status' => ['show' => false],
        'message' => ['alias' => 'msg'],
        'data' => ['fields' => ['data' => ['alias' => 'items']]],
    ],
];
```

### 自定义格式化器

需要添加请求 ID 或调整分页结构时，可继承 `Format`，在 `AppServiceProvider::register()` 中绑定自定义实现。门面和内置异常处理器共用该格式化器。

仅调整输出字段时，可重写 `formatFields()`，由父类处理响应元数据。若重写 `format()`，必须返回 `Jiannei\Response\Laravel\Http\JsonResponse` 或其子类。

```php
$this->app->singleton(
    \Jiannei\Response\Laravel\Support\Format::class,
    \App\Support\CustomFormat::class,
);
```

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
