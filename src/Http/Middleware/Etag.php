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
use Symfony\Component\HttpFoundation\Response;

class Etag
{
    /**
     * Implement Etag support.
     *
     * @param  Closure  $next  closure for the response
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if (! $request->isMethodCacheable()) {
            return $next($request);
        }

        // Force to get in order to receive the response content.
        $initialMethod = $request->method();
        $request->setMethod('GET');

        try {
            $response = $next($request);
        } finally {
            $request->setMethod($initialMethod);
        }

        if (! $response instanceof Response) {
            return $response;
        }

        $content = $response->getContent();

        if ($content === false) {
            return $response;
        }

        $etag = $response->headers->get('ETag');

        if (! is_string($etag) || $etag === '') {
            $etag = '"'.md5($content).'"';
            $response->headers->set('ETag', $etag);
        }

        $normalize = static fn (string $tag): string => trim(str_replace(['W/', '"'], '', $tag));

        $requestEtags = array_map($normalize, $request->getETags());

        if (in_array($normalize($etag), $requestEtags, true)) {
            $response->setNotModified();
        }

        return $response;
    }
}
