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
use InvalidArgumentException;
use Jiannei\Response\Laravel\Contracts\ResponseFormatter;
use Jiannei\Response\Laravel\Http\Exceptions\Handler;
use Jiannei\Response\Laravel\Support\ExceptionRuleResolver;
use Jiannei\Response\Laravel\Support\Format;
use Jiannei\Response\Laravel\Support\ResponseCode;
use Jiannei\Response\Laravel\Support\ResponseFields;

class LaravelServiceProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        $this->setupConfig();

        if (! in_array(Config::get('response.error_code'), [false, ...ResponseCode::ERROR_STATUS_OVERRIDES], true)) {
            $allowed = implode(' or ', ResponseCode::ERROR_STATUS_OVERRIDES);
            throw new InvalidArgumentException("response.error_code must be false, {$allowed}.");
        }

        Config::string('response.locale');
        ResponseFields::validate();

        if (Config::boolean('response.exception_handler')) {
            ExceptionRuleResolver::validate(Config::array('response.exception'));
            $this->app->singleton(ExceptionHandler::class, Handler::class);
        }

        $this->app->singletonIf(ResponseFormatter::class, Format::class);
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
