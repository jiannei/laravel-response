<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Http;

use BackedEnum;
use Illuminate\Http\JsonResponse as LaravelJsonResponse;

class JsonResponse extends LaravelJsonResponse
{
    public readonly int $originalStatus;

    /** @param array<string, string|string[]|null> $headers */
    public function __construct(
        mixed $data = null,
        int $status = 200,
        array $headers = [],
        int $options = 0,
        bool $json = false,
        ?int $originalStatus = null,
        public readonly ?BackedEnum $businessCode = null,
    ) {
        parent::__construct($data, $status, $headers, $options, $json);

        $this->originalStatus = $originalStatus ?? $status;
    }
}
