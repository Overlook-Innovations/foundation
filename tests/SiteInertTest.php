<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/**
 * Products and custom builds install this package too, and have no content
 * file. Nothing about a marketing site may reach them.
 */
it('adds nothing to an application without a content file', function () {
    app()->detectEnvironment(fn () => 'production');
    Route::middleware('web')->get('/page', fn () => response('<html><body>Hi</body></html>', 200, ['Content-Type' => 'text/html']));

    $this->get('/sitemap.xml')->assertNotFound();
    $this->get('/robots.txt')->assertNotFound();

    expect($this->get('/page')->headers->getCookies())->not->toBeEmpty()
        ->and(Inertia::getShared())->not->toHaveKeys(['googleRating', 'projectPosts', 'seo']);
});
