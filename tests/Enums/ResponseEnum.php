<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Tests\Enums;

enum ResponseEnum: int
{
    case SERVICE_REGISTER_SUCCESS = 200101;
    case SERVICE_LOGIN_SUCCESS = 200102;

    case SERVICE_REGISTER_ERROR = 500101;
    case SERVICE_LOGIN_ERROR = 500102;

    case CLIENT_PARAMETER_ERROR = 400001;
    case CLIENT_CREATED_ERROR = 400002;
    case CLIENT_DELETED_ERROR = 400003;
    case UNAUTHENTICATED = 401001;
    case MODEL_NOT_FOUND = 404001;
    case VALIDATION_FAILED = 422001;

    case SYSTEM_ERROR = 500001;
    case SYSTEM_UNAVAILABLE = 500002;
    case SYSTEM_CACHE_CONFIG_ERROR = 500003;
    case SYSTEM_CACHE_MISSED_ERROR = 500004;
    case SYSTEM_CONFIG_ERROR = 500005;
    case UNAVAILABLE = 5030001;

    case ZERO = 0;
    case NEGATIVE = -1;
    case CUSTOM = 42;
    case NO_CONTENT = 204;
    case RESET_CONTENT = 205;
    case EXTENDED_NO_CONTENT = 204001;
    case EXTENDED_RESET_CONTENT = 205001;
}
