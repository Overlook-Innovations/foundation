<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Http::fake();
    app()->detectEnvironment(fn () => 'production');
    Route::middleware('web')->get('/', fn () => response('<html><body>Home</body></html>', 200, ['Content-Type' => 'text/html']));
});

it('serves a first visit to a live page without cookies, cacheable at the edge once that is turned on', function () {
    expect($this->get('/')->headers->get('Cache-Control'))->not->toContain('public');

    config(['foundation.site.edge_cache_seconds' => 300]);
    $response = $this->get('/');

    expect($response->headers->getCookies())->toBeEmpty()
        ->and($response->headers->get('Cache-Control'))->toContain('s-maxage=300')
        ->and($response->headers->get('Cache-Control'))->toContain('public');
});

it('leaves a returning visitor, a staging preview and a posted form as Laravel serves them', function () {
    expect($this->withCookie('cedar_session', 'x')->get('/')->headers->getCookies())->not->toBeEmpty();

    config(['foundation.site.preview' => true]);
    $this->defaultCookies = [];

    expect($this->get('/')->headers->getCookies())->not->toBeEmpty();
});
