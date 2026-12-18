<?php

namespace Jiannei\Response\Laravel\Support;

use BackedEnum;
use InvalidArgumentException;
use Jiannei\Response\Laravel\Enums\HttpStatus;

final class ResponseCode
{
    public const BODYLESS_STATUSES = [
        HttpStatus::HTTP_NO_CONTENT->value,
        HttpStatus::HTTP_RESET_CONTENT->value,
    ];

    public const ERROR_STATUS_OVERRIDES = [
        HttpStatus::HTTP_OK->value,
        HttpStatus::HTTP_INTERNAL_SERVER_ERROR->value,
    ];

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

    public static function isServerError(int|BackedEnum $code): bool
    {
        return self::resolve($code)[2] === 'fail';
    }

    /** @return array{int, int, 'success'|'error'|'fail'} */
    public static function resolve(int|BackedEnum $code): array
    {
        $code = self::value($code);
        $http = (int) substr((string) $code, 0, 3);

        // Extended business codes need a body even when their prefix forbids one.
        if ($code !== $http && in_array($http, self::BODYLESS_STATUSES, true)) {
            $http = HttpStatus::HTTP_OK->value;
        }

        return match (intdiv($http, 100)) {
            2 => [$code, $http, 'success'],
            4 => [$code, $http, 'error'],
            5 => [$code, $http, 'fail'],
            default => [$code, HttpStatus::HTTP_OK->value, 'success'],
        };
    }
}
