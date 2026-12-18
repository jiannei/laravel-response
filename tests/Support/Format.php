<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Tests\Support;

class Format extends \Jiannei\Response\Laravel\Support\Format
{
    #[\Override]
    protected function formatFields(array $fields, string $group = ''): array
    {
        $result = parent::formatFields($fields, $group);

        if ($group === '') {
            $result['extra'] = ['time' => time()];
        }

        return $result;
    }
}
