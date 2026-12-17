<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Jiannei\Response\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SetAcceptHeader
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): mixed  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next, string $type = 'json')
    {
        $accept = $request->header('Accept') ?? '';

        if (! Str::contains($accept, ['application/'.$type, '+'.$type])) {
            $request->headers->set('Accept', 'application/'.$type);
        }

        return $next($request);
    }
}
