<?php

namespace Jiannei\Response\Laravel\Support;

use BackedEnum;
use Error;
use Exception;
use InvalidArgumentException;
use Throwable;

final class ExceptionRuleResolver
{
    /** @param array<array-key, mixed> $rules */
    public static function validate(array $rules): void
    {
        foreach ($rules as $class => $rule) {
            if (! is_string($class) || (! is_a($class, Throwable::class, true) && ! interface_exists($class))) {
                throw new InvalidArgumentException("response.exception.{$class} must name an exception class or interface.");
            }

            if (self::normalize($rule) === null) {
                throw new InvalidArgumentException("response.exception.{$class} must be a 4xx or 5xx business code enum or false.");
            }
        }
    }

    private static function normalize(mixed $rule): BackedEnum|false|null
    {
        if (! $rule instanceof BackedEnum) {
            return $rule === false ? false : null;
        }

        try {
            [, , $status] = ResponseCode::resolve($rule);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $status === 'success' ? null : $rule;
    }

    /** @param array<string, mixed> $rules */
    public static function resolve(Throwable $exception, array $rules, ?Throwable $original = null): BackedEnum|false|null
    {
        if ($rules === []) {
            return null;
        }

        // An invalid runtime override must not turn an exception into a success.
        return self::normalize(self::matchRule($exception, $rules, $original));
    }

    /** @param array<string, mixed> $rules */
    private static function matchRule(Throwable $exception, array $rules, ?Throwable $original): mixed
    {
        if ($original && isset($rules[$original::class])) {
            return $rules[$original::class];
        }

        if (isset($rules[$exception::class])) {
            return $rules[$exception::class];
        }

        // Search both branches before their shared ancestors.
        $parents = class_parents($exception);
        if ($original) {
            $parents = array_diff_key(class_parents($original), $parents) + $parents;
        }

        unset($parents[Exception::class], $parents[Error::class]);
        foreach ($parents as $parent) {
            if (isset($rules[$parent])) {
                return $rules[$parent];
            }
        }

        // PHP does not guarantee that child interfaces precede their parents.
        $interfaces = class_implements($exception) + ($original ? class_implements($original) : []);
        $matches = array_intersect_key($rules, $interfaces);
        unset($matches[Throwable::class]);

        foreach (array_keys($matches) as $interface) {
            $matches = array_diff_key($matches, class_implements($interface) ?: []);
        }

        if ($matches !== []) {
            return reset($matches);
        }

        $base = $exception instanceof Exception ? Exception::class : Error::class;

        return $rules[$base] ?? $rules[Throwable::class] ?? null;
    }
}
