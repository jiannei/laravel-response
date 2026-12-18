<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Tests;

use Illuminate\Contracts\Config\Repository;
use Jiannei\Response\Laravel\Providers\LaravelServiceProvider;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    #[\Override]
    protected function getPackageProviders($app): array
    {
        return [
            LaravelServiceProvider::class,
        ];
    }

    #[\Override]
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
    }

    #[\Override]
    protected function defineEnvironment($app): void
    {
        $app['path.lang'] = __DIR__.'/lang';

        tap($app['config'], function (Repository $config) {
            $config->set('app.locale', 'zh_CN');
            $config->set('database.default', 'sqlite');
            $config->set('database.connections.sqlite', [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ]);
        });
    }

    /** @param array<string, mixed> $overrides */
    protected function useResponseConfig(array $overrides): void
    {
        config(['response' => array_replace_recursive(config('response'), $overrides)]);
    }
}
