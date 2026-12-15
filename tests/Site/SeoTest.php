<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Overlook\Foundation\Site\Seo\PageMeta;
use Overlook\Foundation\Site\Seo\SitePages;
use Overlook\Foundation\Site\Seo\StructuredData;
use Overlook\Foundation\Site\SiteContent;

beforeEach(function () {
    Http::fake();
    View::addLocation(__DIR__.'/../fixtures/views');
    Route::middleware('web')->get('/', fn () => view('site-page'))->name('home');
    Route::middleware('web')->get('seamless-gutters', function (SitePages $pages, SiteContent $site, StructuredData $data) {
        $pages->use($pages->forService('seamless-gutters'));

        return view('site-page', ['pageNodes' => $data->faq($site->servicePage('seamless-gutters'), 'seamless-gutters')]);
    });
});

function goLive(): void
{
    config(['foundation.site.indexable' => true]);
}

it('keeps every page out of search before launch', function () {
    $page = $this->get('https://cedarhollow.example/')->getContent();

    expect($page)->toContain('<title>Cedar Hollow Gutters</title>')
        ->and($page)->toContain('<meta name="robots" content="noindex, nofollow">')
        ->and($page)->not->toContain('rel="canonical"');

    expect($this->get('https://cedarhollow.example/robots.txt')->getContent())->toBe("User-agent: *\nDisallow: /\n");
    $this->get('https://cedarhollow.example/llms.txt')->assertNotFound();
});

it('describes a live page from the server, on the configured domain only', function () {
    goLive();

    $page = $this->get('https://cedarhollow.example/seamless-gutters')->getContent();

    expect($page)->toContain('<title>Seamless gutters in Cedar Hollow - Cedar Hollow Gutters</title>')
        ->and($page)->toContain('<link rel="canonical" href="https://cedarhollow.example/seamless-gutters">')
        ->and($page)->toContain('"@type":"FAQPage"')
        ->and($page)->toContain('"@type":"HomeAndConstructionBusiness"')
        ->and($page)->toContain('<meta name="theme-color" content="#1d3b2a">');

    expect($this->get('https://cedarhollow-production.laravel.cloud/seamless-gutters')->getContent())
        ->toContain('<meta name="robots" content="noindex, nofollow">');
});

it('lists the pages a design adds in the sitemap and llms.txt', function () {
    goLive();
    app(SitePages::class)
        ->add('about', '/about', fn (SiteContent $site) => new PageMeta('About us', 'Who runs '.$site->get('business.name').'.'))
        ->add('thanks', '/thanks', fn () => new PageMeta('Thanks', 'Sent.', indexable: false));

    $sitemap = $this->get('https://cedarhollow.example/sitemap.xml')->getContent();

    expect($sitemap)->toContain('<loc>https://cedarhollow.example/about</loc>')
        ->and($sitemap)->toContain('<loc>https://cedarhollow.example/seamless-gutters</loc>')
        ->and($sitemap)->not->toContain('/thanks');

    expect($this->get('https://cedarhollow.example/llms.txt')->getContent())
        ->toContain('- [About us](https://cedarhollow.example/about): Who runs Cedar Hollow Gutters.')
        ->and($this->get('https://cedarhollow.example/robots.txt')->getContent())
        ->toBe("User-agent: *\nDisallow:\nSitemap: https://cedarhollow.example/sitemap.xml\n");
});

it('gives each other town in the service area a page that joins search once a job there is published', function () {
    goLive();
    Route::middleware('web')->get('areas/{slug}', function (string $slug, SitePages $pages) {
        $pages->use($pages->forTown($slug));

        return view('site-page');
    });

    expect(app(SiteContent::class)->townPages())->toBe([['slug' => 'pine-ford-ar', 'name' => 'Pine Ford', 'place' => 'Pine Ford, AR', 'note' => 'Next county over']]);

    /** A town page with no job on it differs from the next only by its name. */
    expect($this->get('https://cedarhollow.example/areas/pine-ford-ar')->getContent())
        ->toContain('<title>Cedar Hollow Gutters in Pine Ford, AR - Cedar Hollow Gutters</title>')
        ->toContain('<meta name="robots" content="noindex, nofollow">');
    expect($this->get('https://cedarhollow.example/sitemap.xml')->getContent())->not->toContain('/areas/');

    config(['foundation.site.key' => '9.site', 'foundation.site.url' => 'https://studio.example']);
    Http::swap(new Factory);
    Http::fake(['studio.example/posts/v1/list*' => Http::response(['posts' => [[
        'slug' => 'guards-on-oak', 'title' => 'Gutter guards on Oak Street', 'description' => 'Guards on a two-storey house.',
        'service' => 'Gutter guards', 'town' => ' pine ford, AR', 'published_at' => '2026-11-20T15:00:00-06:00',
        'body' => ['Leaves had filled the gutters twice a year.'], 'images' => [],
    ]]])]);

    expect($this->get('https://cedarhollow.example/areas/pine-ford-ar')->getContent())
        ->not->toContain('noindex')
        ->toContain('<link rel="canonical" href="https://cedarhollow.example/areas/pine-ford-ar">');
    expect($this->get('https://cedarhollow.example/sitemap.xml')->getContent())->toContain('<loc>https://cedarhollow.example/areas/pine-ford-ar</loc>');
    expect($this->get('https://cedarhollow.example/llms.txt')->getContent())
        ->toContain('- [Cedar Hollow Gutters in Pine Ford, AR](https://cedarhollow.example/areas/pine-ford-ar): Cedar Hollow Gutters, based in Cedar Hollow, works in Pine Ford, AR. Seamless gutters, Gutter guards, Something else. See jobs finished there and ask for an estimate.');
});
