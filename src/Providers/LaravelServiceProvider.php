<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Providers;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use Jiannei\Response\Laravel\Http\Exceptions\Handler;
use Jiannei\Response\Laravel\Support\Format;

class LaravelServiceProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        $this->setupConfig();

        Format::validateConfig();

        if (Config::boolean('response.exception_handler', true)) {
            Handler::validateConfig();
            $this->app->singleton(ExceptionHandler::class, Handler::class);
        }

        $this->app->singletonIf(Format::class);
    }

    private function setupConfig(): void
    {
        $path = dirname(__DIR__, 2).'/config/response.php';

        if ($this->app->runningInConsole()) {
            $this->publishes([$path => config_path('response.php')], 'response');
        }

        $this->replaceConfigRecursivelyFrom($path, 'response');
    }
}
