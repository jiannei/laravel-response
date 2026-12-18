<?php

namespace Jiannei\Response\Laravel\Support;

use Illuminate\Support\Facades\Config;
use InvalidArgumentException;

final class ResponseFields
{
    private const OUTER = ['status' => true, 'code' => true, 'message' => true, 'data' => true, 'error' => false];

    private const LIST = ['data' => true, 'meta' => true];

    /** @return array<string, string> Visible field names keyed by their original name. */
    public static function aliases(string $group = ''): array
    {
        $list = $group === 'list';
        $fields = Config::get($list ? 'response.format.list' : 'response.format');

        return self::resolve(is_array($fields) ? $fields : [], $list ? self::LIST : self::OUTER);
    }

    public static function validate(): void
    {
        $fields = Config::array('response.format');
        unset($fields['list']);

        self::resolve($fields, self::OUTER, 'response.format');
        self::resolve(Config::array('response.format.list', []), self::LIST, 'response.format.list');
    }

    /**
     * Registration supplies a path for strict diagnostics. During rendering, fall
     * back to the affected field's default without disrupting unrelated aliases.
     *
     * @param  array<array-key, mixed>  $fields
     * @param  array<string, bool>  $defaults
     * @return array<string, string>
     */
    private static function resolve(array $fields, array $defaults, ?string $path = null): array
    {
        if ($path !== null && ($unknown = array_diff_key($fields, $defaults))) {
            throw new InvalidArgumentException("Unknown {$path}.".array_key_first($unknown).' field.');
        }

        $aliases = [];
        $fields += $defaults;

        foreach ($defaults as $field => $default) {
            $alias = $fields[$field];
            if (! is_bool($alias) && (! is_string($alias) || trim($alias) === '' || is_numeric($alias) || str_contains($alias, '.'))) {
                if ($path !== null) {
                    throw new InvalidArgumentException("{$path}.{$field} must be a boolean or a non-numeric field name without dots.");
                }

                $alias = $default;
            }

            if ($alias !== false) {
                $aliases[$field] = $alias === true ? $field : $alias;
            }
        }

        // Restoring an original name may invalidate a second alias. Each pass
        // removes at least one rename, and a valid swap never collides.
        while (count($aliases) !== count($targets = array_count_values($aliases))) {
            foreach ($aliases as $field => $target) {
                if ($targets[$target] === 1) {
                    continue;
                }

                if ($path !== null) {
                    throw new InvalidArgumentException("{$path} maps multiple fields to {$target}.");
                }

                if ($defaults[$field]) {
                    $aliases[$field] = $field;
                } else {
                    unset($aliases[$field]);
                }
            }
        }

        return $aliases;
    }
}
