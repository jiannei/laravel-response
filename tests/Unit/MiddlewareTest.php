<?php

/*
 * This file is part of the jiannei/laravel-response.
 *
 * (c) Jiannei <jiannei@sinan.fun>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Jiannei\Response\Laravel\Http\Middleware\Etag;
use Jiannei\Response\Laravel\Http\Middleware\SetAcceptHeader;

test('etag middleware adds an etag and returns 304 when it matches', function () {
    $middleware = new Etag;
    $request = Request::create('/resource', 'GET');

    $response = $middleware->handle($request, fn () => new Response('hello'));
    $etag = $response->headers->get('ETag');

    expect($response->status())->toBe(200)
        ->and($etag)->toBeString();

    $request = Request::create('/resource', 'GET', [], [], [], ['HTTP_IF_NONE_MATCH' => $etag]);
    $notModified = $middleware->handle($request, fn () => new Response('hello'));

    expect($notModified->status())->toBe(304);
});

test('etag middleware restores the original request method', function () {
    $middleware = new Etag;
    $request = Request::create('/resource', 'HEAD');

    $middleware->handle($request, fn () => new Response('hello'));

    expect($request->method())->toBe('HEAD');
});

test('set accept header forces json for non-json accepts', function () {
    $middleware = new SetAcceptHeader;
    $request = Request::create('/api', 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html']);

    $middleware->handle($request, fn () => new Response('ok'));

    expect($request->header('Accept'))->toBe('application/json');
});

test('set accept header keeps json compatible accepts', function () {
    $middleware = new SetAcceptHeader;
    $request = Request::create('/api', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/vnd.api+json']);

    $middleware->handle($request, fn () => new Response('ok'));

    expect($request->header('Accept'))->toBe('application/vnd.api+json');
});
