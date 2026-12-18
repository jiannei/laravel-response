<?php

namespace Jiannei\Response\Laravel\Support;

use BackedEnum;
use InvalidArgumentException;

final class ResponseCode
{
    private static function value(int|BackedEnum $code): int
    {
        $value = $code instanceof BackedEnum ? $code->value : $code;

        if (is_int($value)) {
            return $value;
        }

        $digits = ltrim($value, '0');
        if (! ctype_digit($value) || ($digits !== '' && (string) (int) $value !== $digits)) {
            throw new InvalidArgumentException('A business code enum must contain an integer within the PHP integer range.');
        }

        return (int) $value;
    }

    /** @return array{int, int, 'success'|'error'|'fail'} */
    public static function resolve(int|BackedEnum $code): array
    {
        $code = self::value($code);
        $http = (int) substr((string) $code, 0, 3);

        // Extended business codes need a body even when their prefix forbids one.
        if ($code !== $http && in_array($http, [204, 205], true)) {
            $http = 200;
        }

        return match (intdiv($http, 100)) {
            2 => [$code, $http, 'success'],
            4 => [$code, $http, 'error'],
            5 => [$code, $http, 'fail'],
            default => [$code, 200, 'success'],
        };
    }
}
