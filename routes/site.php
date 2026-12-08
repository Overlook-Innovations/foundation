<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Overlook\Foundation\Site\Seo\LlmsText;
use Overlook\Foundation\Site\Seo\SitePages;

/**
 * Served before launch too, so the studio can read the site as it will go
 * live. Nothing crawls it until then: robots.txt shuts every crawler out and
 * names no sitemap, and every page says noindex.
 */
Route::get('sitemap.xml', function (SitePages $pages) {
    $urls = collect($pages->sitemap())
        ->map(fn (string $path): string => '<url><loc>'.e(SitePages::url($path)).'</loc></url>')
        ->implode('');

    return response('<?xml version="1.0" encoding="UTF-8"?>'
        .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>')
        ->header('Content-Type', 'application/xml');
})->name('sitemap');

/**
 * Served rather than static, because the answer changes at launch: before it,
 * nothing may be crawled; after it, everything may, and the sitemap is named —
 * but never on the host's own hostname, which serves the same pages.
 */
Route::get('robots.txt', function (Request $request, SitePages $pages) {
    $lines = $pages->indexable($request, $pages->for('home'))
        ? ['User-agent: *', 'Disallow:', 'Sitemap: '.SitePages::url('/sitemap.xml')]
        : ['User-agent: *', 'Disallow: /'];

    return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain');
})->name('robots');

/**
 * The site in plain text for an AI agent that reads one file rather than
 * crawling. Closed on the same terms as the sitemap is unnamed.
 */
Route::get('llms.txt', function (Request $request, SitePages $pages, LlmsText $llms) {
    abort_unless($pages->indexable($request, $pages->for('home')), 404);

    return response($llms->render())->header('Content-Type', 'text/plain; charset=UTF-8');
})->name('llms');
